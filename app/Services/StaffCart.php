<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The cart staff fill at the desk for one client. It holds the same lines as the website cart and is priced
 * the same way, but it is kept in the database as that client's draft, so a booking started for one client
 * stays while staff serve the next. Anything active can go in, offered online or not, the booking notice does
 * not apply, and staff may choose the practitioner, use a package the client already has, or give a discount.
 * Nothing in a draft is booked or held: its times are checked again each time it is shown and when it is confirmed.
 */
class StaffCart extends ShopCart
{
    protected const UNAVAILABLE = 'That is no longer available. Choose something else.';

    protected const FULL = 'This booking is full. Confirm it first, then start another.';

    private const NO_DISCOUNT = ['type' => null, 'value' => 0];

    protected bool $onlineOnly = false;

    private int $clientId = 0;

    private ?int $userId = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $loaded = null;

    /** @var array{type: string|null, value: int} the discount as staff typed it: cents, or hundredths of a percent */
    private array $discount = self::NO_DISCOUNT;

    /** The cart of one client. The user is the staff member working on it, kept with the draft. */
    public function of(int $clientId, ?int $userId = null): static
    {
        $cart = clone $this;
        $cart->clientId = $clientId;
        $cart->userId = $userId;
        $cart->loaded = null;
        $cart->discount = self::NO_DISCOUNT;

        return $cart;
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        $this->open();

        return $this->loaded;
    }

    /** Reads the client's draft once: its lines, and the discount kept with them. */
    private function open(): void
    {
        if ($this->loaded !== null) {
            return;
        }
        $draft = DB::table('booking_drafts')->where('client_id', $this->clientId)->first(['items', 'discount_type', 'discount_value']);
        $this->loaded = json_decode((string) $draft?->items, true) ?: [];
        $this->discount = $this->loaded && in_array($draft->discount_type, ['amount', 'percent'], true) && $draft->discount_value > 0
            ? ['type' => $draft->discount_type, 'value' => (int) $draft->discount_value]
            : self::NO_DISCOUNT;
    }

    /**
     * Saves the draft. A draft left with nothing in it is removed, and its discount with it.
     *
     * @param  list<array<string, mixed>>  $items
     */
    protected function put(array $items): void
    {
        $this->open();
        $this->loaded = array_values($items);
        if (! $this->loaded) {
            DB::table('booking_drafts')->where('client_id', $this->clientId)->delete();
            $this->discount = self::NO_DISCOUNT;

            return;
        }
        $values = ['items' => json_encode($this->loaded), 'user_id' => $this->userId, 'updated_at' => now()];
        if (DB::table('booking_drafts')->where('client_id', $this->clientId)->exists()) {
            DB::table('booking_drafts')->where('client_id', $this->clientId)->update($values);
        } else {
            DB::table('booking_drafts')->insert($values + ['client_id' => $this->clientId, 'created_at' => now()]);
        }
    }

    public function clear(): void
    {
        $this->put([]);
    }

    /**
     * The discount staff typed for this booking, as it is kept with the draft.
     *
     * @return array{type: string|null, value: int} an amount in cents, or a percent in hundredths (1250 is 12.5%)
     */
    public function discountGiven(): array
    {
        $this->open();

        return $this->discount;
    }

    /**
     * Staff give a discount on this booking: an amount of money, or a percent of the subtotal. Nothing or zero
     * takes it off. It is kept with the draft, and comes off before tax.
     */
    public function giveDiscount(string $type, float $value): void
    {
        $this->open();
        $typed = (int) round($value * 100);
        if ($typed > 0 && ! $this->loaded) {
            throw ValidationException::withMessages(['discount' => 'Add something to the booking first.']);
        }
        if ($typed > 0 && $type === 'percent' && $typed > 10000) {
            throw ValidationException::withMessages(['discount' => 'A discount cannot be more than 100%.']);
        }
        $subtotal = $typed > 0 && $type === 'amount' ? $this->priced()['subtotal_cents'] : 0;
        if ($typed > $subtotal && $type === 'amount') {
            $currency = (string) (DB::table('settings')->where('key', 'currency')->value('value') ?? 'CAD');
            throw ValidationException::withMessages(['discount' => 'The discount cannot be more than the subtotal of '.BookingDocuments::shortMoney($subtotal, $currency).'.']);
        }
        $this->discount = $typed > 0 ? ['type' => $type, 'value' => $typed] : self::NO_DISCOUNT;
        if ($this->loaded) {
            DB::table('booking_drafts')->where('client_id', $this->clientId)->update([
                'discount_type' => $this->discount['type'], 'discount_value' => $this->discount['value'], 'user_id' => $this->userId, 'updated_at' => now(),
            ]);
        }
    }

