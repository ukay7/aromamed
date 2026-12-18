<?php

namespace App\Http\Controllers;

use App\Services\AppointmentService;
use App\Services\BookingConsent;
use App\Services\BookingDocuments;
use App\Services\BookingImagery;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\BranchValidation;
use App\Services\ClinicAccess;
use App\Services\PractitionerName;
use App\Services\ShopCart;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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
                ->whereExists(fn ($query) => $this->someoneDoes($query, 'services.id'))
                ->distinct()->orderBy('services.name')->limit(16)->pluck('services.name');

            return view('branch-booking', compact('branches', 'treatments'));
        }

        $branch = DB::table('branches')->find($context->requireBranch());
        $services = BranchDB::table('services')->where('status', 'active')->where('online_booking', true)
            ->whereExists(fn ($query) => $this->someoneDoes($query, 'services.id'))->orderBy('id')->get();
        $categories = BranchDB::table('service_categories')->get(['id', 'name', 'image_path'])->keyBy('id');
        $forms = BranchDB::table('form_templates')->where('status', 'active')
            ->whereIn('id', $services->pluck('booking_consent_template_id')->filter())
            ->get(['id', 'name', 'content', 'version'])->keyBy('id');
        foreach ($services as $service) {
            $category = $categories->get($service->category_id);
            $service->category_name = $category?->name;
            $service->image = BookingImagery::url(BookingImagery::forService($service->name, $category?->name, $service->image_path, $category?->image_path));
            $service->consent_form = $forms->get($service->booking_consent_template_id);
        }
        $packages = BranchDB::table('packages')->where('status', 'active')->where('online_sale', true)->whereIn('service_id', $services->pluck('id'))
            ->orderBy('name')->get(['id', 'name', 'description', 'service_id', 'sessions', 'valid_days', 'price_cents']);
        $products = BranchDB::table('products')->where('status', 'active')->where('online_sale', true)->where('stock', '>', 0)->orderBy('name')->get(['id', 'name', 'description', 'price_cents', 'image_path', 'stock']);
        $staff = BranchDB::table('staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'user_id', 'branch_id'])
            ->map(function (object $member): object {
                $role = PractitionerName::role($member);

                return (object) ['id' => $member->id, 'name' => PractitionerName::display($member, $role), 'initials_of' => $member->name, 'role' => $role ?? 'Practitioner'];
            });
        $assignments = BranchDB::table('service_staff')->whereIn('service_id', $services->pluck('id'))
            ->whereIn('staff_id', $staff->pluck('id'))->get(['service_id', 'staff_id']);
        $settings = BranchDB::table('settings')->pluck('value', 'key');
        $pages = app(ClinicAccess::class)->hasScreen('website_pages') ? BranchDB::table('website_pages')->where('status', 'published')->get(['title', 'slug']) : collect();

        $account = Auth::guard('customer')->user();
        $people = app(ShopCart::class)->people();
        if ($account) {
            $known = DB::table('clients')->where('customer_account_id', $account->id)->whereRaw('lower(coalesce(email, \'\')) != ?', [Str::lower($account->email)])
                ->orderBy('name')->limit(8)->get(['name', 'email', 'phone'])->map(fn (object $client): array => ['name' => $client->name, 'email' => (string) $client->email, 'phone' => (string) $client->phone]);
            $people['others'] = collect($people['others'])->concat($known)->unique(fn (array $person): string => Str::lower($person['name']))->take(8)->values()->all();
        }

        return view('booking', compact('branch', 'services', 'packages', 'products', 'staff', 'assignments', 'settings', 'pages', 'account', 'people'));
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
            $consent = app(BookingConsent::class)->fromRequest($request, $service->booking_consent_template_id);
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
                'practitioner' => PractitionerName::displayById((int) $data['staff_id']),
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

    /** Narrows a treatment query to treatments that at least one active practitioner does. */
    private function someoneDoes(Builder $query, string $serviceColumn): void
    {
        $query->select(DB::raw(1))->from('service_staff')->join('staff', 'staff.id', '=', 'service_staff.staff_id')
            ->whereColumn('service_staff.service_id', $serviceColumn)->where('staff.status', 'active');
    }

    public function page(string $branchSlug, string $slug): View
    {
        abort_unless(app(ClinicAccess::class)->hasScreen('website_pages'), 404);
        $page = BranchDB::table('website_pages')->where('slug', $slug)->where('status', 'published')->first();
        abort_unless($page, 404);

        return view('public-page', compact('page', 'branchSlug'));
    }
}
