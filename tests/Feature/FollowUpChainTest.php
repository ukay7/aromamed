<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FollowUpChainTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail());
    }

    /** @param array<string, mixed> $extra */
    private function booking(array $extra = []): array
    {
        return array_replace(['client_id' => 1, 'service_id' => 1, 'staff_id' => 1, 'room_id' => null, 'device_id' => null, 'client_package_id' => null, 'starts_at' => '2026-10-31T15:00', 'duration' => 60, 'buffer' => 10, 'status' => 'confirmed', 'notes' => null], $extra);
    }

    public function test_a_record_follow_up_date_becomes_a_call_that_links_to_the_next_visit(): void
    {
        $first = $this->postJson('/api/modules/appointments', $this->booking(['client_package_id' => 1]))->assertOk()->json('id');
        $this->postJson('/api/modules/treatment_records', ['appointment_id' => $first, 'assessment' => 'Calm skin', 'treatment' => 'Facial', 'follow_up_on' => '2026-11-02', 'status' => 'draft'])->assertOk();

        $followUp = DB::table('follow_ups')->where('appointment_id', $first)->first();
        $this->assertSame(['2026-11-02', 'open', 1], [substr((string) $followUp->due_on, 0, 10), $followUp->status, (int) $followUp->client_id]);
        $this->assertStringContainsString('Book session 2 of', $followUp->reason);
        $this->assertFalse(DB::table('tasks')->where('title', 'like', 'Follow-up for treatment%')->where('created_at', '>=', now()->subMinute())->exists());

        $this->getJson('/api/follow-ups/calendar?from=2026-11-01&to=2026-11-07')->assertOk()->assertJsonPath('0.id', $followUp->id);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('follow_ups.0.id', $followUp->id);

        $record = DB::table('treatment_records')->where('appointment_id', $first)->first();
        $this->putJson('/api/modules/treatment_records/'.$record->id, ['appointment_id' => $first, 'assessment' => 'Calm skin', 'treatment' => 'Facial', 'follow_up_on' => '2026-11-05', 'status' => 'draft'])->assertOk();
        $this->assertSame(1, DB::table('follow_ups')->where('appointment_id', $first)->count(), 'Changing the date moves the same follow-up.');
        $this->assertSame('2026-11-05', substr((string) DB::table('follow_ups')->where('id', $followUp->id)->value('due_on'), 0, 10));

        $this->putJson('/api/follow-ups/'.$followUp->id, ['status' => 'contacted', 'note' => 'Left a message'])->assertOk();
        $caller = (string) DB::table('users')->where('id', auth()->id())->value('name');
        $this->assertStringContainsString($caller.' · Called: Left a message', (string) DB::table('follow_ups')->where('id', $followUp->id)->value('notes'), 'The call log says who called.');

        $next = $this->postJson('/api/modules/appointments', $this->booking(['starts_at' => '2026-11-06T15:00', 'client_package_id' => 1, 'follow_up_id' => $followUp->id]))->assertOk()->json('id');
        $this->assertSame(['booked', $next], array_values((array) DB::table('follow_ups')->where('id', $followUp->id)->first(['status', 'booked_appointment_id'])));
        $this->assertSame($followUp->id, (int) DB::table('appointments')->where('id', $next)->value('follow_up_id'));
        $chain = $this->getJson('/api/follow-ups/'.$followUp->id)->assertOk()->json();
        $this->assertSame([$first], array_column($chain['chain'], 'id'));
        $this->assertSame($next, $chain['next']['id']);
        $this->assertSame(2, $chain['next']['session']['number'] ?? null);
    }

    public function test_a_package_cannot_be_booked_past_its_sessions(): void
    {
        DB::table('client_packages')->where('id', 1)->update(['sessions_total' => 1, 'sessions_used' => 0]);
        $this->postJson('/api/modules/appointments', $this->booking(['client_package_id' => 1]))->assertOk();
        $this->postJson('/api/modules/appointments', $this->booking(['client_package_id' => 1, 'starts_at' => '2026-11-02T11:00']))->assertUnprocessable();
    }
}
