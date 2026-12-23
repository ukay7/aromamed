<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingProfilesTest extends TestCase
{
    use DatabaseTruncation;

    protected string $seeder = ClinicSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail())->withHeader('X-Clinic-Branch', '1');
    }

    /** @param array<string, mixed> $changes */
    private function saveUser(array $changes = [], ?int $id = null): int
    {
        $data = $changes + ['name' => 'Hira', 'email' => 'hira@example.test', 'phone' => '416-555-0100', 'role_id' => DB::table('roles')->where('branch_id', 1)->where('name', 'Doctor')->value('id'), 'active' => true, 'bookable' => true];
        $response = $id ? $this->putJson("/api/modules/users/{$id}", $data) : $this->postJson('/api/modules/users', $data + ['password' => 'a-long-test-password']);

        return $response->assertOk()->json('id');
    }

    /** @param array<string, mixed> $changes */
    private function profile(array $changes = []): array
    {
        $service = DB::table('services')->orderBy('id')->first();

        return $changes + ['category_ids' => [$service->category_id], 'service_ids' => [$service->id], 'working_days' => [1, 2, 3, 4, 5, 6], 'starts_at' => '10:00', 'ends_at' => '18:00', 'break_start' => '13:00', 'break_end' => '13:30', 'color' => '#6b2f50'];
    }

    /** @return array<string, mixed> */
    private function userRow(int $id): array
    {
        return collect($this->getJson('/api/modules/users?per_page=500')->assertOk()->json('rows'))->firstWhere('id', $id);
    }

    public function test_a_bookable_user_gets_services_and_hours_without_typing_details_twice(): void
    {
        $id = $this->saveUser();
        $this->assertDatabaseMissing('staff', ['user_id' => $id]);
        $this->assertFalse($this->userRow($id)['has_profile']);

        $this->getJson("/api/booking-profiles/{$id}")->assertOk()->assertJsonPath('name', 'Hira');
        $this->putJson("/api/booking-profiles/{$id}", $this->profile())->assertOk()->assertJsonPath('message', 'Hira can now be booked.');

        $category = DB::table('service_categories')->where('id', $this->profile()['category_ids'][0])->value('name');
        $this->assertDatabaseHas('staff', ['user_id' => $id, 'name' => 'Hira', 'email' => 'hira@example.test', 'specialty' => $category, 'status' => 'active', 'starts_at' => '10:00:00']);
        $row = $this->userRow($id);
        $this->assertTrue($row['has_profile']);
        $this->assertTrue($row['takes_bookings']);
        $this->assertContains('Hira', array_column($this->getJson('/api/appointments/options')->assertOk()->json('staff'), 'name'));

        $this->saveUser(['name' => 'Dr. Hira', 'email' => 'dr.hira@example.test'], $id);
        $this->assertDatabaseHas('staff', ['user_id' => $id, 'name' => 'Dr. Hira', 'email' => 'dr.hira@example.test', 'status' => 'active']);
    }

    public function test_unticking_the_choice_or_switching_access_off_stops_new_bookings_only(): void
    {
        $id = $this->saveUser();
        $staff = $this->putJson("/api/booking-profiles/{$id}", $this->profile())->assertOk()->json('id');
        $status = fn (): string => DB::table('staff')->where('id', $staff)->value('status');
        $start = Carbon::now('America/Toronto')->next(Carbon::MONDAY)->setTime(15, 0);
        $booking = ['client_id' => 8, 'service_id' => $this->profile()['service_ids'][0], 'staff_id' => $staff, 'starts_at' => $start->format('Y-m-d\TH:i'), 'duration' => 30, 'buffer' => 10, 'status' => 'confirmed'];
        $appointment = $this->postJson('/api/modules/appointments', $booking)->assertOk()->json('id');

        $this->saveUser(['bookable' => false], $id);
        $this->assertSame('inactive', $status());
        $this->assertSame(1, $this->userRow($id)['upcoming_bookings']);
        $this->assertFalse($this->userRow($id)['takes_bookings']);
        $this->getJson("/api/booking-profiles/{$id}")->assertStatus(422);
        $this->postJson('/api/modules/appointments', ['starts_at' => $start->copy()->addDay()->format('Y-m-d\TH:i')] + $booking)->assertStatus(422);
        $this->putJson("/api/modules/appointments/{$appointment}", ['status' => 'checked_in'] + $booking)->assertOk();

        $this->saveUser([], $id);
        $this->assertSame('active', $status());
        $this->saveUser(['active' => false], $id);
        $this->assertSame('inactive', $status());
        $this->saveUser([], $id);

        $role = DB::table('roles')->where('branch_id', 1)->where('name', 'Doctor')->value('id');
        $this->putJson("/api/roles/{$role}/status", ['active' => false])->assertOk();
        $this->assertSame('inactive', $status());
        $this->putJson("/api/roles/{$role}/status", ['active' => true])->assertOk();
        $this->assertSame('active', $status());
    }

    public function test_profiles_reject_treatments_outside_the_specialty_and_wrong_hours(): void
    {
        $id = $this->saveUser();
        $other = DB::table('services')->where('category_id', '!=', $this->profile()['category_ids'][0])->value('id');
        $this->putJson("/api/booking-profiles/{$id}", $this->profile(['service_ids' => [$other]]))->assertJsonValidationErrors('service_ids');
        $this->putJson("/api/booking-profiles/{$id}", $this->profile(['category_ids' => []]))->assertJsonValidationErrors('category_ids');
        $this->putJson("/api/booking-profiles/{$id}", $this->profile(['break_end' => null]))->assertJsonValidationErrors('break_start');
        $this->putJson("/api/booking-profiles/{$id}", $this->profile(['break_start' => '09:00']))->assertJsonValidationErrors('break_start');
        $this->assertDatabaseMissing('staff', ['user_id' => $id]);
    }

    public function test_a_manager_runs_users_and_hours_but_not_stronger_accounts_or_permissions(): void
    {
        $role = fn (string $name): int => (int) DB::table('roles')->where('branch_id', 1)->where('name', $name)->value('id');
        $owner = User::where('email', 'owner@aroma.local')->firstOrFail();
        $auditor = $this->postJson('/api/roles', ['name' => 'Auditor', 'permissions' => DB::table('permissions')->where('name', 'access.view')->pluck('id')->all()])->assertOk()->json('id');
        $stronger = $this->saveUser(['name' => 'Auditor', 'email' => 'auditor@example.test', 'role_id' => $auditor, 'bookable' => false]);
        $manager = User::findOrFail($this->saveUser(['name' => 'Sana', 'email' => 'sana@example.test', 'role_id' => $role('Manager'), 'bookable' => false]));

        $this->actingAs($manager);
        $modules = $this->getJson('/api/bootstrap')->assertOk()->json('modules');
        $this->assertTrue($modules['users']['can_create']);
        $this->assertArrayNotHasKey('roles', $modules);
        $this->assertArrayNotHasKey('audit_logs', $modules);
        $this->getJson('/api/roles')->assertForbidden();

        $doctor = $this->saveUser();
        $this->putJson("/api/booking-profiles/{$doctor}", $this->profile())->assertOk();
        $this->assertTrue($this->userRow($doctor)['can_change']);
        $this->assertFalse($this->userRow($stronger)['can_change']);
        $this->assertFalse($this->userRow($manager->id)['can_change']);
        $this->assertFalse($this->userRow($owner->id)['can_change']);
        $choices = array_column($this->getJson('/api/modules/users/lookup/role_id')->assertOk()->json(), 'label');
        $this->assertEqualsCanonicalizing(['Manager', 'Doctor', 'Practitioner', 'Receptionist', 'Accountant'], $choices);

        $change = ['name' => 'Auditor', 'email' => 'auditor@example.test', 'role_id' => $role('Receptionist'), 'password' => 'a-new-long-password', 'active' => true];
        $this->putJson("/api/modules/users/{$stronger}", $change)->assertForbidden();
        $this->postJson('/api/modules/users', ['name' => 'Two', 'email' => 'two@example.test', 'role_id' => $role('Owner')] + $change)->assertForbidden();
        $this->actingAs(User::findOrFail($doctor))->putJson("/api/booking-profiles/{$doctor}", $this->profile())->assertForbidden();
    }

    public function test_the_team_screen_is_gone_without_losing_its_data_or_permissions(): void
    {
        config(['clinic.modules.resources.hidden' => true]);
        $bootstrap = $this->getJson('/api/bootstrap')->assertOk();
        foreach (['staff', 'website_pages', 'menu_items'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $bootstrap->json('modules'));
            $this->assertStringNotContainsString('"module":"'.$hidden.'"', json_encode($bootstrap->json('menu')));
        }
        $this->assertStringContainsString('"module":"audit_logs"', json_encode($bootstrap->json('menu')));
        $this->assertSame(['Emma Wilson', 'Isabella Rose', 'Lily Morgan'], $this->getJson('/api/modules/users')->assertOk()->json('unlinked'));

        $roles = $this->getJson('/api/roles')->assertOk();
        $this->assertNotContains('staff', array_column($roles->json('permissions'), 'module'));
        $receptionist = collect($roles->json('roles'))->firstWhere('name', 'Receptionist');
        $visible = array_intersect(array_column($receptionist['permissions'], 'id'), array_column($roles->json('permissions'), 'id'));
        $this->putJson("/api/roles/{$receptionist['id']}", ['name' => 'Receptionist', 'permissions' => array_values($visible)])->assertOk();
        $this->assertSame(count($receptionist['permissions']), DB::table('permission_role')->where('role_id', $receptionist['id'])->count());

        $id = $this->saveUser(['name' => 'Emma Wilson', 'email' => 'emma@example.test']);
        $emma = DB::table('staff')->where('name', 'Emma Wilson')->value('id');
        $this->assertSame($emma, $this->putJson("/api/booking-profiles/{$id}", $this->profile())->assertOk()->json('id'));
        $this->assertSame(['Isabella Rose', 'Lily Morgan'], $this->getJson('/api/modules/users')->assertOk()->json('unlinked'));
    }

    public function test_existing_clinics_get_the_new_access_and_lose_the_team_menu_item(): void
    {
        $migration = require database_path('migrations/2026_12_16_000004_move_team_schedule_into_users.php');
        $migration->down();
        $this->assertDatabaseMissing('permissions', ['module' => 'users']);
        $team = DB::table('menu_items')->where('module', 'staff')->value('id');
        $this->assertDatabaseHas('menu_items', ['module' => 'resources', 'parent_id' => $team]);

        $migration->up();
        $this->assertDatabaseMissing('menu_items', ['module' => 'staff']);
        $this->assertDatabaseHas('menu_items', ['module' => 'resources', 'parent_id' => DB::table('menu_items')->where('module', 'services')->value('id')]);
        $holders = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')->join('roles', 'roles.id', '=', 'permission_role.role_id')->where('permissions.module', 'users')->pluck('roles.name');
        $this->assertSame(['Manager', 'Manager', 'Manager'], $holders->all());
    }

    public function test_a_new_treatment_belongs_to_no_one_until_services_and_hours_says_so(): void
    {
        $id = $this->saveUser();
        $staff = $this->putJson("/api/booking-profiles/{$id}", $this->profile())->assertOk()->json('id');
        $category = $this->postJson('/api/modules/service_categories', ['name' => 'Hair', 'color' => '#123456'])->assertOk()->json('id');
        $haircut = $this->postJson('/api/modules/services', ['name' => 'Hair cut', 'category_id' => $category, 'duration' => 30, 'buffer' => 10, 'price_cents' => 50, 'staff_ids' => [$staff], 'online_booking' => true, 'status' => 'active'])->assertOk()->json('id');
        $doneBy = fn (): array => collect($this->getJson('/api/modules/services?per_page=500')->assertOk()->json('rows'))->firstWhere('id', $haircut)['done_by'];
        $this->assertDatabaseMissing('service_staff', ['service_id' => $haircut]);
        $this->assertDatabaseMissing('staff_categories', ['staff_id' => $staff, 'service_category_id' => $category]);
        $this->assertSame([], $doneBy());

        $profile = $this->profile();
        $this->putJson("/api/booking-profiles/{$id}", ['category_ids' => [...$profile['category_ids'], $category], 'service_ids' => [...$profile['service_ids'], $haircut]] + $profile)->assertOk();
        $this->assertSame(['Hira'], $doneBy());

        $this->putJson("/api/modules/service_categories/{$category}", ['name' => 'Hair styling', 'color' => '#123456'])->assertOk();
        $this->assertStringContainsString('Hair styling', DB::table('staff')->where('id', $staff)->value('specialty'));

        $barber = $this->postJson('/api/modules/service_categories', ['name' => 'Barber', 'color' => '#654321'])->assertOk()->json('id');
        $this->putJson("/api/modules/services/{$haircut}", ['name' => 'Hair cut', 'category_id' => $barber, 'duration' => 30, 'buffer' => 10, 'price_cents' => 50, 'online_booking' => true, 'status' => 'active'])->assertOk();
        $this->assertSame(['Hira'], $doneBy());
        $this->assertDatabaseHas('staff_categories', ['staff_id' => $staff, 'service_category_id' => $barber]);
        $form = $this->getJson("/api/booking-profiles/{$id}")->assertOk()->json('categories');
        $picked = fn (string $key): array => collect($form)->flatMap(fn (array $group): array => $key === 'category' ? ($group['selected'] ? [$group['id']] : []) : array_column(array_filter($group['services'], fn (array $service): bool => $service['selected']), 'id'))->values()->all();
        $this->putJson("/api/booking-profiles/{$id}", ['category_ids' => $picked('category'), 'service_ids' => $picked('service')] + $profile)->assertOk();

        DB::table('staff')->where('id', $staff)->update(['status' => 'inactive']);
        $this->assertSame([], $doneBy());
    }

    public function test_clients_only_see_treatments_someone_does(): void
    {
        $category = $this->postJson('/api/modules/service_categories', ['name' => 'Ear Treatment', 'color' => '#123456'])->assertOk()->json('id');
        $service = $this->postJson('/api/modules/services', ['name' => 'Ear Cleaning', 'category_id' => $category, 'duration' => 30, 'buffer' => 10, 'price_cents' => 70, 'online_booking' => true, 'status' => 'active'])->assertOk()->json('id');
        $slug = DB::table('branches')->where('id', 1)->value('slug');
        $this->get("/book/{$slug}")->assertOk()->assertDontSee('Ear Cleaning');
        $this->get('/treatments')->assertOk()->assertDontSee('Ear Cleaning');

        $id = $this->saveUser();
        $profile = $this->profile();
        $staff = $this->putJson("/api/booking-profiles/{$id}", ['category_ids' => [...$profile['category_ids'], $category], 'service_ids' => [...$profile['service_ids'], $service]] + $profile)->assertOk()->json('id');
        $this->get("/book/{$slug}")->assertOk()->assertSee('Ear Cleaning');
        $this->get('/treatments')->assertOk()->assertSee('Ear Cleaning');

        DB::table('staff')->where('id', $staff)->update(['status' => 'inactive']);
        $this->get("/book/{$slug}")->assertOk()->assertDontSee('Ear Cleaning');
    }

    public function test_a_doctor_shows_as_dr_once_and_others_by_name_and_clients_do_not_choose_one(): void
    {
        $profile = $this->profile();
        $staff = $this->putJson("/api/booking-profiles/{$this->saveUser()}", $profile)->assertOk()->json('id');
        $slug = DB::table('branches')->where('id', 1)->value('slug');
        $this->get("/book/{$slug}")->assertOk()->assertDontSee('Dr. Hira')->assertDontSee('Emma Wilson')->assertSee('Your practitioner is chosen when you check in.');
        $this->assertSame('Dr. Hira', \App\Services\PractitionerName::displayById($staff));
        $this->assertSame('Emma Wilson', \App\Services\PractitionerName::displayById(1));

        DB::table('staff')->where('id', $staff)->update(['name' => 'Dr. Hira']);
        $this->assertSame('Dr. Hira', \App\Services\PractitionerName::displayById($staff));
        DB::table('staff')->where('id', $staff)->update(['name' => 'Drew Hira']);
        $this->assertSame('Dr. Drew Hira', \App\Services\PractitionerName::displayById($staff));
    }
}
