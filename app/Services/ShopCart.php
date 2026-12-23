<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The website cart of one branch, kept in the visitor's session until they check out.
 * Prices are always read again from the catalogue, never trusted from the browser.
 * A treatment goes in only as a booked visit: a time and the person it is for. The practitioner is chosen at check-in.
 */
class ShopCart
{
    public const TYPES = ['service', 'package', 'product', 'gift_card'];

    protected const UNAVAILABLE = 'Sorry, that is not available online right now.';

    protected const FULL = 'Your cart is full. Check out first, then start a new order.';

    private const MAX_LINES = 30;

    /** The website sells only what the clinic offers online. Staff at the desk can add anything active. */
    protected bool $onlineOnly = true;

    public function __construct(private BranchContext $context) {}

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return session($this->key(), []);
    }

    /** @param list<array<string, mixed>> $items */
    protected function put(array $items): void
    {
        session([$this->key() => $items]);
    }

    /**
     * @param  array<string, mixed>  $gift  recipient and amount for a gift card
     */
    public function add(string $type, ?int $id, int $quantity, array $gift = [], array $visit = []): void
    {
        $items = $this->items();
        $quantity = max(1, min(20, $quantity));
        $new = ['key' => Str::lower(Str::random(10)), 'type' => $type, 'id' => $id, 'quantity' => in_array($type, ['gift_card', 'service'], true) ? 1 : $quantity, 'gift' => $gift, 'visit' => $visit];
        if ($type === 'service') {
            $this->checkVisit($new, $items);
        }
        if (! $this->priced([$new])['lines']) {
            throw ValidationException::withMessages(['cart' => static::UNAVAILABLE]);
        }
        if (! in_array($type, ['gift_card', 'service'], true)) {
            foreach ($items as &$item) {
                if ($item['type'] === $type && $item['id'] === $id) {
                    $item['quantity'] = min(20, $item['quantity'] + $quantity);
                    $this->put($items);

                    return;
                }
            }
            unset($item);
        }
        if (count($items) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['cart' => static::FULL]);
        }
        $items[] = $new;
        $this->put($items);
    }

    /**
     * Changes a gift card already in the cart, keeping its place in the list.
     *
     * @param  array<string, mixed>  $gift
     */
    public function replaceGift(string $key, array $gift): void
    {
        $items = $this->items();
        $index = collect($items)->search(fn (array $item): bool => $item['key'] === $key && $item['type'] === 'gift_card');
        if ($index === false) {
            throw ValidationException::withMessages(['cart' => 'That gift card is no longer in your cart.']);
        }
        $changed = ['gift' => $gift] + $items[$index];
        if (! $this->priced([$changed])['lines']) {
            throw ValidationException::withMessages(['cart' => static::UNAVAILABLE]);
        }
        $items[$index] = $changed;
        $this->put($items);
    }

    /**
     * A booked visit must be a free time of the treatment, counting visits of it already in the cart,
     * and must not clash with another visit in the cart for the same person.
     *
     * @param  array<string, mixed>  $new
     * @param  list<array<string, mixed>>  $items
     */
    protected function checkVisit(array $new, array $items): void
    {
        $visit = $new['visit'];
        $service = DB::table('services')->where('status', 'active')->where('online_booking', true)->find($new['id']);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose a treatment available for online booking.']);
        }
        $start = CarbonImmutable::parse($visit['starts_at']);
        $days = app(BookingAvailability::class)->week((int) $service->id, $start->startOfDay(), true, ['held' => $this->held((int) $service->id, $items)]);
        if (! in_array($start->format('H:i'), $days[0]['slots'], true)) {
            throw ValidationException::withMessages(['starts_at' => 'That time was just taken or is too soon. Please choose another time.']);
        }
        $end = $start->addMinutes((int) $service->duration + (int) $service->buffer);
        foreach ($items as $item) {
            if ($item['type'] !== 'service' || empty($item['visit'])) {
                continue;
            }
            $other = DB::table('services')->find($item['id']);
            $otherStart = CarbonImmutable::parse($item['visit']['starts_at']);
            $otherEnd = $otherStart->addMinutes((int) ($other->duration ?? 0) + (int) ($other->buffer ?? 0));
            if ($start >= $otherEnd || $end <= $otherStart) {
                continue;
            }
            if (self::samePerson($item['visit']['person'], $visit['person'])) {
                throw ValidationException::withMessages(['starts_at' => self::personLabel($visit['person'], true).' already '.($visit['person']['for'] === 'me' ? 'have' : 'has').' a visit at that time in your cart.']);
            }
        }
    }

    /**
     * Visits of a treatment already in the cart. They take its places like booked visits, so two people in
     * one cart cannot both take its last place.
     *
     * @param  list<array<string, mixed>>|null  $items
     * @return list<array{0: string, 1: string}> start and end as Y-m-d H:i:s
     */
    public function held(int $serviceId, ?array $items = null): array
    {
        $service = DB::table('services')->find($serviceId);
        if (! $service) {
            return [];
        }
        $minutes = (int) $service->duration + (int) $service->buffer;

        return collect($items ?? $this->items())->filter(fn (array $item): bool => $item['type'] === 'service' && (int) $item['id'] === $serviceId && ! empty($item['visit']['starts_at']))
            ->map(function (array $item) use ($minutes): array {
                $start = CarbonImmutable::parse($item['visit']['starts_at']);

                return [$start->toDateTimeString(), $start->addMinutes($minutes)->toDateTimeString()];
            })->values()->all();
    }

    /** @param array<string, mixed> $left @param array<string, mixed> $right */
    public static function samePerson(array $left, array $right): bool
    {
        if ($left['for'] === 'me' || $right['for'] === 'me') {
            return $left['for'] === $right['for'];
        }

        return Str::lower(trim($left['name'])) === Str::lower(trim($right['name']));
    }

    /** "You" or the person's name, for cart lines and messages. @param array<string, mixed> $person */
    public static function personLabel(array $person, bool $start = false): string
    {
        return $person['for'] === 'me' ? ($start ? 'You' : 'you') : $person['name'];
    }

    /**
     * The details typed on earlier bookings, so the next booking does not ask again: the visitor's own,
     * and the other people they booked for.
     *
     * @return array{me: array<string, string>|null, others: list<array<string, string>>}
     */
    public function people(): array
    {
        return session('shop.people', ['me' => null, 'others' => []]);
    }

    /** @param array<string, mixed> $person */
    public function rememberPerson(array $person): void
    {
        $people = $this->people();
        $details = ['name' => trim($person['name'] ?? ''), 'email' => trim($person['email'] ?? ''), 'phone' => trim($person['phone'] ?? '')];
        if ($person['for'] === 'me') {
            $people['me'] = $details;
        } elseif ($details['name'] !== '') {
            $people['others'] = collect($people['others'])->reject(fn (array $other): bool => Str::lower($other['name']) === Str::lower($details['name']))
                ->prepend($details)->take(6)->values()->all();
        }
        session(['shop.people' => $people]);
    }

    public function update(string $key, int $quantity): void
    {
        $items = collect($this->items())->map(fn (array $item): array => $item['key'] === $key ? ['quantity' => in_array($item['type'], ['gift_card', 'service'], true) ? 1 : max(1, min(20, $quantity))] + $item : $item);
        $this->put($items->values()->all());
    }

    public function remove(string $key): void
    {
        $this->put(collect($this->items())->reject(fn (array $item): bool => $item['key'] === $key)->values()->all());
    }

    public function clear(): void
    {
        session()->forget($this->key());
    }

    public function count(?int $branchId = null): int
    {
        return (int) collect($branchId ? session('shop.cart.'.$branchId, []) : $this->items())->sum('quantity');
    }

    /**
     * The cart as the booking page shows it beside the booking box: each line ready to read, and the totals.
     *
     * @return array{count: int, lines: list<array{key: string, type: string, name: string, detail: string, for: string|null, price: string, quantity: int}>, subtotal: string, discount: string|null, discount_cents: int, tax: string, tax_label: string, total: string}
     */
    public function summary(): array
    {
        $priced = $this->priced();
        $currency = (string) (DB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD');
        $money = fn (int $cents): string => BookingDocuments::shortMoney($cents, $currency);

        return [
            'count' => (int) collect($priced['lines'])->sum('quantity'),
            'lines' => array_map(fn (array $line): array => [
                'key' => $line['key'], 'type' => $line['type'], 'detail' => $line['detail'], 'for' => $line['for'] ?? null,
                'name' => ($line['gift']['kind'] ?? '') === 'amount' ? 'Gift card · '.$money((int) $line['total_cents']) : $line['name'],
                'price' => $money((int) $line['total_cents']), 'quantity' => (int) $line['quantity'],
            ], $priced['lines']),
            'subtotal' => $money($priced['subtotal_cents']),
            'discount' => $priced['discount_cents'] > 0 ? $money($priced['discount_cents']) : null,
            'discount_cents' => $priced['discount_cents'],
            'tax' => $money($priced['tax_cents']),
            'tax_label' => 'Tax ('.rtrim(rtrim(number_format($priced['tax_percent'], 2), '0'), '.').'%)',
            'total' => $money($priced['total_cents']),
        ];
    }

    /**
     * Lines with today's names and prices, and the order total. Lines that can no longer be bought are left out.
     * A discount comes off before tax, as on an invoice: tax is charged on what is left of the taxed lines.
     *
     * @param  list<array<string, mixed>>|null  $items  lines to price on their own, or nothing for the cart itself
     * @return array{lines: list<array<string, mixed>>, subtotal_cents: int, discount_cents: int, tax_cents: int, total_cents: int, tax_percent: float, removed: int}
     */
    public function priced(?array $items = null): array
    {
        $wholeCart = $items === null;
        $items ??= $this->items();
        $lines = [];
        foreach ($items as $item) {
            $line = $this->line($item);
            if ($line) {
                $lines[] = $line;
            }
        }
        $subtotal = (int) collect($lines)->sum('total_cents');
        $taxable = (int) collect($lines)->where('type', '!=', 'gift_card')->sum('total_cents');
        $discount = $wholeCart ? max(0, min($subtotal, $this->discountOn($subtotal))) : 0;
        $rate = (float) (DB::table('settings')->where('key', 'tax_percent')->value('value') ?? 0);
        $tax = (int) round(max(0, $taxable - $discount) * $rate / 100);

        return ['lines' => $lines, 'subtotal_cents' => $subtotal, 'discount_cents' => $discount, 'tax_cents' => $tax, 'total_cents' => $subtotal - $discount + $tax, 'tax_percent' => $rate, 'removed' => count($items) - count($lines)];
    }

    /** Money taken off the cart before tax. The website gives none; staff at the desk may give a discount. */
    protected function discountOn(int $subtotalCents): int
    {
        return 0;
    }

    /**
     * Who a visit line is for, shown under it in the cart.
     *
     * @param  array<string, mixed>  $visit
     */
    protected function visitFor(array $visit): ?string
    {
        return 'For '.self::personLabel($visit['person']);
    }

    /** @param array<string, mixed> $item */
    protected function line(array $item): ?array
    {
        $base = ['key' => $item['key'], 'type' => $item['type'], 'id' => $item['id'], 'quantity' => (int) $item['quantity'], 'gift' => $item['gift'] ?? [], 'visit' => $item['visit'] ?? []];
        $offered = fn (string $table, string $flag) => DB::table($table)->where('status', 'active')->when($this->onlineOnly, fn ($query) => $query->where($flag, true));
        if ($item['type'] === 'service') {
            $service = $offered('services', 'online_booking')->find($item['id']);
            $visit = $base['visit'];
            if (! $service || empty($visit['starts_at'])) {
                return null;
            }
            $category = DB::table('service_categories')->find($service->category_id);
            $package = ! empty($visit['package_id']) ? $offered('packages', 'online_sale')->where('service_id', $service->id)->find($visit['package_id']) : null;
            if (! empty($visit['package_id']) && ! $package) {
                return null;
            }
            $when = CarbonImmutable::parse($visit['starts_at'])->format('D, M j · g:i A');
            $unit = (int) ($package?->price_cents ?? $service->price_cents);

            return ['quantity' => 1] + $base + [
                'name' => $package ? $package->name : $service->name,
                'detail' => ($package ? 'First of '.$package->sessions.' sessions: ' : '').$when,
                'for' => $this->visitFor($visit),
                'unit_cents' => $unit, 'total_cents' => $unit,
                'image' => BookingImagery::url(BookingImagery::forService($service->name, $category?->name, $service->image_path, $category?->image_path)),
            ];
        }
        if ($item['type'] === 'package') {
            $package = $offered('packages', 'online_sale')->find($item['id']);
            $service = $package ? DB::table('services')->where('status', 'active')->find($package->service_id) : null;
            if (! $service) {
                return null;
            }

            return $base + ['name' => $package->name, 'detail' => $package->sessions.' sessions of '.$service->name.', valid '.$package->valid_days.' days', 'unit_cents' => (int) $package->price_cents, 'total_cents' => $package->price_cents * $base['quantity'],
                'image' => BookingImagery::url(BookingImagery::forService($service->name, null, $service->image_path))];
        }
        if ($item['type'] === 'product') {
            $product = $offered('products', 'online_sale')->find($item['id']);
            if (! $product) {
                return null;
            }
            $quantity = min($base['quantity'], max(0, (int) $product->stock));
            if ($quantity < 1) {
                return null;
            }

            return ['quantity' => $quantity] + $base + ['name' => $product->name, 'detail' => 'Pick up at the clinic', 'unit_cents' => (int) $product->price_cents, 'total_cents' => $product->price_cents * $quantity,
                'image' => BookingImagery::url($product->image_path ?: BookingImagery::PRODUCTS), 'stock' => (int) $product->stock];
        }
        $gift = $base['gift'];
        if (($gift['kind'] ?? '') === 'package') {
            $package = $offered('packages', 'online_sale')->find($gift['package_id'] ?? 0);
            if (! $package) {
                return null;
            }
            $value = (int) $package->price_cents;
            $label = $package->name;
        } else {
            $value = (int) ($gift['amount_cents'] ?? 0);
            $label = BookingDocuments::money($value, (string) (DB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD'));
        }

        return $base + ['name' => 'Gift card · '.$label, 'detail' => 'For '.($gift['recipient_name'] ?? 'someone special').(! empty($gift['recipient_email']) ? ' · sent to '.$gift['recipient_email'] : ''), 'unit_cents' => $value, 'total_cents' => $value,
            'image' => asset('images/aroma/glow.webp')];
    }

    private function key(): string
    {
        return 'shop.cart.'.$this->context->requireBranch();
    }
}
