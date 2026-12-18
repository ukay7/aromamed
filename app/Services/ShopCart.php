<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The website cart of one branch, kept in the visitor's session until they check out.
 * Prices are always read again from the catalogue, never trusted from the browser.
 * A treatment goes in only as a booked visit: a practitioner, a time and the person it is for.
 */
class ShopCart
{
    public const TYPES = ['service', 'package', 'product', 'gift_card'];

    private const MAX_LINES = 30;

    public function __construct(private BranchContext $context) {}

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return session($this->key(), []);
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
            throw ValidationException::withMessages(['cart' => 'Sorry, that is not available online right now.']);
        }
        if (! in_array($type, ['gift_card', 'service'], true)) {
            foreach ($items as &$item) {
                if ($item['type'] === $type && $item['id'] === $id) {
                    $item['quantity'] = min(20, $item['quantity'] + $quantity);
                    session([$this->key() => $items]);

                    return;
                }
            }
            unset($item);
        }
        if (count($items) >= self::MAX_LINES) {
            throw ValidationException::withMessages(['cart' => 'Your cart is full. Check out first, then start a new order.']);
        }
        $items[] = $new;
        session([$this->key() => $items]);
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
            throw ValidationException::withMessages(['cart' => 'Sorry, that is not available online right now.']);
        }
        $items[$index] = $changed;
        session([$this->key() => $items]);
    }

    /**
     * A booked visit must be a free time with a practitioner who does the treatment, and must not clash
     * with another visit already in the cart for the same practitioner or the same person.
     *
     * @param  array<string, mixed>  $new
     * @param  list<array<string, mixed>>  $items
     */
    private function checkVisit(array $new, array $items): void
    {
        $visit = $new['visit'];
        $service = DB::table('services')->where('status', 'active')->where('online_booking', true)->find($new['id']);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose a treatment available for online booking.']);
        }
        $start = CarbonImmutable::parse($visit['starts_at']);
        $days = app(BookingAvailability::class)->week((int) $service->id, (int) $visit['staff_id'], $start->startOfDay());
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
            if ((int) $item['visit']['staff_id'] === (int) $visit['staff_id']) {
                throw ValidationException::withMessages(['starts_at' => 'You already have this practitioner at that time in your cart. Please choose another time.']);
            }
            if (self::samePerson($item['visit']['person'], $visit['person'])) {
                throw ValidationException::withMessages(['starts_at' => self::personLabel($visit['person'], true).' already '.($visit['person']['for'] === 'me' ? 'have' : 'has').' a visit at that time in your cart.']);
            }
        }
    }

    /**
     * Takes out of a week of free times the ones that clash with visits already in the cart for this practitioner.
     *
     * @param  list<array{date: string, slots: list<string>, reason: string|null, notice: bool}>  $days
     * @return list<array{date: string, slots: list<string>, reason: string|null, notice: bool}>
     */
    public function withoutHeld(array $days, int $serviceId, int $staffId): array
    {
        $held = collect($this->items())->filter(fn (array $item): bool => $item['type'] === 'service' && (int) ($item['visit']['staff_id'] ?? 0) === $staffId)
            ->map(function (array $item): array {
                $service = DB::table('services')->find($item['id']);
                $start = CarbonImmutable::parse($item['visit']['starts_at']);

                return [$start, $start->addMinutes((int) ($service->duration ?? 0) + (int) ($service->buffer ?? 0))];
            });
        $service = DB::table('services')->find($serviceId);
        if ($held->isEmpty() || ! $service) {
            return $days;
        }
        $minutes = (int) $service->duration + (int) $service->buffer;

        return array_map(function (array $day) use ($held, $minutes): array {
            $day['slots'] = array_values(array_filter($day['slots'], function (string $time) use ($day, $held, $minutes): bool {
                $start = CarbonImmutable::parse($day['date'].' '.$time);
                $end = $start->addMinutes($minutes);

                return $held->every(fn (array $hold): bool => $start >= $hold[1] || $end <= $hold[0]);
            }));
            if ($day['slots'] === [] && $day['reason'] === null) {
                $day['reason'] = 'full';
            }

            return $day;
        }, $days);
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
        session([$this->key() => $items->values()->all()]);
    }

    public function remove(string $key): void
    {
        session([$this->key() => collect($this->items())->reject(fn (array $item): bool => $item['key'] === $key)->values()->all()]);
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
     * Lines with today's names and prices, and the order total. Lines that can no longer be bought are left out.
     *
     * @param  list<array<string, mixed>>|null  $items
     * @return array{lines: list<array<string, mixed>>, subtotal_cents: int, tax_cents: int, total_cents: int, tax_percent: float, removed: int}
     */
    public function priced(?array $items = null): array
    {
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
        $rate = (float) (DB::table('settings')->where('key', 'tax_percent')->value('value') ?? 0);
        $tax = (int) round($taxable * $rate / 100);

        return ['lines' => $lines, 'subtotal_cents' => $subtotal, 'tax_cents' => $tax, 'total_cents' => $subtotal + $tax, 'tax_percent' => $rate, 'removed' => count($items) - count($lines)];
    }

    /** @param array<string, mixed> $item */
    private function line(array $item): ?array
    {
        $base = ['key' => $item['key'], 'type' => $item['type'], 'id' => $item['id'], 'quantity' => (int) $item['quantity'], 'gift' => $item['gift'] ?? [], 'visit' => $item['visit'] ?? []];
        if ($item['type'] === 'service') {
            $service = DB::table('services')->where('status', 'active')->where('online_booking', true)->find($item['id']);
            $visit = $base['visit'];
            if (! $service || empty($visit['starts_at']) || empty($visit['staff_id'])) {
                return null;
            }
            $category = DB::table('service_categories')->find($service->category_id);
            $staff = DB::table('staff')->find($visit['staff_id']);
            $package = ! empty($visit['package_id']) ? DB::table('packages')->where('status', 'active')->where('online_sale', true)->where('service_id', $service->id)->find($visit['package_id']) : null;
            if (! empty($visit['package_id']) && ! $package) {
                return null;
            }
            $when = CarbonImmutable::parse($visit['starts_at'])->format('D, M j · g:i A').' · '.($staff ? PractitionerName::display($staff) : 'Practitioner');
            $unit = (int) ($package?->price_cents ?? $service->price_cents);

            return ['quantity' => 1] + $base + [
                'name' => $package ? $package->name : $service->name,
                'detail' => ($package ? 'First of '.$package->sessions.' sessions: ' : '').$when,
                'for' => 'For '.self::personLabel($visit['person']),
                'unit_cents' => $unit, 'total_cents' => $unit,
                'image' => BookingImagery::url(BookingImagery::forService($service->name, $category?->name, $service->image_path, $category?->image_path)),
            ];
        }
        if ($item['type'] === 'package') {
            $package = DB::table('packages')->where('status', 'active')->where('online_sale', true)->find($item['id']);
            $service = $package ? DB::table('services')->where('status', 'active')->find($package->service_id) : null;
            if (! $service) {
                return null;
            }

            return $base + ['name' => $package->name, 'detail' => $package->sessions.' sessions of '.$service->name.', valid '.$package->valid_days.' days', 'unit_cents' => (int) $package->price_cents, 'total_cents' => $package->price_cents * $base['quantity'],
                'image' => BookingImagery::url(BookingImagery::forService($service->name, null, $service->image_path))];
        }
        if ($item['type'] === 'product') {
            $product = DB::table('products')->where('status', 'active')->where('online_sale', true)->find($item['id']);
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
            $package = DB::table('packages')->where('status', 'active')->where('online_sale', true)->find($gift['package_id'] ?? 0);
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
