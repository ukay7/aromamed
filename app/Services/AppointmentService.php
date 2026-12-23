<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use App\Services\BranchDB as DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    /**
     * Books or changes a visit. The practitioner may be left out: the client is booked for the treatment,
     * and the practitioner is chosen at check-in. A treatment takes as many clients at once as its places.
     */
    public function save(array $data, ?int $id = null): int
    {
        return DB::transaction(function () use ($data, $id): int {
            $existing = $id ? DB::table('appointments')->lockForUpdate()->find($id) : null;
            if ($id && ! $existing) { abort(404); }
            if ($existing && in_array($existing->status, ['completed', 'cancelled', 'no_show'], true)) {
                throw ValidationException::withMessages(['status' => 'Closed appointments are preserved. Create a new booking to reschedule.']);
            }
            $data['staff_id'] = ! empty($data['staff_id']) ? (int) $data['staff_id'] : null;
            $service = DB::table('services')->lockForUpdate()->find($data['service_id']);
            $staff = $data['staff_id'] ? DB::table('staff')->lockForUpdate()->find($data['staff_id']) : null;
            $client = DB::table('clients')->lockForUpdate()->find($data['client_id']);
            if ($existing && ($existing->client_id !== (int) $data['client_id'] || $existing->service_id !== (int) $data['service_id']) && (DB::table('invoices')->where('appointment_id', $id)->exists() || DB::table('treatment_records')->where('appointment_id', $id)->exists() || DB::table('consents')->where('appointment_id', $id)->exists())) {
                throw ValidationException::withMessages(['client_id' => 'This visit already has linked clinical or financial records. Its client and service cannot be changed.']);
            }
            if ($service->required_room_id) {
                if (! empty($data['room_id']) && (int) $data['room_id'] !== $service->required_room_id) { throw ValidationException::withMessages(['room_id' => 'This service requires its configured room or chair.']); }
                $data['room_id'] = $service->required_room_id;
            }
            if ($service->required_device_id) {
                if (! empty($data['device_id']) && (int) $data['device_id'] !== $service->required_device_id) { throw ValidationException::withMessages(['device_id' => 'This service requires its configured device.']); }
                $data['device_id'] = $service->required_device_id;
            }
            if (! empty($data['waitlist_id'])) {
                $waitlist = DB::table('waitlist')->lockForUpdate()->find($data['waitlist_id']);
                if ($waitlist->client_id !== (int) $data['client_id'] || $waitlist->service_id !== (int) $data['service_id'] || (! $id && ! in_array($waitlist->status, ['waiting', 'contacted'], true))) {
                    throw ValidationException::withMessages(['waitlist_id' => 'Choose a waiting entry matching this client and service.']);
                }
            }
            $sameSlot = $existing && $existing->service_id === $service->id && (int) $existing->duration === (int) $data['duration'] && (int) $existing->buffer === (int) $data['buffer'] && CarbonImmutable::parse($existing->starts_at)->equalTo(CarbonImmutable::parse($data['starts_at']));
            $unchanged = $sameSlot && $existing->staff_id === $data['staff_id'];
            if (($staff && $staff->status !== 'active' && ! $unchanged) || $client->status !== 'active' || $service->status !== 'active') {
                throw ValidationException::withMessages(['service_id' => 'Choose an active client, practitioner and service.']);
            }
            if (in_array($data['status'], ['checked_in', 'completed'], true) && ! $staff) {
                throw ValidationException::withMessages(['staff_id' => 'Choose who does this treatment before checking the client in.']);
            }
            if ($staff && ! $unchanged && ! DB::table('service_staff')->where('staff_id', $staff->id)->where('service_id', $service->id)->exists()) {
                throw ValidationException::withMessages(['staff_id' => 'This practitioner is not assigned to the selected service.']);
            }
            $start = CarbonImmutable::parse($data['starts_at']);
            $end = $start->addMinutes((int) $data['duration']);
            $occupied = $end->addMinutes((int) $data['buffer']);
            $activeBooking = ! in_array($data['status'], ['cancelled', 'no_show'], true);
            if ($staff && $activeBooking && ! $unchanged) {
                $closing = $start->setTimeFromTimeString($staff->ends_at);
                $opening = $start->setTimeFromTimeString($staff->starts_at);
                if (! in_array((string) $start->dayOfWeek, array_map('strval', json_decode($staff->working_days, true)), true) || $start < $opening || $occupied > $closing) {
                    throw ValidationException::withMessages(['staff_id' => PractitionerName::display($staff).' does not work at this time. Choose someone else, or leave it for check-in.']);
                }
                if ($staff->break_start && $staff->break_end && $start < $start->setTimeFromTimeString($staff->break_end) && $occupied > $start->setTimeFromTimeString($staff->break_start)) {
                    throw ValidationException::withMessages(['staff_id' => 'This visit overlaps '.PractitionerName::display($staff).'’s break. Choose someone else, or leave it for check-in.']);
                }
            }
            if ($activeBooking && ! $sameSlot) {
                $sameTreatment = DB::table('appointments')->where('service_id', $service->id)->whereNotIn('status', ['cancelled', 'no_show'])->when($id, fn ($q) => $q->where('id', '!=', $id))
                    ->where('starts_at', '<', $occupied)->where('occupied_until', '>', $start)->lockForUpdate()->get(['starts_at', 'occupied_until'])
                    ->map(fn (object $visit): array => [(string) $visit->starts_at, (string) $visit->occupied_until])->all();
                $places = max(1, (int) $service->capacity);
                if (BookingAvailability::peak($sameTreatment, $start, $occupied) >= $places) {
                    throw ValidationException::withMessages(['starts_at' => $service->name.' is full at this time ('.$places.' '.($places === 1 ? 'client' : 'clients').' at once). Choose another time.']);
                }
            }
            $resourceIds = array_filter([$data['room_id'] ?? null, $data['device_id'] ?? null]);
            foreach (DB::table('resources')->whereIn('id', $resourceIds)->orderBy('id')->lockForUpdate()->get() as $resource) {
                $expected = (int) ($data['device_id'] ?? 0) === $resource->id ? ['device'] : ['room', 'chair'];
                if ($resource->status !== 'active' || ! in_array($resource->type, $expected, true)) {
                    throw ValidationException::withMessages(['room_id' => 'Choose active resources of the correct type.']);
                }
            }
            if ($activeBooking) {
                $conflict = DB::table('appointments')->whereNotIn('status', ['cancelled', 'no_show'])->when($id, fn ($q) => $q->where('id', '!=', $id))->where('starts_at', '<', $occupied)->where('occupied_until', '>', $start)->where(function ($q) use ($data, $resourceIds): void {
                    $q->where('client_id', $data['client_id']);
                    if ($data['staff_id']) { $q->orWhere('staff_id', $data['staff_id']); }
                    if ($resourceIds) { $q->orWhereIn('room_id', $resourceIds)->orWhereIn('device_id', $resourceIds); }
                })->lockForUpdate()->first(['staff_id', 'client_id']);
                $blocked = $staff ? DB::table('blocked_times')->where('staff_id', $staff->id)->where('starts_at', '<', $occupied)->where('ends_at', '>', $start)->lockForUpdate()->value('id') : null;
                if ($conflict && $staff && (int) $conflict->staff_id === $staff->id && (int) $conflict->client_id !== (int) $data['client_id']) {
                    throw ValidationException::withMessages(['staff_id' => PractitionerName::display($staff).' is with another client at this time. Choose someone else, or leave it for check-in.']);
                }
                if ($conflict || $blocked) {
                    throw ValidationException::withMessages(['starts_at' => 'This slot conflicts with a client, practitioner, room, device or blocked time. Choose another time.']);
                }
            }
            $package = null;
            if (! empty($data['client_package_id'])) {
                $package = DB::table('client_packages')->lockForUpdate()->find($data['client_package_id']);
                $plan = DB::table('packages')->find($package->package_id);
                if ($package->client_id !== (int) $data['client_id'] || $plan->service_id !== (int) $data['service_id'] || $start->toDateString() < $package->starts_on || $start->toDateString() > $package->expires_on || $package->sessions_used >= $package->sessions_total) {
                    throw ValidationException::withMessages(['client_package_id' => 'This package does not cover this client, service, date, or has no sessions remaining.']);
                }
                $booked = DB::table('appointments')->where('client_package_id', $package->id)->whereIn('status', ['confirmed', 'checked_in'])->when($id, fn ($query) => $query->where('id', '!=', $id))->count();
                if (in_array($data['status'], ['confirmed', 'checked_in'], true) && $package->sessions_used + $booked >= $package->sessions_total) {
                    throw ValidationException::withMessages(['client_package_id' => 'Every session of this package is already used or booked.']);
                }
            }
            if ($data['status'] === 'completed' && $service->requires_consent && (! $id || ! DB::table('consents')->where('appointment_id', $id)->where('client_id', $data['client_id'])->exists())) {
                throw ValidationException::withMessages(['status' => 'Record client consent for this appointment before completing it.']);
            }
            if ($data['status'] === 'completed' && (! $id || ! DB::table('treatment_records')->where('appointment_id', $id)->where('status', 'finalized')->exists())) {
                throw ValidationException::withMessages(['status' => 'Finalize the treatment record before completing the appointment.']);
            }
            if ($existing) { unset($data['follow_up_id']); }
            $data['starts_at'] = $start; $data['ends_at'] = $end; $data['occupied_until'] = $occupied;
            $data['price_cents'] = $package ? 0 : ($existing && ! $existing->client_package_id && $existing->service_id === (int) $data['service_id'] ? $existing->price_cents : $service->price_cents);
            $data['updated_at'] = now();
            if ($id) { DB::table('appointments')->where('id', $id)->update($data); }
            else { $id = DB::table('appointments')->insertGetId($data + ['created_at' => now()]); }
            if (! empty($data['waitlist_id'])) { DB::table('waitlist')->where('id', $data['waitlist_id'])->update(['status' => 'booked', 'updated_at' => now()]); }
            if (! empty($data['follow_up_id']) && ! $existing) { app(FollowUps::class)->booked((int) $data['follow_up_id'], $id, (int) $data['client_id']); }
            DB::table('order_items')->where('appointment_id', $id)->whereIn('status', ['scheduled', 'done', 'cancelled'])
                ->update(['status' => match ($data['status']) { 'completed' => 'done', 'cancelled', 'no_show' => 'cancelled', default => 'scheduled' }, 'updated_at' => now()]);
            if ($package && $data['status'] === 'completed') {
                DB::table('package_redemptions')->insert(['appointment_id' => $id, 'client_package_id' => $package->id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('client_packages')->where('id', $package->id)->increment('sessions_used');
            }
            return $id;
        }, 3);
    }
}
