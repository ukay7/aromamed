<?php

namespace App\Http\Controllers;

use App\Services\AppointmentService;
use App\Services\BookingAvailability;
use App\Services\BookingBox;
use App\Services\BookingConsent;
use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\BranchValidation;
use App\Services\ClinicAccess;
use App\Services\PractitionerName;
use App\Services\ShopCart;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicSiteController extends Controller
{
    public function index(Request $request, BranchContext $context, BookingBox $box): View
    {
        $branch = DB::table('branches')->find($context->requireBranch());
        ['services' => $services, 'packages' => $packages, 'products' => $products] = $box->catalogue();
        $staff = BranchDB::table('staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'user_id', 'branch_id'])
            ->map(function (object $member): object {
                $role = PractitionerName::role($member);

                return (object) ['id' => $member->id, 'name' => PractitionerName::display($member, $role), 'initials_of' => $member->name, 'role' => $role ?? 'Practitioner'];
            });
        $assignments = BranchDB::table('service_staff')->whereIn('service_id', $services->pluck('id'))
            ->whereIn('staff_id', $staff->pluck('id'))->get(['service_id', 'staff_id']);
        $settings = BranchDB::table('settings')->pluck('value', 'key');

        $account = Auth::guard('customer')->user();
        $people = app(ShopCart::class)->people();
        if ($account) {
            $known = DB::table('clients')->where('customer_account_id', $account->id)->whereRaw('lower(coalesce(email, \'\')) != ?', [Str::lower($account->email)])
                ->orderBy('name')->limit(8)->get(['name', 'email', 'phone'])->map(fn (object $client): array => ['name' => $client->name, 'email' => (string) $client->email, 'phone' => (string) $client->phone]);
            $people['others'] = collect($people['others'])->concat($known)->unique(fn (array $person): string => Str::lower($person['name']))->take(8)->values()->all();
        }

        $cart = app(ShopCart::class)->summary();

        return view('booking', compact('branch', 'services', 'packages', 'products', 'staff', 'assignments', 'settings', 'account', 'people', 'cart'));
    }

    public function book(Request $request, AppointmentService $appointments): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:40',
            'service_id' => ['bail', 'required', 'integer', BranchValidation::exists('services')],
            'package_id' => ['bail', 'nullable', 'integer', BranchValidation::exists('packages')],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'acknowledged' => 'accepted',
        ]);
        $notice = (int) BranchDB::table('settings')->where('key', 'booking_notice_hours')->value('value');
        $start = CarbonImmutable::parse($data['starts_at']);
        if ($start->lt(now()->addHours($notice))) {
            throw ValidationException::withMessages(['starts_at' => "Please allow at least $notice hours before your visit."]);
        }
        if (! in_array($start->format('H:i'), app(BookingAvailability::class)->week((int) $data['service_id'], $start->startOfDay())[0]['slots'], true)) {
            throw ValidationException::withMessages(['starts_at' => 'That time was just taken or is not offered. Please choose another time.']);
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
            $consent = app(BookingConsent::class)->fromRequest($request, $service->booking_consent_template_id);
            $clientId = BranchDB::table('clients')->where('email', $data['email'])->lockForUpdate()->value('id');
            if (! $clientId) {
                $clientId = BranchDB::table('clients')->insertGetId([
                    'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'], 'status' => 'active',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $appointmentId = $appointments->save([
                'client_id' => $clientId, 'service_id' => $service->id, 'staff_id' => null,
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
                'practitioner' => null,
                'starts_at' => $data['starts_at'],
                'duration' => (int) $service->duration,
                'package' => $package?->name,
            ];
        }, 3);

        return redirect('/book/'.$request->route('branchSlug'))
            ->with('success', 'Your appointment is booked. Please contact the clinic for changes.')
            ->with('booking_confirmation', $confirmation);
    }

    public function confirmationPdf(BookingDocuments $documents, string $branchSlug, int $appointment): Response
    {
        $booking = $documents->appointment($appointment);
        abort_unless($booking, 404);

        return $documents->pdf('pdf.booking-confirmation', ['booking' => $booking, 'clinic' => $documents->clinic()], 'aroma-booking-'.$booking['reference']);
    }

    public function page(BranchContext $context, string $branchSlug, string $slug): View
    {
        abort_unless(app(ClinicAccess::class)->hasScreen('website_pages'), 404);
        $page = BranchDB::table('website_pages')->where('slug', $slug)->where('status', 'published')->first();
        abort_unless($page, 404);
        $branch = DB::table('branches')->find($context->requireBranch());

        return view('public-page', compact('page', 'branchSlug', 'branch'));
    }
}