    protected function discountOn(int $subtotalCents): int
    {
        $given = $this->discountGiven();

        return match ($given['type']) {
            'percent' => (int) round($subtotalCents * $given['value'] / 10000),
            'amount' => $given['value'],
            default => 0,
        };
    }

    /**
     * Drops lines that can no longer be booked or sold, such as a treatment switched off since the draft was started.
     *
     * @return int how many lines were dropped
     */
    public function prune(): int
    {
        $items = $this->items();
        $kept = array_values(array_filter($items, fn (array $item): bool => $this->line($item) !== null));
        if (count($kept) !== count($items)) {
            $this->put($kept);
        }

        return count($items) - count($kept);
    }

    /**
     * The times this client is busy with the visits already in the draft, treatment and clean-up together.
     *
     * @param  list<array<string, mixed>>|null  $items
     * @return list<array{0: string, 1: string}> start and end as Y-m-d H:i:s
     */
    public function busy(?array $items = null): array
    {
        $busy = [];
        foreach ($items ?? $this->items() as $item) {
            $service = $item['type'] === 'service' && ! empty($item['visit']['starts_at']) ? DB::table('services')->find($item['id']) : null;
            if ($service) {
                $start = CarbonImmutable::parse($item['visit']['starts_at']);
                $busy[] = [$start->toDateTimeString(), $start->addMinutes((int) $service->duration + (int) $service->buffer)->toDateTimeString()];
            }
        }

        return $busy;
    }

    /**
     * Packages the client already has with sessions still to book, counting visits booked but not done yet.
     * For the booking page the sessions already in this draft are taken off as well.
     *
     * @return list<array{id: int, name: string, service_id: int, left: int, starts_on: string, expires_on: string}>
     */
    public function ownedPackages(bool $afterDraft = false): array
    {
        $packages = DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')
            ->where('client_packages.client_id', $this->clientId)->whereColumn('client_packages.sessions_used', '<', 'client_packages.sessions_total')
            ->where('client_packages.expires_on', '>=', today()->toDateString())->orderBy('client_packages.expires_on')
            ->get(['client_packages.id', 'client_packages.sessions_total', 'client_packages.sessions_used', 'client_packages.starts_on', 'client_packages.expires_on', 'packages.name', 'packages.service_id']);
        $booked = DB::table('appointments')->whereIn('client_package_id', $packages->pluck('id'))->whereIn('status', ['confirmed', 'checked_in'])
            ->selectRaw('client_package_id, count(*) as total')->groupBy('client_package_id')->pluck('total', 'client_package_id');
        $drafted = $afterDraft ? collect($this->items())->countBy(fn (array $item): int => (int) ($item['visit']['client_package_id'] ?? 0)) : collect();

        return $packages->map(fn (object $package): array => [
            'id' => (int) $package->id, 'name' => $package->name, 'service_id' => (int) $package->service_id,
            'left' => (int) $package->sessions_total - (int) $package->sessions_used - (int) ($booked[$package->id] ?? 0) - (int) ($drafted[(int) $package->id] ?? 0),
            'starts_on' => substr((string) $package->starts_on, 0, 10), 'expires_on' => substr((string) $package->expires_on, 0, 10),
        ])->filter(fn (array $package): bool => $package['left'] > 0)->values()->all();
    }

    /**
     * The cart as the booking page shows it. A visit whose time is no longer free is marked stale, so staff
     * can choose another time before confirming. The discount comes with its label, with what staff typed for
     * the field, and with a note when it has become more than the subtotal.
     *
     * @return array<string, mixed> the website cart's summary, with stale on each line, the count of stale lines, and discount_label, discount_input and discount_note
     */
    public function summary(): array
    {
        $summary = parent::summary();
        $items = $this->items();
        $stale = 0;
        foreach ($summary['lines'] as $index => $line) {
            $summary['lines'][$index]['stale'] = $line['type'] === 'service' && ! $this->stillFree($line['key'], $items);
            $stale += (int) $summary['lines'][$index]['stale'];
        }

        $given = $this->discountGiven();
        $plain = rtrim(rtrim(number_format($given['value'] / 100, 2, '.', ''), '0'), '.');

        return $summary + [
            'stale' => $stale,
            'discount_label' => OrderService::discountLabel($given['type'] === 'percent' ? $given['value'] / 100 : null),
            'discount_input' => ['type' => $given['type'] ?? 'amount', 'value' => $given['value'] > 0 ? $plain : ''],
            'discount_note' => $given['type'] === 'amount' && $given['value'] > $summary['discount_cents'] ? 'This discount is more than the subtotal now. Lower it before you confirm.' : null,
        ];
    }

