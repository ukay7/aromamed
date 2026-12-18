<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchProvisioner;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\{DB, Hash};
use Tests\TestCase;

class UserTypesTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@aroma.local')->firstOrFail();
    }

    private function roleId(string $name): int
    {
        return (int) DB::table('roles')->where('branch_id', 1)->where('name', $name)->value('id');
    }

    private function doctor(): User
    {
        $this->actingAs($this->owner())->postJson('/api/modules/users', [
            'name' => 'Hira', 'email' => 'hira@example.test', 'role_id' => $this->roleId('Doctor'), 'password' => 'a-long-test-password', 'active' => true,
        ])->assertOk();

        return User::where('email', 'hira@example.test')->firstOrFail();
    }

    public function test_starter_user_types_are_the_six_the_clinic_uses(): void
    {
        $expected = ['Manager', 'Doctor', 'Practitioner', 'Receptionist', 'Accountant'];
        $names = array_column($this->actingAs($this->owner())->getJson('/api/roles')->assertOk()->json('roles'), 'name');
        $this->assertSame(['Owner', ...$expected], $names);

        $branch = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $this->assertEqualsCanonicalizing(['Branch Administrator', ...$expected], DB::table('roles')->where('branch_id', $branch)->pluck('name')->all());
        $manager = DB::table('roles')->where('branch_id', $branch)->where('name', 'Manager')->value('id');
        $modules = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')->where('role_id', $manager)->distinct()->pluck('module');
        $this->assertTrue($modules->contains('invoices'));
        $this->assertFalse($modules->contains('access'));
    }

    public function test_switching_a_type_off_blocks_its_users_until_it_is_on_again(): void
    {
        $doctor = $this->doctor();
        $role = $this->roleId('Doctor');
        $this->assertNotNull($doctor->email_verified_at);
        $this->actingAs($doctor)->get('/admin')->assertOk();

        $this->actingAs($this->owner())->putJson("/api/roles/{$role}/status", ['active' => false])->assertOk();
        $this->assertContains('Doctor (inactive)', array_column($this->getJson('/api/modules/users/lookup/role_id')->assertOk()->json(), 'label'));
        $this->postJson('/api/modules/users', ['name' => 'New', 'email' => 'new@example.test', 'role_id' => $role, 'password' => 'a-long-test-password', 'active' => true])->assertJsonValidationErrors('role_id');

        $this->actingAs($doctor)->getJson('/api/modules/clients')->assertForbidden();
        $this->get('/admin')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'hira@example.test', 'password' => 'a-long-test-password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->owner())->putJson("/api/roles/{$role}/status", ['active' => true])->assertOk();
        $this->post('/logout');
        $this->post('/login', ['email' => 'hira@example.test', 'password' => 'a-long-test-password'])->assertRedirect('/admin');
        $this->assertTrue(Hash::check('a-long-test-password', $doctor->fresh()->password));
    }

    public function test_a_type_is_deleted_only_when_nobody_uses_it(): void
    {
        $doctor = $this->doctor();
        $role = $this->roleId('Doctor');
        $this->deleteJson("/api/roles/{$role}")->assertJsonValidationErrors('role');
        $this->assertSame($role, $this->roleId('Doctor'));

        $this->putJson("/api/modules/users/{$doctor->id}", ['name' => 'Hira', 'email' => 'hira@example.test', 'role_id' => $this->roleId('Practitioner'), 'active' => true])->assertOk();
        $this->deleteJson("/api/roles/{$role}")->assertOk();
        $this->assertSame(0, $this->roleId('Doctor'));
        $this->assertNotNull($doctor->fresh());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'deleted')->where('entity', 'roles')->where('entity_id', $role)->exists());
    }

    public function test_the_owner_type_and_other_branches_are_protected(): void
    {
        $branch = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $elsewhere = DB::table('roles')->where('branch_id', $branch)->where('name', 'Doctor')->value('id');
        $this->actingAs($this->owner());
        $this->deleteJson('/api/roles/'.$this->roleId('Owner'))->assertJsonValidationErrors('role');
        $this->putJson('/api/roles/'.$this->roleId('Owner').'/status', ['active' => false])->assertJsonValidationErrors('role');
        $this->deleteJson("/api/roles/{$elsewhere}")->assertNotFound();

        $doctor = $this->doctor();
        $this->actingAs($doctor)->deleteJson('/api/roles/'.$this->roleId('Accountant'))->assertForbidden();
        $this->putJson('/api/roles/'.$this->roleId('Accountant').'/status', ['active' => false])->assertForbidden();
    }

    public function test_the_users_list_names_the_organization(): void
    {
        $row = collect($this->actingAs($this->owner())->getJson('/api/modules/users')->assertOk()->json('rows'))->firstWhere('email', 'owner@aroma.local');
        $this->assertSame(DB::table('organizations')->where('id', 1)->value('name'), $row['organization_id_label']);
    }
}
