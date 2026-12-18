<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;
use stdClass;

class BookingAvailability
{
    private const SLOT_INTERVAL_MINUTES = 15;

    /**
     * Open start times for each of seven days. A day without times says why: the practitioner does not
     * work that day (closed), every fitting time is taken (full), or it is inside the booking notice (soon).
     * Notice is true when the booking notice hid times that would otherwise be open.
     *
     * Staff booking at the clinic passes options: their own length (minutes of treatment plus clean-up), a visit
     * to leave out while it is being moved, the client whose other visits are busy too, rooms or devices chosen
     * on the form, and no online booking notice, so only times already past are hidden.
     *
     * @param  array{minutes?: int, ignore?: int, client?: int, resources?: list<int>, notice?: bool}  $options
     * @return list<array{date: string, slots: list<string>, reason: 'closed'|'full'|'soon'|null, notice: bool}>
     */
    public function week(int $serviceId, int $staffId, CarbonImmutable $firstDay, bool $onlineOnly = true, array $options = []): array
    {
        $service = BranchDB::table('services')->when($onlineOnly, fn ($query) => $query->where('online_booking', true))->where('status', 'active')->find($serviceId);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose a treatment offered online at this branch.']);
        }

        $staff = BranchDB::table('staff')->where('status', 'active')->find($staffId);
        if (! $staff || ! BranchDB::table('service_staff')->where('service_id', $serviceId)->where('staff_id', $staffId)->exists()) {
            throw ValidationException::withMessages(['staff_id' => 'Choose a practitioner offering this treatment at this branch.']);
        }

        $minutes = $options['minutes'] ?? (int) $service->duration + (int) $service->buffer;
        $workingDays = array_map('intval', json_decode($staff->working_days, true));
        $earliest = ($options['notice'] ?? true) ? now()->toImmutable()->addHours((int) BranchDB::table('settings')->where('key', 'booking_notice_hours')->value('value')) : now()->toImmutable();
        $resourcesReady = $this->availableResources($service);
        $busy = $this->busyIntervals($staffId, $service, $firstDay, $options);
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $firstDay->addDays($offset);
            $slots = [];
            $working = $resourcesReady && in_array($day->dayOfWeek, $workingDays, true);
            $notice = false;
            $fits = false;
            if ($working) {
                $opening = $day->setTimeFromTimeString($staff->starts_at);
                $closing = $day->setTimeFromTimeString($staff->ends_at);
                $breakStart = $staff->break_start ? $day->setTimeFromTimeString($staff->break_start) : null;
                $breakEnd = $staff->break_end ? $day->setTimeFromTimeString($staff->break_end) : null;

                for ($start = $opening; $start < $closing; $start = $start->addMinutes(self::SLOT_INTERVAL_MINUTES)) {
                    $end = $start->addMinutes($minutes);
                    if ($end > $closing || ($breakStart && $breakEnd && $start < $breakEnd && $end > $breakStart)) {
                        continue;
                    }
                    if ($start < $earliest) {
                        $notice = $notice || ! $this->overlaps($busy, $start, $end);
                        continue;
                    }
                    $fits = true;
                    if (! $this->overlaps($busy, $start, $end)) {
                        $slots[] = $start->format('H:i');
                    }
                }
            }
            $reason = match (true) {
                $slots !== [] => null,
                ! $working => 'closed',
                $fits => 'full',
                $notice => 'soon',
                default => null,
            };
            $days[] = ['date' => $day->toDateString(), 'slots' => array_values(array_unique($slots)), 'reason' => $reason, 'notice' => $notice];
        }

        return $days;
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

    /**
     * @param  array{ignore?: int, client?: int, resources?: list<int>}  $options
     * @return list<stdClass>
     */
    private function busyIntervals(int $staffId, stdClass $service, CarbonImmutable $firstDay, array $options = []): array
    {
        $until = $firstDay->addDays(7);
        $resourceIds = array_values(array_unique(array_filter([$service->required_room_id, $service->required_device_id, ...($options['resources'] ?? [])])));
        $appointments = BranchDB::table('appointments')
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($options['ignore'] ?? null, fn (Builder $query, int $id) => $query->where('id', '!=', $id))
            ->where('starts_at', '<', $until)->where('occupied_until', '>', $firstDay)
            ->where(function (Builder $query) use ($staffId, $resourceIds, $options): void {
                $query->where('staff_id', $staffId);
                if ($options['client'] ?? null) {
                    $query->orWhere('client_id', $options['client']);
                }
                if ($resourceIds) {
                    $query->orWhereIn('room_id', $resourceIds)->orWhereIn('device_id', $resourceIds);
                }
            })->get(['starts_at', 'occupied_until as ends_at']);
        $blocked = BranchDB::table('blocked_times')->where('staff_id', $staffId)
            ->where('starts_at', '<', $until)->where('ends_at', '>', $firstDay)->get(['starts_at', 'ends_at']);

        return $appointments->concat($blocked)->sortBy('starts_at')->values()->all();
    }

    /** @param list<stdClass> $intervals */
    private function overlaps(array $intervals, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $startTime = $start->toDateTimeString();
        $endTime = $end->toDateTimeString();
        foreach ($intervals as $interval) {
            if ($interval->starts_at >= $endTime) {
                break;
            }
            if ($interval->ends_at > $startTime) {
                return true;
            }
        }

        return false;
    }
}
