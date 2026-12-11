<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;
use stdClass;

class BookingAvailability
{
    private const SLOT_INTERVAL_MINUTES = 15;

    /** @return list<array{date: string, slots: list<string>}> */
    public function week(int $serviceId, int $staffId, CarbonImmutable $firstDay): array
    {
        $service = BranchDB::table('services')->where('online_booking', true)->where('status', 'active')->find($serviceId);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Choose a treatment offered online at this branch.']);
        }

        $staff = BranchDB::table('staff')->where('status', 'active')->find($staffId);
        if (! $staff || ! BranchDB::table('service_staff')->where('service_id', $serviceId)->where('staff_id', $staffId)->exists()) {
            throw ValidationException::withMessages(['staff_id' => 'Choose a practitioner offering this treatment at this branch.']);
        }

        $minutes = (int) $service->duration + (int) $service->buffer;
        $workingDays = array_map('intval', json_decode($staff->working_days, true));
        $earliest = now()->toImmutable()->addHours((int) BranchDB::table('settings')->where('key', 'booking_notice_hours')->value('value'));
        $resourcesReady = $this->availableResources($service);
        $busy = $this->busyIntervals($staffId, $service, $firstDay);
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $firstDay->addDays($offset);
            $slots = [];
            if ($resourcesReady && in_array($day->dayOfWeek, $workingDays, true)) {
                $opening = $day->setTimeFromTimeString($staff->starts_at);
                $closing = $day->setTimeFromTimeString($staff->ends_at);
                $breakStart = $staff->break_start ? $day->setTimeFromTimeString($staff->break_start) : null;
                $breakEnd = $staff->break_end ? $day->setTimeFromTimeString($staff->break_end) : null;

                for ($start = $opening; $start < $closing; $start = $start->addMinutes(self::SLOT_INTERVAL_MINUTES)) {
                    $end = $start->addMinutes($minutes);
                    if ($start < $earliest || $end > $closing || ($breakStart && $breakEnd && $start < $breakEnd && $end > $breakStart)) {
                        continue;
                    }
                    if (! $this->overlaps($busy, $start, $end)) {
                        $slots[] = $start->format('H:i');
                    }
                }
            }
            $days[] = ['date' => $day->toDateString(), 'slots' => array_values(array_unique($slots))];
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

    /** @return list<stdClass> */
    private function busyIntervals(int $staffId, stdClass $service, CarbonImmutable $firstDay): array
    {
        $until = $firstDay->addDays(7);
        $resourceIds = array_filter([$service->required_room_id, $service->required_device_id]);
        $appointments = BranchDB::table('appointments')
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->where('starts_at', '<', $until)->where('occupied_until', '>', $firstDay)
            ->where(function (Builder $query) use ($staffId, $resourceIds): void {
                $query->where('staff_id', $staffId);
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
