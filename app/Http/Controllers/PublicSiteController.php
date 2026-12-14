<?php

namespace App\Http\Controllers;

use App\Services\AppointmentService;
use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\BranchValidation;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class PublicSiteController extends Controller
{
    public function index(Request $request, BranchContext $context): View
    {
        if (! $request->route('branchSlug')) {
            $branches = DB::table('branches')->join('organizations', 'organizations.id', '=', 'branches.organization_id')
                ->where('branches.active', true)->orderBy('branches.id')
                ->get(['branches.name', 'branches.slug', 'branches.location', 'organizations.name as organization']);

            $treatments = DB::table('services')->join('branches', 'branches.id', '=', 'services.branch_id')
                ->where('branches.active', true)->where('services.status', 'active')->where('services.online_booking', true)
                ->distinct()->orderBy('services.name')->limit(16)->pluck('services.name');

            return view('branch-booking', compact('branches', 'treatments'));
        }

        $branch = DB::table('branches')->find($context->requireBranch());
        $services = BranchDB::table('services')->where('status', 'active')->where('online_booking', true)->orderBy('id')->get();
        $categoryNames = BranchDB::table('service_categories')->pluck('name', 'id');
        $forms = BranchDB::table('form_templates')->where('status', 'active')
            ->whereIn('id', $services->pluck('booking_consent_template_id')->filter())
            ->get(['id', 'name', 'content', 'version'])->keyBy('id');
        foreach ($services as $service) {
            $service->category_name = $categoryNames->get($service->category_id);
            $service->consent_form = $forms->get($service->booking_consent_template_id);
        }
        $packages = BranchDB::table('packages')->where('status', 'active')->whereIn('service_id', $services->pluck('id'))
            ->orderBy('name')->get(['id', 'name', 'service_id', 'sessions', 'valid_days', 'price_cents']);
        $staff = BranchDB::table('staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'specialty']);
        $assignments = BranchDB::table('service_staff')->whereIn('service_id', $services->pluck('id'))
            ->whereIn('staff_id', $staff->pluck('id'))->get(['service_id', 'staff_id']);
        $settings = BranchDB::table('settings')->pluck('value', 'key');
        $pages = BranchDB::table('website_pages')->where('status', 'published')->get(['title', 'slug']);

        return view('booking', compact('branch', 'services', 'packages', 'staff', 'assignments', 'settings', 'pages'));
    }

    public function book(Request $request, AppointmentService $appointments): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:40',
            'service_id' => ['bail', 'required', 'integer', BranchValidation::exists('services')],
            'staff_id' => ['bail', 'required', 'integer', BranchValidation::exists('staff')],
            'package_id' => ['bail', 'nullable', 'integer', BranchValidation::exists('packages')],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'acknowledged' => 'accepted',
        ]);
        $notice = (int) BranchDB::table('settings')->where('key', 'booking_notice_hours')->value('value');
        if (CarbonImmutable::parse($data['starts_at'])->lt(now()->addHours($notice))) {
            throw ValidationException::withMessages(['starts_at' => "Please allow at least $notice hours before your visit."]);
        }

        $confirmation = BranchDB::transaction(function () use ($request, $data, $appointments): array {
            $service = BranchDB::table('services')->where('online_booking', true)->where('status', 'active')
                ->sharedLock()->find($data['service_id']);
            if (! $service) {
                throw ValidationException::withMessages(['service_id' => 'Choose a treatment available for online booking.']);
            }
            $package = null;
            $notes = 'Online booking — verify client identity on arrival.';
            if (! empty($data['package_id'])) {
                $package = BranchDB::table('packages')->where('status', 'active')->where('service_id', $service->id)->sharedLock()->find($data['package_id']);
                if (! $package) {
                    throw ValidationException::withMessages(['package_id' => 'Choose an available package for the selected treatment.']);
                }
                $notes .= ' Interested in package: '.$package->name.'.';
            }
            $consent = $this->bookingConsent($request, $service->booking_consent_template_id);
            $clientId = BranchDB::table('clients')->where('email', $data['email'])->lockForUpdate()->value('id');
            if (! $clientId) {
                $clientId = BranchDB::table('clients')->insertGetId([
                    'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'], 'status' => 'active',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $appointmentId = $appointments->save([
                'client_id' => $clientId, 'service_id' => $service->id, 'staff_id' => $data['staff_id'],
                'starts_at' => $data['starts_at'], 'duration' => $service->duration, 'buffer' => $service->buffer,
                'status' => 'confirmed', 'notes' => $notes,
            ]);
            if ($consent !== null) {
                BranchDB::table('consents')->insert($consent + ['client_id' => $clientId, 'appointment_id' => $appointmentId]);
            }

            return [
                'reference' => BookingDocuments::reference($appointmentId),
                'pdf_url' => URL::temporarySignedRoute('booking.pdf', now()->addDays(90), ['branchSlug' => $request->route('branchSlug'), 'appointment' => $appointmentId], absolute: false),
                'price_cents' => (int) BranchDB::table('appointments')->where('id', $appointmentId)->value('price_cents'),
                'client' => $data['name'],
                'email' => $data['email'],
                'service' => $service->name,
                'practitioner' => BranchDB::table('staff')->where('id', $data['staff_id'])->value('name'),
                'starts_at' => $data['starts_at'],
                'duration' => (int) $service->duration,
                'package' => $package?->name,
            ];
        }, 3);

        return redirect('/book/'.$request->route('branchSlug'))
            ->with('success', 'Your appointment is booked. Please contact the clinic for changes.')
            ->with('booking_confirmation', $confirmation);
    }

    public function confirmationPdf(BookingDocuments $documents, string $branchSlug, int $appointment): \Illuminate\Http\Response
    {
        $booking = $documents->appointment($appointment);
        abort_unless($booking, 404);

        return $documents->pdf('pdf.booking-confirmation', ['booking' => $booking, 'clinic' => $documents->clinic()], 'aroma-booking-'.$booking['reference']);
    }

    /** @return array<string, mixed>|null */
    private function bookingConsent(Request $request, ?int $templateId): ?array
    {
        $template = $templateId ? BranchDB::table('form_templates')->where('status', 'active')->sharedLock()->find($templateId) : null;
        if (! $template) {
            if ($request->filled('consent_template_id')) {
                throw ValidationException::withMessages(['consent_template_id' => 'The booking form changed. Review the updated details before confirming.']);
            }

            return null;
        }
        $signature = $request->validate([
            'consent_template_id' => ['required', 'integer', 'in:'.$template->id],
            'consent_version' => ['required', 'integer', 'in:'.$template->version],
            'signed_name' => 'required|string|max:255',
            'consent_accepted' => 'accepted',
            'consent_responses' => 'nullable|string|max:20000',
        ], [
            'consent_template_id.*' => 'Review the current consent form for your selected treatment.',
            'consent_version.*' => 'The consent form has changed. Please review and sign its current version.',
            'signed_name.required' => 'Type your full name to sign the consent form.',
            'consent_accepted.accepted' => 'Please confirm you have read and accept the consent form.',
        ]);

        return [
            'form_template_id' => $template->id, 'version' => $template->version, 'template_snapshot' => $template->content,
            'signed_name' => $signature['signed_name'], 'signed_at' => now(), 'responses' => $signature['consent_responses'] ?? '',
            'recorded_by' => null, 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function page(string $branchSlug, string $slug): View
    {
        $page = BranchDB::table('website_pages')->where('slug', $slug)->where('status', 'published')->first();
        abort_unless($page, 404);

        return view('public-page', compact('page', 'branchSlug'));
    }
}
