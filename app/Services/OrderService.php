<?php

namespace App\Services;

use App\Models\CustomerAccount;
use App\Models\User;
use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orders. An order is placed from a cart, on the website by the client or at the desk by staff, and paid at
 * the clinic. Each treatment in it is booked at the time chosen in the cart, for the account holder or for
 * someone they booked for; a package is ready to book at once, products are picked up, and a gift card turns
 * on once it is paid. Staff turn the whole order into one invoice, and a gift card code given at checkout
 * pays towards it. A discount staff gave at the desk is kept on the order and goes on to its invoice.
 */
class OrderService
{
    public function __construct(private ShopCart $cart, private GiftCards $giftCards, private AppointmentService $appointments) {}

    public static function number(int $orderId): string
    {
        return 'ORD-'.str_pad((string) $orderId, 6, '0', STR_PAD_LEFT);
    }

    /** The words beside a discount: "Discount", or "Discount (10%)" when it was given as a percent. */
    public static function discountLabel(float|string|null $percent): string
    {
        return $percent === null ? 'Discount' : 'Discount ('.rtrim(rtrim(number_format((float) $percent, 2, '.', ''), '0'), '.').'%)';
    }

    /** The account holder's own client record in the current branch, made or linked when needed. */
    public function clientFor(CustomerAccount $account): int
    {
        $email = Str::lower($account->email);
        $client = DB::table('clients')->where('customer_account_id', $account->id)->whereRaw('lower(email) = ?', [$email])->orderBy('id')->lockForUpdate()->first()
            ?? DB::table('clients')->whereRaw('lower(email) = ?', [$email])->orderBy('id')->lockForUpdate()->first();
        if ($client) {
            DB::table('clients')->where('id', $client->id)->update(['customer_account_id' => $account->id, 'phone' => $client->phone ?: $account->phone, 'updated_at' => now()]);

            return $client->id;
        }

        return DB::table('clients')->insertGetId([
            'name' => $account->name, 'email' => $account->email, 'phone' => $account->phone, 'status' => 'active',
            'customer_account_id' => $account->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * The client record of someone the account holder books for, so the same person is not added twice.
     * They are found by their own email, by phone and first name, or by name among the people already on
     * this account. A record the clinic or another account already has is used as it is: it is not moved
     * to this account and not changed, so that person's history stays private.
     *
     * @param  array{name: string, email?: string, phone?: string}  $person
     */
    public function personFor(CustomerAccount $account, array $person): int
    {
        $name = trim($person['name']);
        $email = Str::lower(trim($person['email'] ?? ''));
        $email = $email === Str::lower($account->email) ? '' : $email;
        $phone = trim($person['phone'] ?? '');
        $phoneKey = CustomerAccounts::phoneKey($phone);
        $notMe = fn () => DB::table('clients')->where(fn ($query) => $query->whereNull('email')->orWhereRaw('lower(email) != ?', [Str::lower($account->email)]))->orderBy('id')->lockForUpdate();
        $client = ($email !== '' ? $notMe()->whereRaw('lower(email) = ?', [$email])->first() : null)
            ?? ($phoneKey !== null ? $notMe()->whereRaw(CustomerAccounts::PHONE_SQL.' = ?', [$phoneKey])->whereRaw(CustomerAccounts::FIRST_NAME_SQL.' = ?', [CustomerAccounts::firstName($name)])->first() : null)
            ?? $notMe()->where('customer_account_id', $account->id)->whereRaw('lower(name) = ?', [Str::lower($name)])->first();
        if ($client) {
            if ((int) $client->customer_account_id === $account->id) {
                DB::table('clients')->where('id', $client->id)->update(['email' => $client->email ?: ($email ?: null), 'phone' => $client->phone ?: ($phone ?: null), 'updated_at' => now()]);
            }

            return $client->id;
        }

        return DB::table('clients')->insertGetId([
            'name' => $name, 'email' => $email ?: null, 'phone' => $phone ?: null, 'status' => 'active',
            'customer_account_id' => $account->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function place(CustomerAccount $account, ?string $notes = null, ?string $giftCode = null): int
    {
        return DB::transaction(function () use ($account, $notes, $giftCode): int {
            $priced = $this->cart->priced();
            if (! $priced['lines']) {
                throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
            }
            $card = $giftCode ? $this->giftCards->usable($giftCode) : null;
            if ($card && $card->kind !== 'amount') {
                throw ValidationException::withMessages(['gift_card_code' => 'This card is for a package. Add it to your packages from Gift cards in your account.']);
            }
            $clientId = $this->clientFor($account);
            $orderId = DB::table('orders')->insertGetId([
                'number' => 'new-'.Str::random(12), 'client_id' => $clientId, 'customer_account_id' => $account->id, 'source' => 'online', 'status' => 'placed',
                'subtotal_cents' => $priced['subtotal_cents'], 'tax_cents' => $priced['tax_cents'], 'total_cents' => $priced['total_cents'],
                'gift_card_id' => $card?->id, 'notes' => $notes ?: null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $number = self::number($orderId);
            DB::table('orders')->where('id', $orderId)->update(['number' => $number]);
            foreach ($priced['lines'] as $line) {
                if ($line['type'] === 'service') {
                    $person = $line['visit']['person'];
                    $this->addVisit($orderId, $person['for'] === 'me' ? $clientId : $this->personFor($account, $person), $line, [
                        'for' => $person['for'] === 'me' ? $account->name : $person['name'],
                        'note' => 'Booked online in order '.$number.' by '.$account->name.' ('.$account->email.').',
                        'online' => true,
                    ]);

                    continue;
                }
                $this->addItem($orderId, $clientId, $line, null);
            }
            $this->cart->clear();

            return $orderId;
        }, 3);
    }

    /**
     * Staff confirm the booking they filled for a client at the desk. Every visit in it becomes an appointment
     * of that client, with the practitioner staff chose or none until check-in, and the rest becomes order
     * items exactly as on the website. The discount given on the draft is kept on the order. The draft is emptied.
     */
    public function placeAtDesk(StaffCart $cart, int $clientId, User $user, ?string $notes = null): int
    {
        return DB::transaction(function () use ($cart, $clientId, $user, $notes): int {
            $priced = $cart->priced();
            if (! $priced['lines']) {
                throw ValidationException::withMessages(['cart' => 'Add a treatment, a package or a gift card first.']);
            }
            if ($priced['removed']) {
                throw ValidationException::withMessages(['cart' => 'Something in this booking is no longer offered. Refresh the page to see what is left.']);
            }
            $taken = collect($cart->summary()['lines'])->firstWhere('stale', true);
            if ($taken) {
                throw ValidationException::withMessages(['cart' => $taken['name'].' · '.$taken['detail'].' is no longer free. Remove it and choose another time.']);
            }
            $given = $cart->discountGiven();
            if ($given['type'] === 'amount' && $given['value'] > $priced['subtotal_cents']) {
                throw ValidationException::withMessages(['discount' => 'The discount is more than the subtotal of this booking. Lower it or take it off.']);
            }
            $client = DB::table('clients')->lockForUpdate()->find($clientId);
            if (! $client || $client->status !== 'active') {
                throw ValidationException::withMessages(['cart' => 'Choose an active client.']);
            }
            $orderId = DB::table('orders')->insertGetId([
                'number' => 'new-'.Str::random(12), 'client_id' => $clientId, 'customer_account_id' => $client->customer_account_id, 'source' => 'staff', 'status' => 'placed',
                'subtotal_cents' => $priced['subtotal_cents'], 'discount_cents' => $priced['discount_cents'],
                'discount_percent' => $given['type'] === 'percent' && $priced['discount_cents'] > 0 ? $given['value'] / 100 : null,
                'tax_cents' => $priced['tax_cents'], 'total_cents' => $priced['total_cents'],
                'notes' => $notes ?: null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $number = self::number($orderId);
            DB::table('orders')->where('id', $orderId)->update(['number' => $number]);
            foreach ($priced['lines'] as $line) {
                if ($line['type'] === 'service') {
                    $this->addVisit($orderId, $clientId, $line, ['for' => $client->name, 'note' => 'Booked by '.$user->name.' in order '.$number.'.', 'online' => false]);

                    continue;
                }
                $this->addItem($orderId, $clientId, $line, $user->id);
            }
            $cart->clear();

            return $orderId;
        }, 3);
    }

    /**
     * Books a treatment from a cart at its chosen time. With a package, the package is bought for the person
     * visiting and this is its first session. At the desk staff may instead use a package the client already
     * has, and choose the practitioner; a website booking keeps the booking notice and leaves the practitioner
     * for check-in.
     *
     * @param  array<string, mixed>  $line  a priced cart line
     * @param  array{for: string, note: string, online: bool}  $booking  who the visit is for, the note kept on it, and where it was booked
     */
    private function addVisit(int $orderId, int $clientId, array $line, array $booking): void
    {
        $visit = $line['visit'];
        $service = DB::table('services')->find($line['id']);
        $package = ! empty($visit['package_id']) ? DB::table('packages')->find($visit['package_id']) : null;
        $itemId = DB::table('order_items')->insertGetId([
            'order_id' => $orderId, 'item_type' => $package ? 'package' : 'service', 'item_id' => $package?->id ?? $service->id,
            'description' => $line['name'].(! $package && ! empty($visit['client_package_id']) ? ' · package session' : ''),
            'quantity' => 1, 'unit_price_cents' => $line['unit_cents'], 'total_cents' => $line['total_cents'], 'status' => $package ? 'active' : 'scheduled',
            'details' => json_encode(['client_id' => $clientId, 'for' => $booking['for']]), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bought = null;
        if ($package) {
            $bought = DB::table('client_packages')->insertGetId([
                'client_id' => $clientId, 'package_id' => $package->id, 'starts_on' => today(), 'expires_on' => today()->addDays($package->valid_days),
                'sessions_total' => $package->sessions, 'sessions_used' => 0, 'order_item_id' => $itemId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        try {
            if ($booking['online']) {
                $this->checkNotice($visit['starts_at']);
            }
            $appointmentId = $this->appointments->save([
                'client_id' => $clientId, 'service_id' => $service->id, 'staff_id' => $visit['staff_id'] ?? null, 'starts_at' => $visit['starts_at'],
                'duration' => $service->duration, 'buffer' => $service->buffer, 'status' => 'confirmed', 'client_package_id' => $bought ?? ($visit['client_package_id'] ?? null),
                'notes' => trim($booking['note'].' '.($visit['notes'] ?? '')),
            ]);
        } catch (ValidationException $problem) {
            throw ValidationException::withMessages(['cart' => $booking['online']
                ? $line['name'].' on '.$line['detail'].' is no longer free. Remove it from your cart and choose another time.'
                : $line['name'].' · '.$line['detail'].': '.collect($problem->errors())->flatten()->first()]);
        }
        DB::table('order_items')->where('id', $itemId)->update(['appointment_id' => $appointmentId, 'client_package_id' => $bought, 'updated_at' => now()]);
        if (! empty($visit['consent'])) {
            DB::table('consents')->insert($visit['consent'] + ['client_id' => $clientId, 'appointment_id' => $appointmentId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @param array<string, mixed> $line a priced cart line */
    private function addItem(int $orderId, int $clientId, array $line, ?int $userId): void
    {
        $item = static fn (array $values): int => DB::table('order_items')->insertGetId($values + ['order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);
        if ($line['type'] === 'package') {
            $package = DB::table('packages')->find($line['id']);
            for ($i = 0; $i < $line['quantity']; $i++) {
                $itemId = $item(['item_type' => 'package', 'item_id' => $package->id, 'description' => $line['name'], 'quantity' => 1, 'unit_price_cents' => $line['unit_cents'], 'total_cents' => $line['unit_cents'], 'status' => 'active']);
                $clientPackage = DB::table('client_packages')->insertGetId([
                    'client_id' => $clientId, 'package_id' => $package->id, 'starts_on' => today(), 'expires_on' => today()->addDays($package->valid_days),
                    'sessions_total' => $package->sessions, 'sessions_used' => 0, 'order_item_id' => $itemId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('order_items')->where('id', $itemId)->update(['client_package_id' => $clientPackage]);
            }

            return;
        }
        if ($line['type'] === 'product') {
            $item(['item_type' => 'product', 'item_id' => $line['id'], 'description' => $line['name'], 'quantity' => $line['quantity'], 'unit_price_cents' => $line['unit_cents'], 'total_cents' => $line['total_cents'], 'status' => 'to_collect']);

            return;
        }
        $gift = $line['gift'];
        $itemId = $item(['item_type' => 'gift_card', 'item_id' => 0, 'description' => $line['name'], 'quantity' => 1, 'unit_price_cents' => $line['unit_cents'], 'total_cents' => $line['total_cents'], 'status' => 'pending', 'details' => json_encode($gift)]);
        $card = $this->giftCards->issue([
            'kind' => $gift['kind'] === 'package' ? 'package' : 'amount', 'amount_cents' => $line['unit_cents'], 'package_id' => $gift['package_id'] ?? null,
            'recipient_name' => $gift['recipient_name'], 'recipient_email' => $gift['recipient_email'] ?? null, 'recipient_phone' => $gift['recipient_phone'] ?? null,
            'message' => $gift['message'] ?? null, 'purchaser_client_id' => $clientId, 'order_item_id' => $itemId, 'status' => 'pending',
        ], $userId);
        DB::table('order_items')->where('id', $itemId)->update(['item_id' => $card, 'gift_card_id' => $card]);
    }

    /**
     * Books a time for something the client bought: a treatment from an order, or the next session of a package.
     * The time must be one the treatment is offered at; the practitioner is chosen at check-in.
     *
     * @param  array{order_item_id?: int|null, client_package_id?: int|null, starts_at: string}  $data
     * @param  list<int>  $clientIds  the clients this account may act for
     */
    public function schedule(array $data, array $clientIds): int
    {
        return DB::transaction(function () use ($data, $clientIds): int {
            $orderItem = null;
            $package = null;
            if (! empty($data['order_item_id'])) {
                $orderItem = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('order_items.id', $data['order_item_id'])
                    ->whereIn('orders.client_id', $clientIds)->where('orders.status', '!=', 'cancelled')->lockForUpdate()
                    ->first(['order_items.*', 'orders.client_id', 'orders.number']);
                if (! $orderItem || $orderItem->item_type !== 'service' || $orderItem->status !== 'to_schedule') {
                    throw ValidationException::withMessages(['order_item_id' => 'This treatment is already booked or is not yours.']);
                }
                $serviceId = (int) $orderItem->item_id;
                $clientId = (int) $orderItem->client_id;
            } else {
                $package = DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')->whereIn('client_packages.client_id', $clientIds)
                    ->where('client_packages.id', $data['client_package_id'] ?? 0)->first(['client_packages.*', 'packages.service_id', 'packages.name']);
                if (! $package) {
                    throw ValidationException::withMessages(['client_package_id' => 'This package is not yours.']);
                }
                $serviceId = (int) $package->service_id;
                $clientId = (int) $package->client_id;
            }
            $this->checkNotice($data['starts_at']);
            $service = DB::table('services')->where('status', 'active')->find($serviceId);
            $start = CarbonImmutable::parse($data['starts_at']);
            $offered = $service ? app(BookingAvailability::class)->week($serviceId, $start->startOfDay(), false)[0]['slots'] : [];
            if (! in_array($start->format('H:i'), $offered, true)) {
                throw ValidationException::withMessages(['starts_at' => 'That time was just taken or is not offered. Please choose another time.']);
            }
            $appointmentId = $this->appointments->save([
                'client_id' => $clientId, 'service_id' => $serviceId, 'staff_id' => null, 'starts_at' => $data['starts_at'],
                'duration' => $service->duration, 'buffer' => $service->buffer, 'status' => 'confirmed', 'client_package_id' => $package?->id,
                'notes' => $orderItem ? 'Booked online from order '.$orderItem->number.'.' : 'Booked online with package '.$package->name.'.',
            ]);
            if ($orderItem) {
                DB::table('order_items')->where('id', $orderItem->id)->update(['appointment_id' => $appointmentId, 'status' => 'scheduled', 'updated_at' => now()]);
            }

            return $appointmentId;
        }, 3);
    }

    /**
     * A client cancels their own visit. The time is freed at once, and a treatment from an order can be booked again.
     *
     * @param  list<int>  $clientIds
     */
    public function cancelVisit(int $appointmentId, array $clientIds): void
    {
        DB::transaction(function () use ($appointmentId, $clientIds): void {
            $visit = DB::table('appointments')->whereIn('client_id', $clientIds)->lockForUpdate()->find($appointmentId);
            if (! $visit || ! in_array($visit->status, ['confirmed'], true)) {
                throw ValidationException::withMessages(['appointment' => 'This visit cannot be cancelled online.']);
            }
            $hours = $this->cancellationHours();
            if (CarbonImmutable::parse($visit->starts_at)->lt(now()->addHours($hours))) {
                throw ValidationException::withMessages(['appointment' => "Visits can be cancelled online up to {$hours} hours before. Please call the clinic."]);
            }
            DB::table('appointments')->where('id', $visit->id)->update(['status' => 'cancelled', 'notes' => trim(($visit->notes ?? '')."\nCancelled online by the client on ".now()->format('M j, Y g:i A').'.'), 'updated_at' => now()]);
            DB::table('order_items')->where('appointment_id', $visit->id)->update(['appointment_id' => null, 'status' => 'to_schedule', 'updated_at' => now()]);
            DB::table('follow_ups')->where('booked_appointment_id', $visit->id)->update(['status' => 'open', 'booked_appointment_id' => null, 'updated_at' => now()]);
        }, 3);
    }

    public function cancellationHours(): int
    {
        return (int) (DB::table('settings')->where('key', 'cancellation_notice_hours')->value('value') ?? 12);
    }

    /** Staff turn an order into one invoice for everything in it, with the discount given on the order. */
    public function invoice(int $orderId, User $user): int
    {
        return DB::transaction(function () use ($orderId, $user): int {
            $order = DB::table('orders')->lockForUpdate()->find($orderId);
            abort_unless($order, 404);
            if ($order->invoice_id) {
                return $order->invoice_id;
            }
            if ($order->status === 'cancelled') {
                throw ValidationException::withMessages(['order' => 'This order is cancelled.']);
            }
            $lines = [];
            foreach (DB::table('order_items')->where('order_id', $orderId)->where('status', '!=', 'cancelled')->orderBy('id')->get() as $item) {
                $line = ['description' => $item->description, 'quantity' => $item->quantity, 'unit_price_cents' => $item->unit_price_cents, 'total_cents' => $item->total_cents];
                $lines[] = match ($item->item_type) {
                    'service' => $item->appointment_id && ! app(BillingService::class)->invoiced($item->appointment_id)
                        ? ['item_type' => 'appointment', 'item_id' => $item->appointment_id, 'description' => $item->description.' · '.BookingDocuments::reference($item->appointment_id)] + $line
                        : $line + ['item_type' => 'service', 'item_id' => $item->item_id],
                    'package' => $line + ['item_type' => 'package', 'item_id' => $item->item_id, 'client_package_id' => $item->client_package_id],
                    'gift_card' => $line + ['item_type' => 'gift_card', 'item_id' => $item->gift_card_id],
                    default => $line + ['item_type' => 'product', 'item_id' => $item->item_id],
                };
            }
            $invoiceId = app(BillingService::class)->invoice([
                'client_id' => $order->client_id, 'due_on' => today()->toDateString(), 'discount' => $this->discountFor($order, $lines) / 100, 'notes' => 'Order '.$order->number,
                'request_id' => (string) Str::uuid(), 'prepared_lines' => $lines,
            ], $user);
            DB::table('orders')->where('id', $orderId)->update(['invoice_id' => $invoiceId, 'status' => 'invoiced', 'updated_at' => now()]);
            DB::table('order_items')->where('order_id', $orderId)->where('item_type', 'product')->where('status', 'to_collect')->update(['status' => 'collected', 'updated_at' => now()]);
            $this->payWithGiftCard($order, $invoiceId, $user);

            return $invoiceId;
        }, 3);
    }

    /**
     * The order's discount on the lines being invoiced, in cents: its percent of them, or its amount as far as
     * they go. It is the money already on the order, unless something in the order was cancelled since.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function discountFor(object $order, array $lines): int
    {
        $subtotal = (int) array_sum(array_column($lines, 'total_cents'));

        return $order->discount_percent !== null
            ? (int) round($subtotal * (float) $order->discount_percent / 100)
            : min((int) $order->discount_cents, $subtotal);
    }

    /**
     * A sale made at the clinic: the invoice staff issue becomes an order too, so every sale shows in Orders.
     * Visits, packages, products and gift cards on the invoice become the order's items. Running it again for
     * the same invoice changes nothing.
     */
    public function fromInvoice(int $invoiceId): int
    {
        return DB::transaction(function () use ($invoiceId): int {
            $invoice = DB::table('invoices')->lockForUpdate()->find($invoiceId);
            abort_unless($invoice, 404);
            if ($existing = DB::table('orders')->where('invoice_id', $invoiceId)->value('id')) {
                return (int) $existing;
            }
            $paid = (int) DB::table('payments')->where('invoice_id', $invoiceId)->sum('amount_cents');
            $orderId = DB::table('orders')->insertGetId([
                'number' => 'new-'.Str::random(12), 'client_id' => $invoice->client_id, 'customer_account_id' => DB::table('clients')->where('id', $invoice->client_id)->value('customer_account_id'),
                'source' => 'clinic', 'status' => $paid >= $invoice->total_cents ? 'paid' : 'invoiced',
                'subtotal_cents' => $invoice->subtotal_cents, 'discount_cents' => $invoice->discount_cents, 'tax_cents' => $invoice->tax_cents, 'total_cents' => $invoice->total_cents,
                'invoice_id' => $invoiceId, 'notes' => $invoice->notes, 'created_at' => $invoice->created_at, 'updated_at' => now(),
            ]);
            DB::table('orders')->where('id', $orderId)->update(['number' => self::number($orderId)]);
            $packages = DB::table('client_packages')->where('invoice_id', $invoiceId)->orderBy('id')->pluck('id', 'package_id');
            foreach (DB::table('invoice_lines')->where('invoice_id', $invoiceId)->orderBy('id')->get() as $line) {
                $item = ['order_id' => $orderId, 'description' => $line->description, 'quantity' => $line->quantity, 'unit_price_cents' => $line->unit_price_cents, 'total_cents' => $line->total_cents, 'created_at' => now(), 'updated_at' => now()];
                $visit = $line->item_type === 'appointment' ? DB::table('appointments')->find($line->item_id) : null;
                $card = $line->item_type === 'gift_card' ? DB::table('gift_cards')->find($line->item_id) : null;
                DB::table('order_items')->insert($item + match ($line->item_type) {
                    'appointment' => ['item_type' => 'service', 'item_id' => $visit?->service_id ?? 0, 'appointment_id' => $visit?->id, 'status' => $visit && $visit->status === 'completed' ? 'done' : 'scheduled', 'details' => json_encode(['client_id' => $visit?->client_id])],
                    'package' => ['item_type' => 'package', 'item_id' => $line->item_id, 'client_package_id' => $packages[$line->item_id] ?? null, 'status' => 'active'],
                    'gift_card' => ['item_type' => 'gift_card', 'item_id' => $line->item_id, 'gift_card_id' => $card?->id, 'status' => $card && $card->status === 'pending' ? 'pending' : 'active'],
                    'product' => ['item_type' => 'product', 'item_id' => $line->item_id, 'status' => 'collected'],
                    default => ['item_type' => $line->item_type, 'item_id' => $line->item_id, 'status' => 'done'],
                });
            }

            return $orderId;
        }, 3);
    }

    /** Uses the gift card the client gave at checkout as a payment on the order's invoice, as far as its balance goes. */
    private function payWithGiftCard(object $order, int $invoiceId, User $user): void
    {
        $card = $order->gift_card_id ? DB::table('gift_cards')->find($order->gift_card_id) : null;
        $method = DB::table('payment_methods')->where('name', 'Gift card')->where('active', true)->value('id');
        if (! $card || ! $method || $card->status !== 'active' || $card->kind !== 'amount' || $card->balance_cents <= 0 || ($card->expires_on && $card->expires_on < today()->toDateString())) {
            return;
        }
        $total = (int) DB::table('invoices')->where('id', $invoiceId)->value('total_cents');
        $amount = min($total, (int) $card->balance_cents);
        if ($amount > 0) {
            app(BillingService::class)->payment($invoiceId, ['payment_method_id' => $method, 'amount' => $amount / 100, 'gift_card_code' => $card->code, 'request_id' => 'order-gift-'.$order->id], $user);
        }
    }

    /** Cancels an order that has no invoice yet: its visits are freed and its packages and gift cards removed. */
    public function cancel(int $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $order = DB::table('orders')->lockForUpdate()->find($orderId);
            abort_unless($order, 404);
            if ($order->invoice_id) {
                throw ValidationException::withMessages(['order' => 'This order is already invoiced. Refund the invoice instead.']);
            }
            $items = DB::table('order_items')->where('order_id', $orderId)->get();
            $visits = $items->pluck('appointment_id')->filter();
            DB::table('appointments')->whereIn('id', $visits)->whereIn('status', ['confirmed', 'checked_in'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            $packages = $items->pluck('client_package_id')->filter();
            if (DB::table('appointments')->whereIn('client_package_id', $packages)->whereIn('status', ['checked_in', 'completed'])->exists()) {
                throw ValidationException::withMessages(['order' => 'A package from this order is already used. It cannot be cancelled now.']);
            }
            DB::table('appointments')->whereIn('client_package_id', $packages)->where('status', 'confirmed')->update(['status' => 'cancelled', 'client_package_id' => null, 'updated_at' => now()]);
            DB::table('order_items')->where('order_id', $orderId)->update(['client_package_id' => null, 'gift_card_id' => null, 'status' => 'cancelled', 'updated_at' => now()]);
            DB::table('client_packages')->whereIn('id', $packages)->delete();
            DB::table('gift_cards')->whereIn('id', $items->pluck('gift_card_id')->filter())->update(['status' => 'void', 'updated_at' => now()]);
            DB::table('orders')->where('id', $orderId)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    private function checkNotice(string $startsAt): void
    {
        $notice = (int) DB::table('settings')->where('key', 'booking_notice_hours')->value('value');
        if (CarbonImmutable::parse($startsAt)->lt(now()->addHours($notice))) {
            throw ValidationException::withMessages(['starts_at' => "Please allow at least {$notice} hours before your visit."]);
        }
    }
}
