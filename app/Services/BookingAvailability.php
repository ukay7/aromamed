<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Free start times for a treatment. The clinic sets when each treatment runs: its days and hours, the gap
 * between start times, and how many clients can have it at the same time. A treatment without its own hours
 * follows the working hours of the team who do it. Clients do not choose a practitioner: staff choose one
 * when they book, or at check-in, from the people who do the treatment and are free for the whole visit.
 */
class BookingAvailability
{
    /** Minutes between start times a branch or a treatment can choose. */
    public const STEP_CHOICES = [15, 30, 45, 60, 90, 120];

    /**
     * Open start times for each of seven days. A day without times says why: the treatment is not offered
     * that day (closed), every fitting time is taken (full), or the times left are inside the booking notice (soon).
     * Notice is true when the booking notice hid times that would otherwise be open.
     *
     * Staff booking at the clinic pass options: their own length (minutes of treatment plus clean-up), a visit
     * to leave out while it is being moved, the client whose other visits are busy too, rooms or devices chosen
     * on the form, and no booking notice, so only times already past are hidden. With team, each open time also
     * lists the practitioners free for all of it. Held visits, such as ones already in a website cart, count as booked.
     * Busy times rule a time out whatever the treatment, such as the client's other visits in the same cart.
     * Days is how many days to work out, seven unless one day is enough.
     *
     * @param  array{minutes?: int, ignore?: int, client?: int, resources?: list<int>, notice?: bool, team?: bool, held?: list<array{0: string, 1: string}>, busy?: list<array{0: string, 1: string}>, days?: int}  $options
     * @return list<array{date: string, slots: list<string>, reason: 'closed'|'full'|'soon'|null, notice: bool, team?: array<string, list<int>>}>
     */
    public function week(int $serviceId, CarbonImmutable $firstDay, bool $onlineOnly = true, array $options = []): array
    {
        $service = BranchDB::table('services')->when($onlineOnly, fn ($query) => $query->where('online_booking', true))->where('status', 'active')->find($serviceId);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose a treatment offered online at this branch.']);
        }
        $team = $this->team($serviceId);
        if ($team->isEmpty()) {
            throw ValidationException::withMessages(['service_id' => 'No one does this treatment yet. Tick it for someone under Users → Services & hours.']);
        }

        $minutes = $options['minutes'] ?? (int) $service->duration + (int) $service->buffer;
        $step = in_array((int) $service->slot_minutes, self::STEP_CHOICES, true) ? (int) $service->slot_minutes : self::branchStep();
        $capacity = max(1, (int) $service->capacity);
        $earliest = ($options['notice'] ?? true) ? now()->toImmutable()->addHours((int) BranchDB::table('settings')->where('key', 'booking_notice_hours')->value('value')) : now()->toImmutable();
        $count = max(1, min(7, (int) ($options['days'] ?? 7)));
        $until = $firstDay->addDays($count);
        $ignore = $options['ignore'] ?? null;
        $booked = [...$this->visitsOf($serviceId, $firstDay, $until, $ignore), ...($options['held'] ?? [])];
        $blocking = [...$this->blockingVisits($service, $firstDay, $until, $options), ...($options['busy'] ?? [])];
        $hours = $this->availableResources($service) ? $this->hours($service, $team) : [];
        $teamBusy = ($options['team'] ?? false) ? $this->teamBusy($team, $firstDay, $until, $ignore) : null;

        $days = [];
        for ($offset = 0; $offset < $count; $offset++) {
            $day = $firstDay->addDays($offset);
            $windows = $hours[$day->dayOfWeek] ?? [];
            $slots = [];
            $free = [];
            $notice = false;
            $fits = false;
            foreach ($windows as [$from, $to]) {
                $closing = $day->setTimeFromTimeString($to);
                for ($start = $day->setTimeFromTimeString($from); $start->addMinutes($minutes) <= $closing; $start = $start->addMinutes($step)) {
                    $end = $start->addMinutes($minutes);
                    $open = ! $this->overlaps($blocking, $start, $end) && self::peak($booked, $start, $end) < $capacity;
                    if ($start < $earliest) {
                        $notice = $notice || $open;

                        continue;
                    }
                    $fits = true;
                    if ($open) {
                        $slots[] = $start->format('H:i');
                        if ($teamBusy !== null) {
                            $free[$start->format('H:i')] = $this->freeAt($team, $teamBusy, $start, $end);
                        }
                    }
                }
            }
            $slots = array_values(array_unique($slots));
            sort($slots);
            $reason = match (true) {
                $slots !== [] => null,
                $windows === [] => 'closed',
                $fits => 'full',
                $notice => 'soon',
                default => null,
            };
            $days[] = ['date' => $day->toDateString(), 'slots' => $slots, 'reason' => $reason, 'notice' => $notice] + ($teamBusy !== null ? ['team' => $free] : []);
        }

