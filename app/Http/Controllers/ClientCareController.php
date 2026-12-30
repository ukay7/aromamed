<?php

namespace App\Http\Controllers;

use App\Models\CustomerAccount;
use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB as DB;
use App\Services\ClinicAccess;
use App\Services\CustomerAccounts;
use App\Services\FollowUps;
use App\Services\FormSchema;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * One client's whole file for the profile page, follow-ups for the calendar and dashboard,
 * and notes added to a finished treatment record.
 */
class ClientCareController extends Controller
{
    public function __construct(private ClinicAccess $access, private FollowUps $followUps) {}

    public function overview(Request $request, int $id, FormSchema $forms): JsonResponse
    {
        $user = $request->user();
        $this->access->authorize($user, 'clients');
        $client = DB::table('clients')->find($id);
        abort_unless($client, 404);
        $account = \App\Services\CustomerAccounts::accountForClient($client);
        if ($account && ! empty($account->waiting)) {
            $account->own = true;
            $account->owner = null;
            $account->people = [];
            $account->counts = null;
        } elseif ($account) {
            $own = strtolower((string) $client->email) === strtolower($account->email);
            $people = DB::table('clients')->where('customer_account_id', $account->id)->where('id', '!=', $id)->orderBy('name')->get(['id', 'name', 'email']);
            $account->own = $own;
            $account->owner = $own ? null : $people->first(fn (object $person): bool => strtolower((string) $person->email) === strtolower($account->email));
            $account->people = $own ? $people->map(fn (object $person): array => ['id' => $person->id, 'name' => $person->name])->values() : [];
            $account->counts = $own ? app(\App\Services\CustomerAccounts::class)->visitCounts($account->id, $account->email) : null;
        }
        $bookedBy = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->join('clients', 'clients.id', '=', 'orders.client_id')
            ->whereIn('order_items.appointment_id', DB::table('appointments')->where('client_id', $id)->select('id'))->where('orders.client_id', '!=', $id)
            ->distinct()->orderBy('clients.name')->get(['clients.id', 'clients.name']);
        $visits = DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')->leftJoin('staff', 'staff.id', '=', 'appointments.staff_id')
            ->where('appointments.client_id', $id)->orderByDesc('appointments.starts_at')
            ->get(['appointments.*', 'services.name as service', 'staff.name as practitioner']);
        $records = DB::table('treatment_records')->whereIn('appointment_id', $visits->pluck('id'))->get()->keyBy('appointment_id');
        $notes = DB::table('record_amendments')->whereIn('treatment_record_id', $records->pluck('id'))->orderBy('id')->get()->groupBy('treatment_record_id');
        $photos = DB::table('photos')->where('client_id', $id)->orderByDesc('taken_on')->get(['id', 'appointment_id', 'caption', 'stage', 'taken_on', 'mime']);
        $followUps = DB::table('follow_ups')->leftJoin('services', 'services.id', '=', 'follow_ups.service_id')->leftJoin('users', 'users.id', '=', 'follow_ups.assigned_to')
            ->where('follow_ups.client_id', $id)->orderByDesc('follow_ups.due_on')->get(['follow_ups.*', 'services.name as service', 'users.name as assigned']);
        $packages = DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->where('client_packages.client_id', $id)
            ->orderByDesc('client_packages.id')->get(['client_packages.*', 'packages.name', 'packages.service_id']);
        $byEmail = app(CustomerAccounts::class)->codesByEmail();
        $result = [
            'client' => $client, 'account' => $account, 'booked_by' => $bookedBy, 'codes_by_email' => $byEmail,
            'can' => [
                'edit' => $user->allowed('clients.edit'), 'book' => $user->allowed('appointments.create'), 'invoice' => $user->allowed('invoices.create'),
                'forms' => $user->allowed('form_templates.create'), 'photos' => $user->allowed('photos.create'), 'records' => $user->allowed('treatment_records.create'),
                'follow_ups' => $user->allowed('follow_ups.create'),
                'account_code' => $user->allowed('clients.edit') && ! $byEmail,
            ],
        ];
        $result['visits'] = $visits->map(fn (object $visit): array => [
            'id' => $visit->id, 'reference' => BookingDocuments::reference($visit->id), 'starts_at' => $visit->starts_at, 'ends_at' => $visit->ends_at, 'status' => $visit->status,
            'service_id' => $visit->service_id, 'service' => $visit->service, 'practitioner' => $visit->practitioner, 'price_cents' => $visit->price_cents,
            'staff_id' => $visit->staff_id, 'client_id' => $visit->client_id, 'client_package_id' => $visit->client_package_id, 'duration' => $visit->duration,
            'buffer' => $visit->buffer, 'notes' => $visit->notes, 'room_id' => $visit->room_id, 'device_id' => $visit->device_id,
            'session' => $this->followUps->session($visit), 'follow_up_id' => $visit->follow_up_id, 'record' => $records[$visit->id]->status ?? null,
        ])->values();
        $result['treatments'] = $this->treatments($visits, $records, $notes, $photos, $followUps, $packages);
        if ($user->allowed('invoices.view')) {
            $result['invoices'] = $this->invoices($id);
            $result['orders'] = DB::table('orders')->where('client_id', $id)->orderByDesc('id')->get(['id', 'number', 'status', 'total_cents', 'created_at', 'invoice_id'])
                ->map(fn (object $order): array => (array) $order + ['items' => DB::table('order_items')->where('order_id', $order->id)->pluck('description')]);
            $result['gift_cards'] = DB::table('gift_cards')->where(fn ($query) => $query->where('purchaser_client_id', $id)->orWhere('holder_client_id', $id))
                ->orderByDesc('id')->get(['id', 'code', 'kind', 'initial_cents', 'balance_cents', 'status', 'recipient_name', 'purchaser_client_id', 'holder_client_id'])
                ->map(function (object $card): object {
                    $card->code = \App\Services\GiftCards::pretty($card->code);

                    return $card;
                });
        }
        if ($user->allowed('packages.view')) {
            $result['packages'] = $packages->map(fn (object $package): array => [
                'id' => $package->id, 'name' => $package->name, 'sessions_total' => $package->sessions_total, 'sessions_used' => $package->sessions_used,
                'booked' => DB::table('appointments')->where('client_package_id', $package->id)->whereIn('status', ['confirmed', 'checked_in'])->count(),
                'expires_on' => $package->expires_on, 'service_id' => $package->service_id,
            ])->values();
        }
        if ($user->allowed('form_templates.view')) {
            $result['forms'] = [
                'signed' => DB::table('consents')->join('form_templates', 'form_templates.id', '=', 'consents.form_template_id')->where('consents.client_id', $id)
                    ->orderByDesc('consents.signed_at')->get(['consents.id', 'consents.appointment_id', 'consents.signed_at', 'consents.recorded_by', 'form_templates.name', 'form_templates.kind']),
                'pending' => $forms->pending($id),
                'available' => DB::table('form_templates')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'kind']),
            ];
        }
        if ($user->allowed('photos.view')) {
            $result['photos'] = $photos;
        }
        $result['follow_ups'] = $followUps;
        $result['points'] = $user->allowed('membership_plans.view') ? (int) DB::table('reward_entries')->where('client_id', $id)->sum('points') : null;

        return response()->json($result);
    }

    /** Staff confirm a client's email when the client cannot reach the code. */
    public function verifyEmail(Request $request, int $id, CustomerAccounts $accounts): JsonResponse
    {
        $this->access->authorize($request->user(), 'clients', 'edit');
        $client = DB::table('clients')->find($id);
        $account = $client ? CustomerAccounts::accountForClient($client) : null;
        abort_unless($account, 422, 'This client has no online account yet.');
        $accounts->confirm(CustomerAccount::findOrFail($account->id));
        $this->access->audit($request->user(), 'verified email', 'clients', $id);

        return response()->json(['message' => ($accounts->codesByEmail() ? 'Email marked as verified.' : 'Account confirmed.').' The client can sign in now.']);
    }

    /**
     * Online sign-ups that wait for the clinic, where no code can reach a client by email: people the clinic
     * already has records for. Staff confirm them once they are sure who it is.
     */
    public function waitingAccounts(Request $request, CustomerAccounts $accounts): JsonResponse
    {
        $user = $request->user();
        $this->access->authorize($user, 'clients');
        if ($accounts->codesByEmail() || ! $user->allowed('clients.edit')) {
            return response()->json([]);
        }
        $context = app(BranchContext::class);
        $waiting = [];
        foreach (CustomerAccount::where('organization_id', $context->organizationId)->whereNull('email_verified_at')->orderByDesc('id')->limit(100)->get() as $account) {
            $records = $accounts->earlierRecords($account);
            if ($records->isEmpty()) {
                continue;
            }
            $phone = CustomerAccounts::phoneKey($account->phone);
            $onFile = $records->map(fn (object $record): ?string => CustomerAccounts::phoneKey($record->phone))->filter();
            $waiting[] = [
                'id' => $account->id, 'name' => $account->name, 'email' => $account->email, 'phone' => $account->phone, 'signed_up' => (string) $account->created_at,
                'client_id' => $records->firstWhere('branch_id', $context->branchId)?->id,
                'phone_matches' => $onFile->isEmpty() ? null : $onFile->contains($phone),
            ];
        }

        return response()->json($waiting);
    }

    /** Staff confirm a waiting sign-up from the list. It also works for one that has no client record to open yet. */
    public function confirmAccount(Request $request, int $id, CustomerAccounts $accounts): JsonResponse
    {
        $this->access->authorize($request->user(), 'clients', 'edit');
        $account = CustomerAccount::where('organization_id', app(BranchContext::class)->organizationId)->findOrFail($id);
        $accounts->confirm($account);
        $this->access->audit($request->user(), 'confirmed online account', 'customer_accounts', $account->id);

        return response()->json(['message' => $account->name.' can sign in now.']);
    }

    /** Staff take away a sign-up that was never confirmed, for example when the client says it was not theirs. */
    public function removeAccount(Request $request, int $id, CustomerAccounts $accounts): JsonResponse
    {
        $this->access->authorize($request->user(), 'clients', 'edit');
        $account = CustomerAccount::where('organization_id', app(BranchContext::class)->organizationId)->findOrFail($id);
        $accounts->removeSignUp($account);
        $this->access->audit($request->user(), 'removed online sign-up', 'customer_accounts', $id);

        return response()->json(['message' => 'Sign-up removed. The person can sign up again.']);
    }

    /**
     * A code that staff read out to a client who cannot get one by email, so the client can choose a new
     * password. Only where the server has no email service; with one, the client asks for the code themselves.
     */
    public function accountCode(Request $request, int $id, CustomerAccounts $accounts): JsonResponse
    {
        $this->access->authorize($request->user(), 'clients', 'edit');
        abort_if($accounts->codesByEmail(), 422, 'Codes go out by email. The client asks for one under Forgot password.');
        $client = DB::table('clients')->find($id);
        $account = $client ? CustomerAccounts::accountForClient($client) : null;
        abort_unless($account && strtolower((string) $client->email) === strtolower($account->email), 422, 'This client has no online account of their own.');
        abort_unless($account->email_verified_at, 422, 'This sign-up is not confirmed yet. Confirm it first.');
        $code = $accounts->codeFromStaff(CustomerAccount::findOrFail($account->id));
        $this->access->audit($request->user(), 'gave a password code', 'clients', $id);

        return response()->json(['code' => $code, 'email' => $account->email, 'minutes' => CustomerAccounts::CODE_MINUTES]);
    }

    /** Open follow-ups between two dates, drawn on the calendar as reminders, not visits. */
    public function calendar(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'follow_ups');
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after:from']);

        return response()->json($this->followUps->between(CarbonImmutable::parse($data['from'])->toDateString(), CarbonImmutable::parse($data['to'])->toDateString()));
    }

    public function followUp(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'follow_ups');
        $followUp = DB::table('follow_ups')->join('clients', 'clients.id', '=', 'follow_ups.client_id')->leftJoin('services', 'services.id', '=', 'follow_ups.service_id')
            ->leftJoin('users', 'users.id', '=', 'follow_ups.assigned_to')->where('follow_ups.id', $id)
            ->first(['follow_ups.*', 'clients.name as client', 'clients.phone', 'clients.email', 'services.name as service', 'users.name as assigned']);
        abort_unless($followUp, 404);
        $chain = [];
        $visit = $followUp->appointment_id;
        while ($visit && count($chain) < 20) {
            $row = DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')->where('appointments.id', $visit)
                ->first(['appointments.id', 'appointments.starts_at', 'appointments.status', 'appointments.follow_up_id', 'appointments.client_package_id', 'services.name as service']);
            if (! $row) {
                break;
            }
            array_unshift($chain, ['id' => $row->id, 'reference' => BookingDocuments::reference($row->id), 'starts_at' => $row->starts_at, 'status' => $row->status, 'service' => $row->service, 'session' => $this->followUps->session($row)]);
            $visit = $row->follow_up_id ? DB::table('follow_ups')->where('id', $row->follow_up_id)->value('appointment_id') : null;
        }
        $next = $followUp->booked_appointment_id ? DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')
            ->where('appointments.id', $followUp->booked_appointment_id)->first(['appointments.id', 'appointments.starts_at', 'appointments.status', 'services.name as service']) : null;

        return response()->json(['follow_up' => $followUp, 'chain' => $chain, 'next' => $next ? (array) $next + ['reference' => BookingDocuments::reference($next->id), 'session' => $this->followUps->session(DB::table('appointments')->find($next->id))] : null]);
    }

    public function updateFollowUp(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'follow_ups', 'edit');
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'contacted', 'closed'])], 'note' => 'nullable|string|max:2000', 'due_on' => 'nullable|date']);
        $followUp = DB::table('follow_ups')->find($id);
        abort_unless($followUp, 404);
        abort_if($followUp->status === 'booked', 422, 'This follow-up is already booked.');
        $step = ['open' => 'Reopened', 'contacted' => 'Called', 'closed' => 'Closed'][$data['status']];
        $timezone = DB::table('settings')->where('key', 'timezone')->value('value') ?: config('app.timezone');
        $entry = now($timezone)->format('M j, g:i A').' · '.$request->user()->name.' · '.$step.(! empty($data['note']) ? ': '.trim($data['note']) : '');
        $notes = trim(($followUp->notes ? $followUp->notes."\n" : '').$entry);
        DB::table('follow_ups')->where('id', $id)->update(['status' => $data['status'], 'notes' => $notes ?: null, 'due_on' => $data['due_on'] ?? $followUp->due_on, 'updated_at' => now()]);

        return response()->json(['message' => ['open' => 'Follow-up reopened.', 'contacted' => 'Marked as called.', 'closed' => 'Follow-up closed.'][$data['status']]]);
    }

    /** A note added to a finished treatment record. The record itself never changes. */
    public function recordNote(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'treatment_records', 'edit');
        $data = $request->validate(['note' => 'required|string|max:5000']);
        abort_unless(DB::table('treatment_records')->where('id', $id)->where('status', 'finalized')->exists(), 422, 'Edit the record itself until it is finalized.');
        DB::table('record_amendments')->insert(['treatment_record_id' => $id, 'author_id' => $request->user()->id, 'note' => $data['note'], 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'Note added to the record.']);
    }

    /**
     * Each treatment the client has had, as one file: its visits in order, what was done, photos and follow-ups.
     *
     * @return list<array<string, mixed>>
     */
    private function treatments(Collection $visits, Collection $records, Collection $notes, Collection $photos, Collection $followUps, Collection $packages): array
    {
        $authors = DB::table('users')->pluck('name', 'id');

        return $visits->groupBy('service_id')->map(function (Collection $group) use ($records, $notes, $photos, $followUps, $packages, $authors): array {
            $first = $group->first();
            $ordered = $group->sortBy('starts_at')->values();

            return [
                'service_id' => $first->service_id, 'service' => $first->service, 'visits' => $ordered->count(),
                'done' => $ordered->where('status', 'completed')->count(), 'last' => $ordered->last()->starts_at,
                'next' => $ordered->first(fn (object $visit): bool => in_array($visit->status, ['confirmed', 'checked_in'], true) && $visit->starts_at >= now()->toDateTimeString())?->starts_at,
                'packages' => $packages->where('service_id', $first->service_id)->map(fn (object $package): array => ['name' => $package->name, 'used' => $package->sessions_used, 'total' => $package->sessions_total])->values(),
                'timeline' => $ordered->map(function (object $visit) use ($records, $notes, $photos, $followUps, $authors): array {
                    $record = $records[$visit->id] ?? null;

                    return [
                        'id' => $visit->id, 'reference' => BookingDocuments::reference($visit->id), 'starts_at' => $visit->starts_at, 'status' => $visit->status,
                        'practitioner' => $visit->practitioner, 'session' => $this->followUps->session($visit), 'from_follow_up' => $visit->follow_up_id,
                        'record' => $record ? [
                            'id' => $record->id, 'status' => $record->status, 'assessment' => $record->assessment, 'treatment' => $record->treatment, 'aftercare' => $record->aftercare,
                            'author' => $authors[$record->author_id] ?? null,
                            'notes' => ($notes[$record->id] ?? collect())->map(fn (object $note): array => ['note' => $note->note, 'at' => $note->created_at, 'author' => $authors[$note->author_id] ?? null])->values(),
                        ] : null,
                        'photos' => $photos->where('appointment_id', $visit->id)->values(),
                        'follow_ups' => $followUps->where('appointment_id', $visit->id)->values(),
                    ];
                })->values(),
            ];
        })->sortByDesc('last')->values()->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function invoices(int $clientId): Collection
    {
        $paid = DB::table('payments')->selectRaw('invoice_id, sum(amount_cents) as paid')->groupBy('invoice_id')->pluck('paid', 'invoice_id');

        return DB::table('invoices')->where('client_id', $clientId)->orderByDesc('id')->get(['id', 'number', 'total_cents', 'due_on', 'created_at'])
            ->map(fn (object $invoice): array => (array) $invoice + ['paid_cents' => (int) ($paid[$invoice->id] ?? 0), 'balance_cents' => $invoice->total_cents - (int) ($paid[$invoice->id] ?? 0)]);
    }
}
