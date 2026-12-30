<?php

namespace App\Http\Controllers;

use App\Http\Requests\ModuleRequest;
use App\Models\User;
use App\Services\BookingAvailability;
use App\Services\BranchUserService;
use App\Services\CatalogDeletion;
use App\Services\ClinicAccess;
use App\Services\ModuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Storage;

class ModuleController extends Controller
{
    public function __construct(private ClinicAccess $access, private ModuleService $modules) {}

    public function bookingOptions(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments');
        return response()->json([
            'services' => DB::table('services')->where('status', 'active')->get(['id', 'name', 'duration', 'buffer', 'price_cents', 'required_room_id', 'required_device_id', 'capacity']),
            'staff' => DB::table('staff')->where('status', 'active')->get(['id', 'name', 'color']),
            'resources' => DB::table('resources')->where('status', 'active')->get(['id', 'name', 'type']),
            'assignments' => DB::table('service_staff')->get(),
            'packages' => DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->whereColumn('sessions_used', '<', 'sessions_total')->select('client_packages.*', 'packages.name', 'packages.service_id')->get(),
        ]);
    }

    /**
     * Free start times for the staff booking form, a week from the given day, at the times the treatment runs.
     * The visit's own length is used, the visit being moved is left out, and the client's other visits and the
     * chosen room or device count as busy. Each time lists the practitioners free for the whole visit.
     */
    public function bookingSlots(Request $request, BookingAvailability $availability): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments');
        $data = $request->validate([
            'service_id' => 'required|integer', 'from' => 'required|date_format:Y-m-d',
            'duration' => 'nullable|integer|min:5|max:480', 'buffer' => 'nullable|integer|min:0|max:120', 'ignore' => 'nullable|integer',
            'client_id' => 'nullable|integer', 'room_id' => 'nullable|integer', 'device_id' => 'nullable|integer',
        ]);
        $options = array_filter([
            'minutes' => isset($data['duration']) ? (int) $data['duration'] + (int) ($data['buffer'] ?? 0) : null,
            'ignore' => isset($data['ignore']) ? (int) $data['ignore'] : null, 'client' => isset($data['client_id']) ? (int) $data['client_id'] : null,
            'resources' => array_map('intval', array_filter([$data['room_id'] ?? null, $data['device_id'] ?? null])),
        ]) + ['notice' => false, 'team' => true];