        return $days;
    }

    /**
     * Everyone who does the treatment, and whether they are free for the whole visit: working, not on a break,
     * not blocked and not with another client. For staff choosing a practitioner at check-in or on an existing visit.
     *
     * @return list<array{id: int, name: string, free: bool}>
     */
    public function practitionersFor(int $serviceId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignore = null): array
    {
        $team = $this->team($serviceId);
        $busy = $this->teamBusy($team, $start->startOfDay(), $end->addDay()->startOfDay(), $ignore);
        $free = $this->freeAt($team, $busy, $start, $end);

        return $team->map(fn (stdClass $member): array => ['id' => (int) $member->id, 'name' => PractitionerName::display($member), 'free' => in_array((int) $member->id, $free, true)])
            ->sortByDesc('free')->values()->all();
    }

    /** The branch's minutes between start times, 15 when it has not chosen. A treatment can set its own. */
    public static function branchStep(): int
    {
        $step = (int) BranchDB::table('settings')->where('key', 'booking_slot_minutes')->value('value');

        return in_array($step, self::STEP_CHOICES, true) ? $step : 15;
    }

    /**
     * The most visits running at once at any moment between start and end.
     *
     * @param  list<array{0: string, 1: string}>  $intervals  start and end as Y-m-d H:i:s
     */
    public static function peak(array $intervals, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $from = $start->toDateTimeString();
        $to = $end->toDateTimeString();
        $changes = [];
        foreach ($intervals as [$begins, $ends]) {
            if ($begins < $to && $ends > $from) {
                $changes[] = [max($begins, $from), 1];
                $changes[] = [min($ends, $to), -1];
            }
        }
        usort($changes, fn (array $left, array $right): int => [$left[0], $left[1]] <=> [$right[0], $right[1]]);
        $running = 0;
        $peak = 0;
        foreach ($changes as [, $change]) {
            $running += $change;
            $peak = max($peak, $running);
        }

        return $peak;
    }

    /**
     * The treatment's own days and hours, or the working hours of the team who do it when it has none.
     * Each day is a list of [from, to] times; a break splits a practitioner's day in two.
     *
     * @param  Collection<int, stdClass>  $team
     * @return array<int, list<array{0: string, 1: string}>>
     */
    public function hours(stdClass $service, Collection $team): array
    {
        $own = BranchDB::table('service_hours')->where('service_id', $service->id)->orderBy('weekday')->orderBy('starts_at')->get(['weekday', 'starts_at', 'ends_at']);
        if ($own->isNotEmpty()) {
            $days = [];
            foreach ($own as $row) {
                $days[(int) $row->weekday][] = [substr($row->starts_at, 0, 5), substr($row->ends_at, 0, 5)];
            }

            return $days;
        }
        $days = [];
        foreach ($team as $member) {
            foreach (array_map('intval', json_decode($member->working_days, true) ?: []) as $weekday) {
                $days[$weekday] = [...($days[$weekday] ?? []), ...self::workingWindows($member)];
            }
        }

        return array_map(fn (array $windows): array => self::merge($windows), $days);
    }

    /** @return Collection<int, stdClass> active practitioners who do the treatment */
    private function team(int $serviceId): Collection
    {
        return BranchDB::table('staff')->join('service_staff', 'service_staff.staff_id', '=', 'staff.id')
            ->where('service_staff.service_id', $serviceId)->where('staff.status', 'active')->orderBy('staff.name')
            ->get(['staff.id', 'staff.name', 'staff.user_id', 'staff.branch_id', 'staff.starts_at', 'staff.ends_at', 'staff.break_start', 'staff.break_end', 'staff.working_days']);
    }

    /** @return list<array{0: string, 1: string}> a practitioner's working hours, split by their break */
    private static function workingWindows(stdClass $member): array
    {
        $from = substr($member->starts_at, 0, 5);
        $to = substr($member->ends_at, 0, 5);
        $breakFrom = $member->break_start ? substr($member->break_start, 0, 5) : null;
        $breakTo = $member->break_end ? substr($member->break_end, 0, 5) : null;
        if (! $breakFrom || ! $breakTo || $breakFrom >= $to || $breakTo <= $from) {
            return [[$from, $to]];
        }

        return array_values(array_filter([[$from, $breakFrom], [$breakTo, $to]], fn (array $window): bool => $window[0] < $window[1]));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $windows
     * @return list<array{0: string, 1: string}> the same hours with overlapping ones joined
     */
    private static function merge(array $windows): array
    {
        usort($windows, fn (array $left, array $right): int => $left[0] <=> $right[0]);
        $merged = [];
        foreach ($windows as $window) {
            $last = count($merged) - 1;
            if ($last >= 0 && $window[0] <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $window[1]);
            } else {
                $merged[] = $window;
            }
        }

        return $merged;
    }

    /** @return list<array{0: string, 1: string}> booked visits of the treatment that take up its places */
    private function visitsOf(int $serviceId, CarbonImmutable $from, CarbonImmutable $until, ?int $ignore): array
    {
        return BranchDB::table('appointments')->where('service_id', $serviceId)->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($ignore, fn (Builder $query, int $id) => $query->where('id', '!=', $id))
            ->where('starts_at', '<', $until)->where('occupied_until', '>', $from)
            ->get(['starts_at', 'occupied_until'])->map(fn (stdClass $visit): array => [(string) $visit->starts_at, (string) $visit->occupied_until])->all();
    }

    /**
     * Visits that rule a time out whatever the treatment's places: the client's other visits, and visits using
     * the treatment's room or device, or the ones chosen on the staff form.
     *
     * @param  array{ignore?: int, client?: int, resources?: list<int>}  $options
     * @return list<array{0: string, 1: string}>
     */
    private function blockingVisits(stdClass $service, CarbonImmutable $from, CarbonImmutable $until, array $options): array
    {
        $resourceIds = array_values(array_unique(array_filter([$service->required_room_id, $service->required_device_id, ...($options['resources'] ?? [])])));
        $client = $options['client'] ?? null;
        if (! $client && ! $resourceIds) {
            return [];
        }

        return BranchDB::table('appointments')->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($options['ignore'] ?? null, fn (Builder $query, int $id) => $query->where('id', '!=', $id))
            ->where('starts_at', '<', $until)->where('occupied_until', '>', $from)
            ->where(function (Builder $query) use ($client, $resourceIds): void {
                if ($client) {
                    $query->orWhere('client_id', $client);
                }
                if ($resourceIds) {
                    $query->orWhereIn('room_id', $resourceIds)->orWhereIn('device_id', $resourceIds);
                }
            })->orderBy('starts_at')->get(['starts_at', 'occupied_until'])
            ->map(fn (stdClass $visit): array => [(string) $visit->starts_at, (string) $visit->occupied_until])->all();
    }

    /**
     * @param  Collection<int, stdClass>  $team
     * @return array<int, list<array{0: string, 1: string}>> each practitioner's visits and blocked time
     */
    private function teamBusy(Collection $team, CarbonImmutable $from, CarbonImmutable $until, ?int $ignore): array
    {
        $ids = $team->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $busy = array_fill_keys($ids, []);
        $visits = BranchDB::table('appointments')->whereIn('staff_id', $ids)->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($ignore, fn (Builder $query, int $id) => $query->where('id', '!=', $id))
            ->where('starts_at', '<', $until)->where('occupied_until', '>', $from)->get(['staff_id', 'starts_at', 'occupied_until as ends_at']);
        $blocked = BranchDB::table('blocked_times')->whereIn('staff_id', $ids)->where('starts_at', '<', $until)->where('ends_at', '>', $from)->get(['staff_id', 'starts_at', 'ends_at']);
        foreach ($visits->concat($blocked) as $interval) {
            $busy[(int) $interval->staff_id][] = [(string) $interval->starts_at, (string) $interval->ends_at];
        }

        return $busy;
    }

    /**
     * @param  Collection<int, stdClass>  $team
     * @param  array<int, list<array{0: string, 1: string}>>  $busy
     * @return list<int> the practitioners free for the whole visit
     */
    private function freeAt(Collection $team, array $busy, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $free = [];
        foreach ($team as $member) {
            $works = in_array($start->dayOfWeek, array_map('intval', json_decode($member->working_days, true) ?: []), true);
            $inHours = collect(self::workingWindows($member))->contains(fn (array $window): bool => $start >= $start->setTimeFromTimeString($window[0]) && $end <= $start->setTimeFromTimeString($window[1]));
            if ($works && $inHours && ! $this->overlaps($busy[(int) $member->id] ?? [], $start, $end)) {
                $free[] = (int) $member->id;
            }
        }

        return $free;
    }

    private function availableResources(stdClass $service): bool
    {
        foreach (['required_room_id' => ['room', 'chair'], 'required_device_id' => ['device']] as $column => $types) {
            if ($service->$column && ! BranchDB::table('resources')->where('id', $service->$column)->where('status', 'active')->whereIn('type', $types)->exists()) {
                return false;
            }
        }

        return true;
    }

    /** @param list<array{0: string, 1: string}> $intervals */
    private function overlaps(array $intervals, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $startTime = $start->toDateTimeString();
        $endTime = $end->toDateTimeString();
        foreach ($intervals as [$begins, $ends]) {
            if ($begins < $endTime && $ends > $startTime) {
                return true;
            }
        }

        return false;
    }
}
