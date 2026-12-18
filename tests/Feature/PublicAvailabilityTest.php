<?php

namespace Tests\Feature;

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

    public function test_week_excludes_notice_breaks_staff_and_resource_conflicts_including_buffers(): void
    {
        DB::table('services')->where('id', 2)->update(['required_room_id' => 1, 'required_device_id' => 4]);
        $base = ['branch_id' => 1, 'client_id' => 1, 'service_id' => 2, 'duration' => 30, 'buffer' => 10, 'price_cents' => 7500];
        foreach ([
            [2, 1, null, '10:00', '10:30', '10:40', 'confirmed'],
            [1, null, null, '11:00', '11:30', '11:40', 'confirmed'],
            [2, null, 4, '16:00', '16:30', '16:40', 'checked_in'],
            [1, 1, 4, '15:00', '15:30', '15:40', 'cancelled'],
        ] as [$staffId, $roomId, $deviceId, $start, $end, $occupied, $status]) {
            DB::table('appointments')->insert($base + [
                'staff_id' => $staffId, 'room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status,
                'starts_at' => '2026-11-09 '.$start, 'ends_at' => '2026-11-09 '.$end, 'occupied_until' => '2026-11-09 '.$occupied,
            ]);
        }
        DB::table('blocked_times')->insert([
            'branch_id' => 1, 'staff_id' => 1, 'starts_at' => '2026-11-09 14:30', 'ends_at' => '2026-11-09 15:00', 'reason' => 'Unavailable',
        ]);

        $result = $this->getJson('/book/aroma-north-york/slots?service_id=2&staff_id=1&date=2026-11-09')
            ->assertOk()->assertJsonCount(7, 'days')->assertJsonPath('days.0.date', '2026-11-09')
            ->assertJsonPath('days.6.date', '2026-11-15')->assertJsonPath('days.6.slots', []);
        $slots = $result->json('days.0.slots');
        foreach (['09:00', '09:45', '10:30', '10:45', '11:30', '12:30', '13:00', '14:00', '14:45', '16:30', '18:30'] as $reserved) {
            $this->assertNotContains($reserved, $slots);
        }
        foreach (['11:45', '12:15', '15:00', '16:45', '18:15'] as $free) {
            $this->assertContains($free, $slots);
        }
        $this->assertSame(['date', 'slots', 'reason', 'notice'], array_keys($result->json('days.0')));
    }

    public function test_an_empty_day_says_why_and_notice_marks_hidden_times(): void
    {
        $path = '/book/aroma-north-york/slots?service_id=2&staff_id=1&date=2026-11-09';
        DB::table('appointments')->update(['status' => 'cancelled']);
        DB::table('blocked_times')->insert(['branch_id' => 1, 'staff_id' => 1, 'starts_at' => '2026-11-10 00:00', 'ends_at' => '2026-11-11 00:00', 'reason' => 'Course']);
        $days = $this->getJson($path)->assertOk()->json('days');
        $this->assertSame([null, true], [$days[0]['reason'], $days[0]['notice']], 'Monday is open, but 12 hours notice hides its first times.');
        $this->assertSame(['full', false], [$days[1]['reason'], $days[1]['notice']]);
        $this->assertSame([null, false], [$days[2]['reason'], $days[2]['notice']]);
        $this->assertSame([[], 'closed'], [$days[6]['slots'], $days[6]['reason']]);

        DB::table('settings')->where('key', 'booking_notice_hours')->update(['value' => '40']);
        $days = $this->getJson($path)->assertOk()->json('days');
        $this->assertSame([[], 'soon', true], [$days[0]['slots'], $days[0]['reason'], $days[0]['notice']]);
        $this->assertSame(['full', false], [$days[1]['reason'], $days[1]['notice']], 'Times the notice hides on a blocked day were never open, so they are not mentioned.');
        $this->assertSame([null, false], [$days[2]['reason'], $days[2]['notice']]);
    }

    public function test_only_bookable_services_eligible_practitioners_and_active_resources_return_times(): void
    {
        $path = '/book/aroma-north-york/slots?date=2026-11-09&service_id=2&staff_id=';
        $this->getJson($path.'3')->assertUnprocessable()->assertJsonValidationErrors('staff_id');

        app(BranchProvisioner::class)->create(1, [
            'name' => 'Other', 'slug' => 'other', 'location' => 'Other', 'timezone' => 'America/Toronto', 'currency' => 'CAD',
        ]);
        $this->getJson('/book/other/slots?date=2026-11-09&service_id=2&staff_id=1')->assertUnprocessable()->assertJsonValidationErrors('service_id');

        DB::table('services')->where('id', 2)->update(['required_room_id' => 1]);
        DB::table('resources')->where('id', 1)->update(['status' => 'inactive']);
        $days = $this->getJson($path.'1')->assertOk()->assertJsonCount(7, 'days')->json('days');
        $this->assertSame([], array_merge(...array_column($days, 'slots')));

        DB::table('services')->where('id', 2)->update(['online_booking' => false]);
        $this->getJson($path.'1')->assertUnprocessable()->assertJsonValidationErrors('service_id');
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