        return response()->json(['days' => $availability->week((int) $data['service_id'], CarbonImmutable::parse($data['from'])->startOfDay(), false, $options)]);
    }

    /** Who does a visit's treatment, and who of them is free for all of it, to choose at check-in. */
    public function visitPractitioners(Request $request, BookingAvailability $availability, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments');
        $visit = DB::table('appointments')->find($id);
        abort_unless($visit, 404);

        return response()->json(['practitioners' => $availability->practitionersFor((int) $visit->service_id, CarbonImmutable::parse($visit->starts_at), CarbonImmutable::parse($visit->occupied_until), $id)]);
    }

    public function index(Request $request, string $module): JsonResponse
    {
        $definition = $this->access->authorize($request->user(), $module);
        $request->validate(['from'=>'nullable|date','to'=>'nullable|date|after:from','staff_id'=>['nullable','regex:/^(\d+|none)$/'],'per_page'=>'nullable|integer|min:1|max:500','order'=>'nullable|in:asc,desc']);
        $query = DB::table($module);
        if ($search = $request->string('search')->trim()->value()) {
            $fields = array_keys(array_filter($definition['fields'], fn ($f) => in_array($f['type'], ['text', 'email', 'textarea', 'select'], true)));
            if ($fields) { $query->where(function ($q) use ($fields, $search, $module): void {
                foreach ($fields as $field) { $q->orWhere($field, 'like', '%'.$search.'%'); }
                if ($module === 'clients') { $q->orWhere('client_number', 'like', '%'.$search.'%'); }
                if ($module === 'appointments') { $this->matchVisit($q, $search); }
            }); }
            if ($module === 'invoices') {
                $query->where(function ($q) use ($search): void {
                    $q->where('number', 'like', '%'.$search.'%')->orWhereIn('client_id', DB::table('clients')->where('name', 'like', '%'.$search.'%')->select('id'));
                });
            }
        }
        if ($module === 'appointments') {
            if ($request->filled('from')) { $query->where('starts_at', '>=', $request->date('from')); }
            if ($request->filled('to')) { $query->where('starts_at', '<', $request->date('to')); }
            if ($request->filled('staff_id')) { $request->input('staff_id') === 'none' ? $query->whereNull('staff_id') : $query->where('staff_id', (int) $request->input('staff_id')); }
            if ($request->filled('status')) { $query->where('status', $request->input('status')); }
        }
        $byTime = $module === 'appointments' ? $request->input('order') : null;
        $ordered = match (true) {
            $module === 'website_faqs' => $query->orderBy('sort_order')->orderBy('id'),
            $byTime !== null => $query->orderBy('starts_at', $byTime)->orderBy('id', $byTime),
            default => $query->orderByDesc('id'),
        };
        $page = $ordered->paginate(min(500, max(1, $request->integer('per_page', 20))));
        $labels = [];
        $organization = null;
        $manageable = $module === 'users' ? $this->manageableRoles($request->user()) : [];
        foreach ($definition['fields'] as $key => $field) {
            if ($field['type'] === 'reference') { $labels[$key] = $this->modules->labels($field['source']); }
        }
        $rows = $page->getCollection()->map(function ($row) use ($request, $module, $labels, $manageable, &$organization): array {
            $row = (array) $row; unset($row['password'], $row['remember_token'], $row['path']);
            if ($module === 'users') {
                $membership=\Illuminate\Support\Facades\DB::table('branch_user')->where('branch_id',app(\App\Services\BranchContext::class)->requireBranch())->where('user_id',$row['id'])->first();
                $row['role_id']=$membership->role_id; $row['active']=$membership->active; $row['bookable']=(bool)$membership->bookable;
                $row['can_change']=! $row['is_org_owner'] && (int)$row['id'] !== $request->user()->id && in_array($membership->role_id,$manageable,true);
                $profile=DB::table('staff')->where('user_id',$row['id'])->first(['id','status']);
                $row['has_profile']=$profile && DB::table('service_staff')->where('staff_id',$profile->id)->exists();
                $row['takes_bookings']=$row['has_profile'] && $profile->status === 'active';
                $row['upcoming_bookings']=$profile?DB::table('appointments')->where('staff_id',$profile->id)->where('starts_at','>',now())->whereIn('status',['confirmed','checked_in'])->count():0;
                $row['organization_id_label']=$organization ??= \Illuminate\Support\Facades\DB::table('organizations')->where('id',$row['organization_id'])->value('name');
            }
            foreach ($labels as $key => $mapping) { $row[$key.'_label'] = $mapping[$row[$key] ?? ''] ?? '—'; }
            if ($module === 'appointments' && ! $row['staff_id']) { $row['staff_id_label'] = 'At check-in'; }
            if ($module === 'staff') { $row['working_days'] = json_decode($row['working_days'], true); }
            if ($module === 'website_messages') { $row['created_at_label'] = CarbonImmutable::parse($row['created_at'])->format('M j, Y · g:i A'); }
            if ($module === 'services') {
                $row['hours'] = json_encode(DB::table('service_hours')->where('service_id', $row['id'])->orderBy('weekday')->orderBy('starts_at')->get(['weekday', 'starts_at', 'ends_at'])
                    ->map(fn (object $hour): array => ['day' => (int) $hour->weekday, 'from' => substr($hour->starts_at, 0, 5), 'to' => substr($hour->ends_at, 0, 5)])->all());
                $row['done_by'] = DB::table('service_staff')->join('staff', 'staff.id', '=', 'service_staff.staff_id')->where('service_staff.service_id', $row['id'])->where('staff.status', 'active')->orderBy('staff.name')->pluck('staff.name');
            }
            if ($module === 'invoices') {
                $row['client_id_label'] = DB::table('clients')->where('id', $row['client_id'])->value('name');
                $row['paid_cents'] = (int) DB::table('payments')->where('invoice_id', $row['id'])->sum('amount_cents');
                $row['balance_cents'] = $row['total_cents'] - $row['paid_cents']; $row['status'] = $row['balance_cents'] === 0 ? 'paid' : ($row['paid_cents'] > 0 ? 'partial' : 'unpaid');
            }
            return $row;
        });
        $unlinked = $module === 'users' ? ['unlinked' => DB::table('staff')->whereNull('user_id')->where('status', 'active')->orderBy('name')->pluck('name')] : [];
        return response()->json($unlinked + ['rows' => $rows, 'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]);
    }

    /** Lets the appointments table find a visit by its client's name or phone, its treatment or its visit number (AM-000012). */
    private function matchVisit(Builder $query, string $search): void
    {
        $like = '%'.$search.'%';
        $query->orWhereIn('client_id', DB::table('clients')->where(fn (Builder $client) => $client->where('name', 'like', $like)->orWhere('phone', 'like', $like))->select('id'))
            ->orWhereIn('service_id', DB::table('services')->where('name', 'like', $like)->select('id'));
        if (preg_match('/^am-?0*(\d+)$/i', $search, $number)) {
            $query->orWhere('id', (int) $number[1]);
        }
    }

    public function save(ModuleRequest $request, string $module, ?int $id = null): JsonResponse
    {
        abort_if(in_array($module, ['roles', 'invoices'], true), 405);
        $id = $this->modules->save($module, $request->validated(), $request->user(), $id);
        $this->access->audit($request->user(), $request->route('id') ? 'updated' : 'created', $module, $id);
        return response()->json(['id' => $id, 'message' => 'Saved successfully.']);
    }

    public function deletion(Request $request, CatalogDeletion $catalog, string $module, int $id): JsonResponse
    {
        $this->authorizeDeletion($request, $module);

        return response()->json($catalog->check($module, $id));
    }

    public function delete(Request $request, CatalogDeletion $catalog, string $module, int $id): JsonResponse
    {
        $this->authorizeDeletion($request, $module);
        $name = $catalog->delete($module, $id);
        $this->access->audit($request->user(), 'deleted', $module, $id);

        return response()->json(['message' => "{$name} deleted."]);
    }

    private function authorizeDeletion(Request $request, string $module): void
    {
        $definition = $this->access->authorize($request->user(), $module, 'edit');
        abort_unless($definition['deletable'] ?? false, 405);
    }

    /** @return list<int> */
    private function manageableRoles(User $actor): array
    {
        return DB::table('roles')->get()->filter(fn (object $role): bool => app(BranchUserService::class)->canManage($actor, $role))->pluck('id')->all();
    }

    public function lookup(Request $request, string $module, string $field): JsonResponse
    {
        $definition = $this->access->authorize($request->user(), $module);
        $source = $definition['fields'][$field]['source'] ?? null;
        abort_unless($source, 404);
        if ($module === 'services' && $field === 'booking_consent_template_id') {
            $labels = DB::table('form_templates')->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all();
        } elseif ($module === 'users' && $field === 'role_id') {
            $allowed = [...$this->manageableRoles($request->user()), ...array_map('intval', explode(',', $request->string('ids')->value()))];
            $labels = DB::table('roles')->whereIn('id', $allowed)->orderBy('name')->get()->mapWithKeys(fn (object $role): array => [$role->id => $role->name.($role->active ? '' : ' (inactive)')])->all();
        } else {
            $labels = $this->modules->labels($source);
        }
        if ($source === 'appointments' && $module !== 'appointments' && $request->integer('client') > 0) {
            $visits = DB::table('appointments')->where('client_id', $request->integer('client'))->pluck('id')->map(fn ($id): string => (string) $id)->all();
            $labels = array_filter($labels, fn ($label, $id): bool => in_array((string) $id, $visits, true), ARRAY_FILTER_USE_BOTH);
        }
        $term = mb_strtolower($request->string('search')->value());
        $options = collect($labels)->filter(fn ($label, $id) => ! $term || str_contains(mb_strtolower($label), $term) || in_array((string) $id, explode(',', $request->string('ids')->value()), true))->take(500)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values();
        return response()->json($options);
    }

    public function photo(Request $request, int $id): mixed
    {
        $this->access->authorize($request->user(), 'photos');
        $photo = DB::table('photos')->find($id); abort_unless($photo, 404);
        return Storage::disk('local')->response($photo->path, 'client-file-'.$id, ['Content-Type' => $photo->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function client(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'clients');
        $client = DB::table('clients')->find($id); abort_unless($client, 404);
        $result = ['client' => $client];
        foreach (['appointments' => 'appointments', 'invoices' => 'invoices', 'client_packages' => 'packages', 'memberships' => 'membership_plans', 'tasks' => 'tasks', 'photos' => 'photos', 'consents' => 'form_templates'] as $table => $permission) {
            if ($request->user()->allowed($permission.'.view')) { $result[$table] = DB::table($table)->where('client_id', $id)->orderByDesc('id')->limit(100)->get()->map(function ($r) { unset($r->path); return $r; }); }
        }
        if ($request->user()->allowed('treatment_records.view')) { $result['treatment_records'] = DB::table('treatment_records')->whereIn('appointment_id', DB::table('appointments')->where('client_id', $id)->select('id'))->get(); }
        if ($request->user()->allowed('membership_plans.view')) { $result['reward_points'] = (int) DB::table('reward_entries')->where('client_id', $id)->sum('points'); }
        return response()->json($result);
    }
}
