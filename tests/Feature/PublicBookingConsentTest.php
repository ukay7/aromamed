<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicBookingConsentTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
    }

    private function booking(): array
    {
        return [
            'service_id' => 1, 'staff_id' => 1, 'starts_at' => '2026-10-31T16:00',
            'name' => 'Online Guest', 'email' => 'guest@example.test', 'phone' => '5550123', 'acknowledged' => true,
        ];
    }

    public function test_booking_captures_the_displayed_consent_version_and_package_interest(): void
    {
        $template = DB::table('form_templates')->where('branch_id', 1)->first();
        DB::table('services')->where('id', 1)->update(['booking_consent_template_id' => $template->id]);
        $this->postJson('/book/aroma-north-york', $this->booking())
            ->assertUnprocessable()->assertJsonValidationErrors(['consent_version', 'signed_name', 'signature', 'consent_accepted']);
        $signature = [
            'consent_template_id' => $template->id, 'consent_version' => $template->version,
            'signed_name' => 'Online Guest', 'signature' => self::SIGNATURE, 'consent_accepted' => true, 'consent_responses' => 'Reviewed in full.',
        ];
        $this->postJson('/book/aroma-north-york', ['consent_version' => 0] + $signature + $this->booking())
            ->assertUnprocessable()->assertJsonValidationErrors('consent_version');
        $this->postJson('/book/aroma-north-york', ['package_id' => 2] + $signature + $this->booking())
            ->assertUnprocessable()->assertJsonValidationErrors('package_id');
        $this->assertDatabaseMissing('clients', ['email' => 'guest@example.test']);

        $this->post('/book/aroma-north-york', ['package_id' => 1] + $signature + $this->booking())
            ->assertRedirect('/book/aroma-north-york')->assertSessionHas('booking_confirmation.service', 'HydraFacial');
        $clientId = DB::table('clients')->where('email', 'guest@example.test')->value('id');
        $appointment = DB::table('appointments')->where('client_id', $clientId)->sole();
        $this->assertStringContainsString('The Skin Ritual', $appointment->notes);
        $this->assertDatabaseMissing('client_packages', ['client_id' => $clientId]);
        $this->assertDatabaseHas('consents', [
            'branch_id' => 1, 'appointment_id' => $appointment->id, 'client_id' => $clientId,
            'signed_name' => 'Online Guest', 'signature' => self::SIGNATURE, 'recorded_by' => null, 'responses' => 'Reviewed in full.',
            'version' => $template->version, 'form_template_id' => $template->id, 'template_snapshot' => $template->content,
        ]);
    }

    public function test_a_consent_needs_a_real_drawn_signature_online_and_at_the_clinic(): void
    {
        $template = DB::table('form_templates')->where('branch_id', 1)->first();
        DB::table('services')->where('id', 1)->update(['booking_consent_template_id' => $template->id]);
        $online = ['consent_template_id' => $template->id, 'consent_version' => $template->version, 'signed_name' => 'Online Guest', 'consent_accepted' => true] + $this->booking();
        $clinic = ['client_id' => 1, 'form_template_id' => $template->id, 'responses' => 'None', 'signed_name' => 'Amelia Parker', 'acknowledged' => true];
        $owner = User::where('email', 'owner@aroma.local')->firstOrFail();
        $count = DB::table('consents')->count();

        foreach ([
            'nothing' => '', 'plain text' => 'Online Guest', 'an image' => 'data:image/png;base64,iVBORw0KGgo=', 'no strokes' => '{"w":4800,"h":1900,"strokes":[]}',
            'a dot' => '{"w":4800,"h":1900,"strokes":[[600,600]]}', 'outside the box' => '{"w":4800,"h":1900,"strokes":[[0,0,4800,1901]]}',
            'markup' => '{"w":4800,"h":1900,"strokes":[[0,0,"<b>",900]]}', 'an extra key' => '{"w":4800,"h":1900,"strokes":[[0,0,4800,1900]],"x":1}',
        ] as $case => $signature) {
            $this->postJson('/book/aroma-north-york', ['signature' => $signature] + $online)->assertJsonValidationErrors('signature', 'errors', $case);
            $this->actingAs($owner)->postJson('/api/modules/consents', ['signature' => $signature] + $clinic)->assertJsonValidationErrors('signature', 'errors', $case);
        }
        $this->assertSame($count, DB::table('consents')->count());

        $id = $this->postJson('/api/modules/consents', ['signature' => self::SIGNATURE] + $clinic)->assertOk()->json('id');
        $this->assertSame(self::SIGNATURE, collect($this->getJson('/api/modules/consents')->assertOk()->json('rows'))->firstWhere('id', $id)['signature']);
    }

    public function test_only_active_packages_for_online_services_and_assigned_active_forms_are_public(): void
    {
        DB::table('packages')->where('id', 2)->update(['status' => 'inactive']);
        $template = DB::table('form_templates')->first();
        DB::table('services')->where('id', 1)->update(['booking_consent_template_id' => $template->id]);
        DB::table('form_templates')->where('id', $template->id)->update(['status' => 'inactive']);
        $this->get('/book/aroma-north-york')->assertOk()
            ->assertViewHas('packages', fn ($packages): bool => $packages->pluck('id')->all() === [1])
            ->assertViewHas('services', fn ($services): bool => $services->firstWhere('id', 1)->consent_form === null);
        DB::table('services')->where('id', 1)->update(['online_booking' => false]);
        $this->get('/book/aroma-north-york')->assertOk()
            ->assertViewHas('packages', fn ($packages): bool => $packages->isEmpty());
    }
}
