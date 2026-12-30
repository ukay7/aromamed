<?php

namespace App\Http\Controllers;

use App\Http\Requests\CartLineRequest;
use App\Services\BookingAvailability;
use App\Services\BookingBox;
use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB;
use App\Services\BranchValidation;
use App\Services\ClinicAccess;
use App\Services\CustomerAccounts;
use App\Services\OrderService;
use App\Services\PractitionerName;
use App\Services\StaffCart;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Booking at the desk: the website's one-page booking box, for staff. Staff choose the client, add treatments
 * with their times, packages, products and gift cards to that client's booking, and confirm it into an order
 * with one appointment for each visit. A booking not confirmed yet is that client's draft: it is saved as it
 * is filled, stays while staff serve other clients, and can be opened again or discarded. Staff may give a
 * discount on the booking, an amount or a percent, which goes on to the order and its invoice.
 */
class StaffBookingController extends Controller
{
    public function __construct(private ClinicAccess $access, private StaffCart $carts) {}

    public function show(Request $request, BookingBox $box, BranchContext $context): View
    {
        $this->access->authorize($request->user(), 'appointments', 'create');
        $branch = DB::table('branches')->find($context->requireBranch());
        $settings = BranchDB::table('settings')->pluck('value', 'key');
        $done = $request->integer('done') ? $this->receipt($request->integer('done'), (string) ($settings['currency'] ?? $branch->currency)) : null;
        $client = ! $done && $request->integer('client') ? $this->client($request->integer('client'), false) : null;
        $cart = $this->carts->of((int) ($client?->id ?? 0), $request->user()->id);
        $pruned = $client ? $cart->prune() : 0;
        $catalogue = $done ? ['services' => collect(), 'packages' => collect(), 'products' => collect()] : $box->catalogue(false);
        $team = BranchDB::table('staff')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'user_id', 'branch_id']);

        return view('staff-booking', $catalogue + [
            'branch' => $branch, 'settings' => $settings, 'account' => null, 'people' => ['me' => null, 'others' => []], 'cart' => $cart->summary(), 'done' => $done,
            'drafts' => $this->draftList(),
            'desk' => [
                'client' => $client ? ['id' => (int) $client->id, 'name' => $client->name, 'phone' => (string) $client->phone, 'email' => (string) $client->email, 'alerts' => (string) $client->alerts] : null,
                'owned' => $client ? $cart->ownedPackages(true) : [],
                'team' => $team->map(fn (object $member): array => ['id' => (int) $member->id, 'name' => PractitionerName::display($member)])->all(),
                'does' => BranchDB::table('service_staff')->whereIn('staff_id', $team->pluck('id'))->get(['service_id', 'staff_id'])
                    ->groupBy('service_id')->map(fn ($rows) => $rows->pluck('staff_id')->map(fn ($id): int => (int) $id)->values())->all(),
                'clients' => $this->clientOptions('', $client ? (int) $client->id : null),
                'canAddClient' => $request->user()->allowed('clients.create'),
                'pruned' => $pruned,
                'open' => ['service' => $request->integer('service') ?: null, 'use' => $request->integer('use') ?: null],
            ],
        ]);
    }

    /** Clients for the picker at the top of the page, found by name, phone or email. */
    public function clients(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments', 'create');

        return response()->json($this->clientOptions($request->string('search')->trim()->value(), $request->integer('keep') ?: null));
    }

    /**
     * A walk-in who is not a client yet. Someone already on file with the same email, or the same phone and
     * first name, is opened instead of being added twice.
     */
    public function newClient(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments', 'create');
        $this->access->authorize($request->user(), 'clients', 'create');
        $data = $request->validate([
            'name' => 'required|string|max:100', 'phone' => 'required|string|max:40', 'email' => 'nullable|email|max:255',
        ], ['name.required' => 'Add the client’s full name.', 'phone.required' => 'Add a phone number for the client.']);
        $email = Str::lower(trim($data['email'] ?? ''));
        $phoneKey = CustomerAccounts::phoneKey($data['phone']);
        $existing = ($email !== '' ? BranchDB::table('clients')->whereRaw('lower(email) = ?', [$email])->orderBy('id')->first() : null)
            ?? ($phoneKey !== null ? BranchDB::table('clients')->whereRaw(CustomerAccounts::PHONE_SQL.' = ?', [$phoneKey])
                ->whereRaw(CustomerAccounts::FIRST_NAME_SQL.' = ?', [CustomerAccounts::firstName($data['name'])])->orderBy('id')->first() : null);
        if ($existing) {
            if ($existing->status !== 'active') {
                throw ValidationException::withMessages(['name' => $existing->name.' is already a client, but switched off. Switch them on under Clients first.']);
            }

            return response()->json(['id' => (int) $existing->id, 'existing' => true, 'message' => $existing->name.' is already a client. Their booking is open.']);
        }
        $id = BranchDB::table('clients')->insertGetId(['name' => trim($data['name']), 'phone' => trim($data['phone']), 'email' => $email ?: null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->access->audit($request->user(), 'created', 'clients', $id);

        return response()->json(['id' => $id, 'existing' => false, 'message' => 'Client added.']);
    }

    /**
     * Open times of a treatment for a week, as staff may book them: no booking notice, the client's other
     * visits and the visits already in their draft are busy, and each time lists the practitioners free for it.
     */
    public function slots(Request $request, BookingAvailability $availability): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments', 'create');
        $data = $request->validate([
            'service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'client_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $client = isset($data['client_id']) ? $this->client((int) $data['client_id']) : null;
        $options = ['notice' => false, 'team' => true] + ($client ? ['client' => (int) $client->id, 'busy' => $this->carts->of((int) $client->id)->busy()] : []);

        return response()->json(['days' => $availability->week((int) $data['service_id'], CarbonImmutable::parse($data['date'], config('app.timezone'))->startOfDay(), false, $options)]);
    }

    public function add(CartLineRequest $request): JsonResponse
    {
        $cart = $this->cartFor($request);
        $data = $request->validated();
        $visit = $data['type'] === 'service' ? $this->visit($request) : [];
        $id = match ($data['type']) {
            'gift_card' => null,
            'service' => (int) $request->input('service_id'),
            default => (int) ($data['id'] ?? 0),
        };
        $cart->add($data['type'], $id, (int) ($data['quantity'] ?? 1), $request->gift(), $visit);

        return response()->json(['message' => 'Added to the booking.', 'cart' => $cart->summary(), 'owned' => $cart->ownedPackages(true)]);
    }

    public function remove(Request $request, string $key): JsonResponse
    {
        $cart = $this->cartFor($request);
        $cart->remove($key);

        return response()->json(['message' => 'Removed from the booking.', 'cart' => $cart->summary(), 'owned' => $cart->ownedPackages(true)]);
    }

    /** Staff give a discount on the client's booking, or take it off: an amount, or a percent of the subtotal. */
    public function discount(Request $request): JsonResponse
    {
        $cart = $this->cartFor($request);
        $this->giveDiscount($request, $cart);

        return response()->json(['message' => 'Discount saved.', 'cart' => $cart->summary()]);
    }

    /**
     * Turns the client's draft into an order: every visit in it is booked, and the draft is gone. The discount
     * on the page is sent along, so the order has what staff typed even when they confirm straight after typing it.
     */
    public function confirm(Request $request, OrderService $orders): JsonResponse
    {
        $cart = $this->cartFor($request);
        $data = $request->validate(['notes' => 'nullable|string|max:1000']);
        if ($request->has('discount_type')) {
            $this->giveDiscount($request, $cart);
        }
        $orderId = $orders->placeAtDesk($cart, $request->integer('client_id'), $request->user(), $data['notes'] ?? null);
        $this->access->audit($request->user(), 'created', 'orders', $orderId);

        return response()->json(['message' => 'Booked.', 'redirect' => url('/admin/book?done='.$orderId)]);
    }

    /** Drafts waiting at the desk, newest first, for the page and for the Appointments screen. */
    public function drafts(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments', 'create');

        return response()->json(['drafts' => $this->draftList()]);
    }

    public function discard(Request $request, int $client): JsonResponse
    {
        $this->access->authorize($request->user(), 'appointments', 'create');
        $this->carts->of($client, $request->user()->id)->clear();

        return response()->json(['message' => 'Draft discarded.', 'drafts' => $this->draftList()]);
    }

    /** The draft of the client named in the request, for a staff member who may book. */
    private function cartFor(Request $request): StaffCart
    {
        $this->access->authorize($request->user(), 'appointments', 'create');
        $request->validate(['client_id' => 'required|integer|min:1'], ['client_id.required' => 'Choose the client first.']);

        return $this->carts->of((int) $this->client($request->integer('client_id'))->id, $request->user()->id);
    }

    /** Puts the discount typed on the page on the client's draft. Nothing or zero takes it off. */
    private function giveDiscount(Request $request, StaffCart $cart): void
    {
        $data = $request->validate([
            'discount_type' => ['required', Rule::in(['amount', 'percent'])],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [
            'discount_type.*' => 'Choose a discount in dollars or in percent.',
            'discount_value.*' => 'Type the discount as a number, like 10 or 12.50.',
        ]);
        $cart->giveDiscount($data['discount_type'], (float) ($data['discount_value'] ?? 0));
    }

    /** An active client of this branch. Without one the request stops, unless the page can simply open with no client. */
    private function client(int $id, bool $required = true): ?object
    {
        $client = BranchDB::table('clients')->where('status', 'active')->find($id, ['id', 'name', 'phone', 'email', 'alerts']);
        if (! $client && $required) {
            throw ValidationException::withMessages(['client_id' => 'Choose an active client.']);
        }

        return $client;
    }

    /**
     * The time, the practitioner and the package of a treatment staff add. A session of a package the client
     * already has costs nothing; buying a package with the visit makes it the first session.
     *
     * @return array{starts_at: string, package_id: int|null, client_package_id: int|null, staff_id: int|null, notes: string|null, person: array{for: string}, consent: null}
     */
    private function visit(Request $request): array
    {
        $data = $request->validate([
            'service_id' => ['bail', 'required', 'integer', BranchValidation::exists('services')],
            'package_id' => ['bail', 'nullable', 'integer', BranchValidation::exists('packages')],
            'client_package_id' => ['bail', 'nullable', 'integer', BranchValidation::exists('client_packages')],
            'staff_id' => ['bail', 'nullable', 'integer', BranchValidation::exists('staff')],
            'starts_at' => 'required|date_format:Y-m-d\\TH:i',
            'notes' => 'nullable|string|max:500',
        ], ['starts_at.required' => 'Choose a time first.']);
        if (! empty($data['package_id']) && ! empty($data['client_package_id'])) {
            throw ValidationException::withMessages(['package_id' => 'Use the client’s package or sell a new one, not both.']);
        }
        $whole = fn (string $key): ?int => ! empty($data[$key]) ? (int) $data[$key] : null;

        return [
            'starts_at' => $data['starts_at'], 'package_id' => $whole('package_id'), 'client_package_id' => $whole('client_package_id'), 'staff_id' => $whole('staff_id'),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null, 'person' => ['for' => 'me'], 'consent' => null,
        ];
    }

    /**
     * Up to 500 active clients for the picker, each as "Name · phone". A number typed without spaces or
     * dashes still finds its client, and so does a client number. The client being booked stays in the list
     * whatever was searched.
     *
     * @return list<array{id: int, label: string}>
     */
    private function clientOptions(string $search = '', ?int $keep = null): array
    {
        $digits = preg_replace('/\D/', '', $search);
        $label = fn (object $client): array => ['id' => (int) $client->id, 'label' => $client->name.(filled($client->phone) ? ' · '.$client->phone : (filled($client->email) ? ' · '.$client->email : ''))];
        $found = BranchDB::table('clients')->where('status', 'active')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $match) use ($search, $digits): void {
                $match->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('phone', 'like', '%'.$search.'%')->orWhere('client_number', 'like', '%'.$search.'%');
                if (strlen($digits) >= 3) {
                    $match->orWhereRaw("regexp_replace(coalesce(phone, ''), '[^0-9]', '') like ?", ['%'.$digits.'%']);
                }
            }))->orderBy('name')->limit(500)->get(['id', 'name', 'phone', 'email'])->map($label);
        $kept = $keep && ! $found->contains('id', $keep) ? BranchDB::table('clients')->where('id', $keep)->get(['id', 'name', 'phone', 'email'])->map($label) : collect();

        return $kept->concat($found)->values()->all();
    }

    /** @return list<array{client_id: int, name: string, count: int, total: string, by: string|null, updated: string}> */
    private function draftList(): array
    {
        $currency = (string) (BranchDB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD');

        return BranchDB::table('booking_drafts')->join('clients', 'clients.id', '=', 'booking_drafts.client_id')->leftJoin('users', 'users.id', '=', 'booking_drafts.user_id')
            ->where('clients.status', 'active')->orderByDesc('booking_drafts.updated_at')->limit(30)->get(['booking_drafts.client_id', 'booking_drafts.updated_at', 'clients.name', 'users.name as by'])
            ->map(function (object $draft) use ($currency): array {
                $priced = $this->carts->of((int) $draft->client_id)->priced();

                return [
                    'client_id' => (int) $draft->client_id, 'name' => $draft->name, 'count' => (int) collect($priced['lines'])->sum('quantity'),
                    'total' => BookingDocuments::shortMoney($priced['total_cents'], $currency), 'by' => $draft->by,
                    'updated' => CarbonImmutable::parse($draft->updated_at)->diffForHumans(),
                ];
            })->all();
    }

    /**
     * What was just booked, for the page staff land on after confirming.
     *
     * @return array<string, mixed>|null
     */
    private function receipt(int $orderId, string $currency): ?array
    {
        $order = BranchDB::table('orders')->join('clients', 'clients.id', '=', 'orders.client_id')->where('orders.id', $orderId)->where('orders.source', 'staff')
            ->first(['orders.id', 'orders.number', 'orders.client_id', 'orders.status', 'orders.subtotal_cents', 'orders.discount_cents', 'orders.discount_percent', 'orders.tax_cents', 'orders.total_cents', 'orders.notes', 'clients.name as client']);
        if (! $order) {
            return null;
        }
        $money = fn (int $cents): string => BookingDocuments::shortMoney($cents, $currency);
        $words = ['scheduled' => 'Booked', 'active' => 'Ready to book', 'to_collect' => 'To pick up', 'pending' => 'Active once paid', 'cancelled' => 'Cancelled', 'done' => 'Done', 'collected' => 'Picked up'];
        $items = BranchDB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get()->map(function (object $item) use ($money, $words): array {
            $visit = $item->appointment_id ? BranchDB::table('appointments')->find($item->appointment_id, ['id', 'starts_at', 'staff_id']) : null;

            return [
                'name' => $item->description.($item->quantity > 1 ? ' × '.$item->quantity : ''), 'price' => $money((int) $item->total_cents),
                'status' => $visit && $item->item_type === 'package' ? 'First session booked' : ($words[$item->status] ?? Str::headline($item->status)),
                'when' => $visit ? CarbonImmutable::parse($visit->starts_at)->format('D, M j · g:i A') : null,
                'reference' => $visit ? BookingDocuments::reference((int) $visit->id) : null,
                'practitioner' => $visit ? ($visit->staff_id ? PractitionerName::displayById((int) $visit->staff_id) : 'Practitioner at check-in') : null,
            ];
        })->all();

        return [
            'id' => (int) $order->id, 'number' => $order->number, 'client_id' => (int) $order->client_id, 'client' => $order->client, 'notes' => $order->notes, 'items' => $items,
            'visits' => count(array_filter($items, fn (array $item): bool => $item['reference'] !== null)),
            'subtotal' => $money((int) $order->subtotal_cents), 'tax' => $money((int) $order->tax_cents), 'total' => $money((int) $order->total_cents),
            'discount' => (int) $order->discount_cents > 0 ? $money((int) $order->discount_cents) : null,
            'discount_label' => OrderService::discountLabel($order->discount_percent),
            'owing' => (int) $order->total_cents > 0,
        ];
    }
}
