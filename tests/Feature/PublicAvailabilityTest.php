<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AppointmentService;
use App\Services\BranchContext;
use App\Services\BranchProvisioner;
use Carbon\CarbonImmutable;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PublicAvailabilityTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-08 22:00', 'America/Toronto'));
        $this->seed(ClinicSeeder::class);
    }

    public function test_week_follows_the_team_hours_and_leaves_out_notice_full_places_and_shared_resources(): void
    {
        DB::table('appointments')->update(['status' => 'cancelled']);
        DB::table('services')->where('id', 2)->update(['required_room_id' => 1, 'required_device_id' => 4]);
        foreach ([
            [2, 2, 1, null, '10:00', 'confirmed'],
            [2, 1, null, null, '11:30', 'confirmed'],
            [4, 1, null, null, '12:15', 'confirmed'],
            [4, 2, 1, null, '15:00', 'confirmed'],
            [2, 2, null, 4, '16:30', 'checked_in'],
            [2, 1, 1, 4, '18:00', 'cancelled'],
        ] as [$serviceId, $staffId, $roomId, $deviceId, $time, $status]) {
            $service = DB::table('services')->find($serviceId);
            $start = CarbonImmutable::parse('2026-11-09 '.$time);
            DB::table('appointments')->insert([
                'branch_id' => 1, 'client_id' => 1, 'service_id' => $serviceId, 'staff_id' => $staffId, 'room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status,
                'starts_at' => $start, 'ends_at' => $start->addMinutes($service->duration), 'occupied_until' => $start->addMinutes($service->duration + 10),
                'duration' => $service->duration, 'buffer' => 10, 'price_cents' => $service->price_cents,
            ]);
        }
        DB::table('blocked_times')->insert([
            'branch_id' => 1, 'staff_id' => 1, 'starts_at' => '2026-11-09 17:30', 'ends_at' => '2026-11-09 18:00', 'reason' => 'Unavailable',
        ]);

        $result = $this->getJson('/book/aroma-north-york/slots?service_id=2&date=2026-11-09')
            ->assertOk()->assertJsonCount(7, 'days')->assertJsonPath('days.0.date', '2026-11-09')
            ->assertJsonPath('days.6.date', '2026-11-15')->assertJsonPath('days.6.slots', [])->assertJsonPath('days.6.reason', 'closed');
        $slots = $result->json('days.0.slots');
        $this->assertSame(['10:45', '12:15', '14:00', '14:15', '17:15', '17:30', '17:45', '18:00', '18:15'], $slots,
            'Left out: times inside the 12 hours notice, the team break and the end of the day, times when the treatment’s one place is taken, '
            .'and times its room or device is used by another treatment. A practitioner busy with another treatment or blocked does not close it online.');
        $this->assertSame(['date', 'slots', 'reason', 'notice'], array_keys($result->json('days.0')));
        $this->assertSame($slots, $this->getJson('/book/aroma-north-york/slots?service_id=2&staff_id=2&date=2026-11-09')->assertOk()->json('days.0.slots'), 'Clients do not choose a practitioner, so one sent along changes nothing.');
    }

    public function test_an_empty_day_says_why_and_notice_marks_hidden_times(): void
    {
        $path = '/book/aroma-north-york/slots?service_id=2&date=2026-11-09';
        DB::table('appointments')->update(['status' => 'cancelled']);
        DB::table('appointments')->insert([
            'branch_id' => 1, 'client_id' => 2, 'service_id' => 2, 'staff_id' => null, 'status' => 'confirmed', 'duration' => 660, 'buffer' => 0, 'price_cents' => 7500,
            'starts_at' => '2026-11-10 08:00', 'ends_at' => '2026-11-10 19:00', 'occupied_until' => '2026-11-10 19:00',
        ]);
        $days = $this->getJson($path)->assertOk()->json('days');
        $this->assertSame([null, true], [$days[0]['reason'], $days[0]['notice']], 'Monday is open, but 12 hours notice hides its first times.');
        $this->assertSame([[], 'full', false], [$days[1]['slots'], $days[1]['reason'], $days[1]['notice']], 'Its one place is taken all Tuesday.');
        $this->assertSame([null, false], [$days[2]['reason'], $days[2]['notice']]);
        $this->assertSame([[], 'closed'], [$days[6]['slots'], $days[6]['reason']]);

        DB::table('settings')->where('key', 'booking_notice_hours')->update(['value' => '40']);
        $days = $this->getJson($path)->assertOk()->json('days');
        $this->assertSame([[], 'soon', true], [$days[0]['slots'], $days[0]['reason'], $days[0]['notice']]);
        $this->assertSame(['full', false], [$days[1]['reason'], $days[1]['notice']], 'Times the notice hides on a full day were never open, so they are not mentioned.');
        $this->assertSame([null, false], [$days[2]['reason'], $days[2]['notice']]);
    }

    public function test_only_bookable_treatments_someone_does_with_active_resources_return_times(): void
    {
        $path = '/book/aroma-north-york/slots?date=2026-11-09&service_id=';
        $this->getJson($path.'5')->assertOk();
        DB::table('staff')->where('id', 3)->update(['status' => 'inactive']);
        $this->getJson($path.'5')->assertUnprocessable()->assertJsonValidationErrors(['service_id' => 'No one does this treatment yet']);

        app(BranchProvisioner::class)->create(1, [
            'name' => 'Other', 'slug' => 'other', 'location' => 'Other', 'timezone' => 'America/Toronto', 'currency' => 'CAD',
        ]);
        $this->getJson('/book/other/slots?date=2026-11-09&service_id=2')->assertUnprocessable()->assertJsonValidationErrors('service_id');

        DB::table('services')->where('id', 2)->update(['required_room_id' => 1]);
        DB::table('resources')->where('id', 1)->update(['status' => 'inactive']);
        $days = $this->getJson($path.'2')->assertOk()->assertJsonCount(7, 'days')->json('days');
        $this->assertSame([], array_merge(...array_column($days, 'slots')));

        DB::table('services')->where('id', 2)->update(['online_booking' => false]);
        $this->getJson($path.'2')->assertUnprocessable()->assertJsonValidationErrors('service_id');
    }

    public function test_the_branch_and_each_treatment_can_space_start_times_for_clients_and_staff(): void
    {
        DB::table('appointments')->update(['status' => 'cancelled']);
        $this->actingAs(User::where('is_org_owner', true)->firstOrFail());
        $settings = $this->getJson('/api/settings')->assertOk()->assertJsonPath('booking_slot_minutes', '15')->json();
        $this->putJson('/api/settings', ['booking_slot_minutes' => '50'] + $settings)->assertUnprocessable()->assertJsonValidationErrors('booking_slot_minutes');
        $this->putJson('/api/settings', ['booking_slot_minutes' => '120'] + $settings)->assertOk();
        $this->getJson('/api/settings')->assertJsonPath('booking_slot_minutes', '120');

        $online = $this->getJson('/book/aroma-north-york/slots?service_id=2&date=2026-11-10')->assertOk()->json('days.0.slots');
        $this->assertSame(['09:00', '11:00', '14:00', '16:00', '18:00'], $online, 'Every 2 hours from 9:00, starting again when the 1:00 to 2:00 break ends.');
        $staff = $this->getJson('/api/appointments/slots?service_id=2&from=2026-11-10')->assertOk()->json('days.0');
        $this->assertSame($online, $staff['slots'], 'Staff book the same start times.');
        $this->assertSame([1, 2], $staff['team']['09:00'], 'Each time lists who is free to do it.');

        DB::table('services')->where('id', 2)->update(['slot_minutes' => 60]);
        $this->assertSame(['09:00', '10:00', '11:00', '12:00', '14:00', '15:00', '16:00', '17:00', '18:00'], $this->getJson('/book/aroma-north-york/slots?service_id=2&date=2026-11-10')->json('days.0.slots'), 'A treatment can set its own gap.');
    }

    public function test_a_treatment_can_have_its_own_days_times_and_places(): void
    {
        DB::table('appointments')->update(['status' => 'cancelled']);
        $this->actingAs(User::where('is_org_owner', true)->firstOrFail());
        $treatment = ['name' => 'Skin consultation', 'category_id' => 1, 'duration' => 30, 'buffer' => 10, 'price_cents' => 75, 'online_booking' => true, 'status' => 'active', 'slot_minutes' => '120', 'capacity' => 2];
        $save = fn (array $hours): mixed => $this->putJson('/api/modules/services/2', $treatment + ['hours' => json_encode($hours)]);
        $save([['day' => 1, 'from' => '10:00', 'to' => '12:00'], ['day' => 1, 'from' => '11:30', 'to' => '14:00']])->assertUnprocessable()->assertJsonValidationErrors(['hours' => 'overlap']);
        $save([['day' => 3, 'from' => '19:00', 'to' => '15:00']])->assertUnprocessable()->assertJsonValidationErrors(['hours' => 'end time must be after']);
        $save([['day' => 3, 'from' => '15:00', 'to' => '19:00'], ['day' => 1, 'from' => '10:00', 'to' => '14:00']])->assertOk();
        $row = collect($this->getJson('/api/modules/services?per_page=500')->assertOk()->json('rows'))->firstWhere('id', 2);
        $this->assertSame([['day' => 1, 'from' => '10:00', 'to' => '14:00'], ['day' => 3, 'from' => '15:00', 'to' => '19:00']], json_decode($row['hours'], true));
        $this->assertSame([120, 2], [(int) $row['slot_minutes'], (int) $row['capacity']]);

        $week = fn (): array => $this->getJson('/book/aroma-north-york/slots?service_id=2&date=2026-11-09')->assertOk()->json('days');
        $days = $week();
        $this->assertSame(['10:00', '12:00'], $days[0]['slots'], 'Monday 10 to 2, every 2 hours. The team’s break does not close the treatment’s own hours.');
        $this->assertSame([[], 'closed'], [$days[1]['slots'], $days[1]['reason']], 'Not offered on Tuesdays.');
        $this->assertSame(['15:00', '17:00'], $days[2]['slots']);

        $visit = ['branch_id' => 1, 'service_id' => 2, 'staff_id' => null, 'starts_at' => '2026-11-09 10:00', 'ends_at' => '2026-11-09 10:30', 'occupied_until' => '2026-11-09 10:40', 'duration' => 30, 'buffer' => 10, 'price_cents' => 7500, 'status' => 'confirmed'];
        DB::table('appointments')->insert($visit + ['client_id' => 1]);
        $this->assertSame(['10:00', '12:00'], $week()[0]['slots'], 'Two clients can have it at once.');
        DB::table('appointments')->insert($visit + ['client_id' => 2]);
        $this->assertSame(['12:00'], $week()[0]['slots']);

        $this->putJson('/api/modules/services/2', $treatment + ['hours' => ''])->assertOk();
        $this->assertSame(0, DB::table('service_hours')->where('service_id', 2)->count());
        $days = $week();
        $this->assertNotSame([], $days[1]['slots'], 'Without its own hours it follows the team again, who work Tuesdays.');
        $this->assertSame('closed', $days[6]['reason']);
    }

    public function test_staff_can_leave_the_practitioner_for_check_in_where_only_a_free_one_can_be_chosen(): void
    {
        DB::table('appointments')->update(['status' => 'cancelled']);
        $this->actingAs(User::where('is_org_owner', true)->firstOrFail());
        $visit = ['client_id' => 3, 'service_id' => 2, 'staff_id' => null, 'starts_at' => '2026-11-10T10:00', 'duration' => 30, 'buffer' => 10, 'status' => 'confirmed'];
        $id = $this->postJson('/api/modules/appointments', $visit)->assertOk()->json('id');
        $row = collect($this->getJson('/api/modules/appointments?from=2026-11-10&to=2026-11-11&staff_id=none')->assertOk()->json('rows'))->firstWhere('id', $id);
        $this->assertSame([null, 'At check-in'], [$row['staff_id'], $row['staff_id_label']]);
        $this->postJson('/api/modules/appointments', ['client_id' => 4] + $visit)->assertUnprocessable()->assertJsonValidationErrors(['starts_at' => 'is full at this time']);

        DB::table('appointments')->insert([
            'branch_id' => 1, 'client_id' => 5, 'service_id' => 4, 'staff_id' => 1, 'status' => 'confirmed', 'duration' => 45, 'buffer' => 10, 'price_cents' => 14500,
            'starts_at' => '2026-11-10 09:45', 'ends_at' => '2026-11-10 10:30', 'occupied_until' => '2026-11-10 10:40',
        ]);
        $people = collect($this->getJson("/api/appointments/{$id}/practitioners")->assertOk()->json('practitioners'));
        $this->assertSame([[2, true], [1, false]], $people->map(fn (array $person): array => [$person['id'], $person['free']])->all());

        $this->putJson("/api/modules/appointments/{$id}", ['status' => 'checked_in'] + $visit)->assertUnprocessable()->assertJsonValidationErrors(['staff_id' => 'Choose who does this treatment']);
        $this->putJson("/api/modules/appointments/{$id}", ['status' => 'checked_in', 'staff_id' => 1] + $visit)->assertUnprocessable()->assertJsonValidationErrors(['staff_id' => 'is with another client at this time']);
        $this->putJson("/api/modules/appointments/{$id}", ['status' => 'checked_in', 'staff_id' => 2] + $visit)->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'staff_id' => 2, 'status' => 'checked_in']);

        $this->postJson('/api/modules/appointments', ['client_id' => 6, 'staff_id' => 1, 'starts_at' => '2026-11-15T10:00'] + $visit)->assertUnprocessable()->assertJsonValidationErrors(['staff_id' => 'does not work at this time']);
        $this->postJson('/api/modules/appointments', ['client_id' => 6, 'staff_id' => 1, 'starts_at' => '2026-11-10T12:45'] + $visit)->assertUnprocessable()->assertJsonValidationErrors(['staff_id' => 'break']);
    }

    public function test_final_booking_sees_a_shared_room_just_reserved_by_another_connection(): void
    {
        app(BranchContext::class)->setBranch(DB::table('branches')->find(1));
        $otherConnection = DB::build(config('database.connections.mysql'));
        DB::beginTransaction();
        try {
            // Establish a REPEATABLE READ snapshot before the competing booking commits.
            DB::table('appointments')->count();
            $otherConnection->table('appointments')->insert([
                'branch_id' => 1, 'client_id' => 2, 'service_id' => 2, 'staff_id' => 2, 'room_id' => 1,
                'starts_at' => '2026-11-10 10:00', 'ends_at' => '2026-11-10 10:30',
                'occupied_until' => '2026-11-10 10:40', 'duration' => 30, 'buffer' => 10,
                'price_cents' => 7500, 'status' => 'confirmed',
            ]);
            try {
                app(AppointmentService::class)->save([
                    'client_id' => 1, 'service_id' => 2, 'staff_id' => 1, 'room_id' => 1,
                    'starts_at' => '2026-11-10T10:30', 'duration' => 30, 'buffer' => 10, 'status' => 'confirmed',
                ]);
                $this->fail('The second booking should see the first booking’s buffer on the shared room.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('starts_at', $error->errors());
            }
        } finally {
            DB::rollBack();
            DB::purge($otherConnection->getName());
        }
    }
}
