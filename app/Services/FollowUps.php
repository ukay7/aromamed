<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Follow-ups are reminders to contact a client about their next visit. They are not appointments:
 * when the client agrees, the follow-up is booked and the new appointment points back to it,
 * so every visit links to the one that came before it.
 */
class FollowUps
{
    /** Creates or moves the follow-up a treatment record asks for. */
    public function fromRecord(object $appointment, string $date, ?int $userId): int
    {
        $service = DB::table('services')->find($appointment->service_id);
        $existing = DB::table('follow_ups')->where('appointment_id', $appointment->id)->whereIn('status', ['open', 'contacted'])->first();
        $values = ['due_on' => $date, 'updated_at' => now()];
        if ($existing) {
            DB::table('follow_ups')->where('id', $existing->id)->update($values);

            return $existing->id;
        }
        $session = $this->session($appointment);

        return DB::table('follow_ups')->insertGetId($values + [
            'client_id' => $appointment->client_id, 'appointment_id' => $appointment->id, 'service_id' => $appointment->service_id,
            'client_package_id' => $appointment->client_package_id, 'status' => 'open', 'created_by' => $userId, 'assigned_to' => $userId,
            'reason' => $session ? 'Book session '.($session['number'] + 1).' of '.$session['total'].' · '.$service?->name : 'Follow-up after '.$service?->name,
            'created_at' => now(),
        ]);
    }

    /** Called when an appointment is booked from a follow-up. */
    public function booked(int $followUpId, int $appointmentId, int $clientId): void
    {
        $followUp = DB::table('follow_ups')->lockForUpdate()->find($followUpId);
        if (! $followUp || $followUp->client_id !== $clientId) {
            throw ValidationException::withMessages(['follow_up_id' => 'This follow-up belongs to another client.']);
        }
        DB::table('follow_ups')->where('id', $followUpId)->update(['status' => 'booked', 'booked_appointment_id' => $appointmentId, 'updated_at' => now()]);
    }

    /**
     * Which session of a package an appointment is, counting the package's earlier visits.
     *
     * @return array{number: int, total: int}|null
     */
    public function session(object $appointment): ?array
    {
        if (! $appointment->client_package_id) {
            return null;
        }
        $package = DB::table('client_packages')->find($appointment->client_package_id);
        $number = DB::table('appointments')->where('client_package_id', $package->id)->whereNotIn('status', ['cancelled', 'no_show'])
            ->where(fn ($query) => $query->where('starts_at', '<', $appointment->starts_at)->orWhere(fn ($same) => $same->where('starts_at', $appointment->starts_at)->where('id', '<=', $appointment->id)))
            ->count();

        return ['number' => max(1, $number), 'total' => (int) $package->sessions_total];
    }

    /**
     * Open follow-ups between two dates, for the calendar and the dashboard.
     *
     * @return Collection<int, object>
     */
    public function between(string $from, string $to): Collection
    {
        return DB::table('follow_ups')->join('clients', 'clients.id', '=', 'follow_ups.client_id')
            ->leftJoin('services', 'services.id', '=', 'follow_ups.service_id')
            ->whereIn('follow_ups.status', ['open', 'contacted'])->whereBetween('follow_ups.due_on', [$from, $to])
            ->orderBy('follow_ups.due_on')
            ->get(['follow_ups.*', 'clients.name as client', 'clients.phone', 'services.name as service']);
    }

    /**
     * Follow-ups to act on: overdue ones and those due in the next few days.
     *
     * @return Collection<int, object>
     */
    public function due(int $days = 3): Collection
    {
        return $this->between(CarbonImmutable::today()->subYears(5)->toDateString(), CarbonImmutable::today()->addDays($days)->toDateString());
    }
}