    /**
     * A visit must be at a time the treatment is free for this client, with the chosen practitioner free too,
     * and a package used for it must be the client's own, for this treatment, with a session left.
     *
     * @param  array<string, mixed>  $new
     * @param  list<array<string, mixed>>  $items
     */
    protected function checkVisit(array $new, array $items): void
    {
        $visit = $new['visit'];
        $service = DB::table('services')->where('status', 'active')->find($new['id']);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose an active treatment.']);
        }
        $start = CarbonImmutable::parse($visit['starts_at']);
        $time = $start->format('H:i');
        $day = $this->day((int) $service->id, $start, $items);
        if (! in_array($time, $day['slots'], true)) {
            throw ValidationException::withMessages(['starts_at' => 'That time is not free any more. Choose another time.']);
        }
        if (! empty($visit['staff_id']) && ! in_array((int) $visit['staff_id'], $day['team'][$time] ?? [], true)) {
            throw ValidationException::withMessages(['staff_id' => 'That practitioner is not free at this time. Choose someone else, or leave it for check-in.']);
        }
        if (! empty($visit['client_package_id'])) {
            $owned = collect($this->ownedPackages())->firstWhere('id', (int) $visit['client_package_id']);
            $inDraft = collect($items)->filter(fn (array $item): bool => (int) ($item['visit']['client_package_id'] ?? 0) === (int) $visit['client_package_id'])->count();
            if (! $owned || $owned['service_id'] !== (int) $service->id) {
                throw ValidationException::withMessages(['client_package_id' => 'This package is not this client’s, or is for another treatment.']);
            }
            if ($owned['left'] - $inDraft < 1) {
                throw ValidationException::withMessages(['client_package_id' => 'Every session of this package is already used or booked.']);
            }
            if ($start->toDateString() < $owned['starts_on'] || $start->toDateString() > $owned['expires_on']) {
                throw ValidationException::withMessages(['client_package_id' => 'This package is not valid on that day. It ends on '.CarbonImmutable::parse($owned['expires_on'])->format('M j, Y').'.']);
            }
        }
    }

    /** @param array<string, mixed> $visit */
    protected function visitFor(array $visit): ?string
    {
        $practitioner = ! empty($visit['staff_id']) ? PractitionerName::displayById((int) $visit['staff_id']) : null;

        return $practitioner ? 'With '.$practitioner : 'Practitioner at check-in';
    }

    /** @param array<string, mixed> $item */
    protected function line(array $item): ?array
    {
        $line = parent::line($item);
        $owned = $line && $item['type'] === 'service' ? (int) ($line['visit']['client_package_id'] ?? 0) : 0;
        if (! $owned) {
            return $line;
        }
        $package = DB::table('client_packages')->join('packages', 'packages.id', '=', 'client_packages.package_id')
            ->where('client_packages.client_id', $this->clientId)->where('client_packages.id', $owned)->where('packages.service_id', $item['id'])->value('packages.name');
        if (! $package) {
            return null;
        }

        return ['unit_cents' => 0, 'total_cents' => 0, 'detail' => $line['detail'].' · from their '.$package] + $line;
    }

    /**
     * The open times of a treatment on the day of a visit, for this client, leaving the draft's other visits out.
     *
     * @param  list<array<string, mixed>>  $others  the draft without the visit being checked
     * @return array{date: string, slots: list<string>, reason: string|null, notice: bool, team: array<string, list<int>>}
     */
    private function day(int $serviceId, CarbonImmutable $start, array $others): array
    {
        return app(BookingAvailability::class)->week($serviceId, $start->startOfDay(), false, [
            'notice' => false, 'team' => true, 'days' => 1, 'client' => $this->clientId, 'busy' => $this->busy($others),
        ])[0];
    }

    /** @param list<array<string, mixed>> $items */
    private function stillFree(string $key, array $items): bool
    {
        $item = collect($items)->firstWhere('key', $key);
        if (! $item) {
            return false;
        }
        $start = CarbonImmutable::parse($item['visit']['starts_at']);
        try {
            $day = $this->day((int) $item['id'], $start, array_values(array_filter($items, fn (array $other): bool => $other['key'] !== $key)));
        } catch (ValidationException) {
            return false;
        }
        $time = $start->format('H:i');

        return in_array($time, $day['slots'], true) && (empty($item['visit']['staff_id']) || in_array((int) $item['visit']['staff_id'], $day['team'][$time] ?? [], true));
    }
}
