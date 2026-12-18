<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BookingProfileService;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogDeletionTest extends TestCase
{
    use DatabaseTruncation;

    protected string $seeder = ClinicSeeder::class;

    private int $category;

    private int $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail());
        $this->category = $this->postJson('/api/modules/service_categories', ['name' => 'Brows', 'color' => '#123456'])->assertOk()->json('id');
        $this->service = $this->postJson('/api/modules/services', ['name' => 'Brow tint', 'category_id' => $this->category, 'duration' => 30, 'buffer' => 10, 'price_cents' => 50, 'online_booking' => true, 'status' => 'active'])->assertOk()->json('id');
        DB::table('service_staff')->insert(['branch_id' => 1, 'service_id' => $this->service, 'staff_id' => 1]);
        app(BookingProfileService::class)->addSpecialty(1, $this->category, [1]);
    }

    public function test_an_unused_treatment_goes_with_its_unsold_packages_and_then_its_category(): void
    {
        $package = $this->postJson('/api/modules/packages', ['name' => 'Brow tint x3', 'service_id' => $this->service, 'sessions' => 3, 'valid_days' => 90, 'price_cents' => 120, 'status' => 'active'])->assertOk()->json('id');
        $this->getJson("/api/modules/service_categories/{$this->category}/deletion")->assertOk()->assertJsonPath('in_use', ['1 treatment']);
        $this->deleteJson("/api/modules/service_categories/{$this->category}")->assertJsonValidationErrors('record');
        $this->assertStringContainsString('Brows', DB::table('staff')->where('id', 1)->value('specialty'));

        $this->getJson("/api/modules/services/{$this->service}/deletion")->assertOk()->assertJsonPath('in_use', [])->assertJsonPath('also_deletes', ['Brow tint x3']);
        $this->deleteJson("/api/modules/services/{$this->service}")->assertOk()->assertJsonPath('message', 'Brow tint deleted.');
        $this->assertDatabaseMissing('services', ['id' => $this->service]);
        $this->assertDatabaseMissing('packages', ['id' => $package]);
        $this->assertDatabaseMissing('service_staff', ['service_id' => $this->service]);

        $this->deleteJson("/api/modules/service_categories/{$this->category}")->assertOk();
        $this->assertDatabaseMissing('service_categories', ['id' => $this->category]);
        $this->assertStringNotContainsString('Brows', DB::table('staff')->where('id', 1)->value('specialty'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'deleted', 'entity' => 'services', 'entity_id' => $this->service]);
    }

    public function test_anything_booked_sold_or_requested_is_kept(): void
    {
        $booked = DB::table('appointments')->value('service_id');
        $this->assertStringContainsString('booking', implode(', ', $this->getJson("/api/modules/services/{$booked}/deletion")->assertOk()->json('in_use')));
        $this->deleteJson("/api/modules/services/{$booked}")->assertJsonValidationErrors('record');
        $this->assertDatabaseHas('services', ['id' => $booked]);

        $sold = $this->postJson('/api/modules/packages', ['name' => 'Brow tint x3', 'service_id' => $this->service, 'sessions' => 3, 'valid_days' => 90, 'price_cents' => 120, 'status' => 'active'])->assertOk()->json('id');
        $this->postJson('/api/modules/client_packages', ['client_id' => 1, 'package_id' => $sold, 'starts_on' => today()->toDateString()])->assertOk();
        $this->postJson('/api/modules/waitlist', ['client_id' => 1, 'service_id' => $this->service, 'preferred_date' => today()->addDay()->toDateString(), 'status' => 'waiting'])->assertOk();
        $this->getJson("/api/modules/services/{$this->service}/deletion")->assertOk()->assertJsonPath('in_use', ['1 sold package', '1 waitlist request'])->assertJsonPath('also_deletes', []);
        $this->deleteJson("/api/modules/services/{$this->service}")->assertJsonValidationErrors('record');
        $this->assertDatabaseHas('packages', ['id' => $sold]);
    }

    public function test_only_people_who_edit_services_can_delete_and_only_from_these_lists(): void
    {
        $this->deleteJson('/api/modules/clients/1')->assertStatus(405);
        $this->assertTrue($this->getJson('/api/bootstrap')->json('modules.services.can_delete'));
        $this->assertFalse($this->getJson('/api/bootstrap')->json('modules.clients.can_delete'));

        $role = DB::table('roles')->where('branch_id', 1)->where('name', 'Accountant')->value('id');
        $user = User::factory()->create(['organization_id' => 1, 'role_id' => $role]);
        DB::table('branch_user')->insert(['branch_id' => 1, 'user_id' => $user->id, 'role_id' => $role, 'active' => true]);
        $this->actingAs($user)->deleteJson("/api/modules/services/{$this->service}")->assertForbidden();
        $this->assertDatabaseHas('services', ['id' => $this->service]);
    }
}
