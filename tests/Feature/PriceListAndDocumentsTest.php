<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchProvisioner;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PriceListAndDocumentsTest extends TestCase
{
    use DatabaseTruncation;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
        $this->branch = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Downtown Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@aroma.local')->firstOrFail();
    }

    private function serviceId(string $name): int
    {
        return (int) DB::table('services')->where('branch_id', $this->branch)->where('name', $name)->value('id');
    }

    /** @return array<string, mixed> */
    private function bookOnline(string $time, string $email): array
    {
        $service = $this->serviceId('Laser Hair Removal – Face');
        $staff = (int) DB::table('service_staff')->where('service_id', $service)->value('staff_id');
        $this->post('/book/aroma-downtown', [
            'service_id' => $service, 'staff_id' => $staff, 'starts_at' => '2026-10-31T'.$time,
            'name' => 'Test Client '.$time, 'email' => $email, 'phone' => '5550100', 'acknowledged' => true,
        ])->assertRedirect('/book/aroma-downtown')->assertSessionHas('booking_confirmation');

        return session('booking_confirmation');
    }

    public function test_owner_loads_price_list_with_test_team_and_reloading_does_not_duplicate(): void
    {
        $this->actingAs($this->owner());
        $first = $this->postJson("/api/organization/branches/{$this->branch}/price-list", ['with_team' => true])->assertOk()
            ->assertJsonPath('services', 24)->assertJsonPath('packages', 22)->assertJsonCount(3, 'accounts')->json();
        $this->assertNotEmpty($first['accounts'][0]['password']);
        $this->postJson("/api/organization/branches/{$this->branch}/price-list", ['with_team' => true])->assertOk()->assertJsonPath('accounts.0.password', null);

        $this->assertSame(24, DB::table('services')->where('branch_id', $this->branch)->count());
        $this->assertSame(22, DB::table('packages')->where('branch_id', $this->branch)->count());
        $this->assertSame(2, DB::table('staff')->where('branch_id', $this->branch)->count());
        $this->assertSame(4, DB::table('branch_user')->where('branch_id', $this->branch)->count());
        foreach (['usama' => 'Doctor', 'nimer' => 'Practitioner', 'anas' => 'Receptionist'] as $login => $role) {
            $roleId = DB::table('users')->where('email', $login.'.aroma-downtown@aroma.test')->value('role_id');
            $this->assertSame([$role, $this->branch, 0], array_values((array) DB::table('roles')->where('id', $roleId)->first(['name', 'branch_id', 'is_owner'])));
        }
        $face = DB::table('services')->find($this->serviceId('Laser Hair Removal – Face'));
        $this->assertSame([20, 10, 7000], [$face->duration, $face->buffer, $face->price_cents]);
        $this->assertSame(40000, DB::table('packages')->where('service_id', $face->id)->value('price_cents'));
        $this->assertTrue(DB::table('audit_logs')->where('branch_id', $this->branch)->where('action', 'price_list_loaded')->exists());

        $this->get('/book/aroma-downtown')->assertOk()->assertSee('Laser Hair Removal – Face')->assertSee('Save $20')->assertSee('per visit');
    }

    public function test_price_list_preview_matches_what_loading_creates(): void
    {
        $this->actingAs($this->owner());
        $url = "/api/organization/branches/{$this->branch}/price-list";
        $preview = $this->getJson($url)->assertOk()->assertJsonPath('already_loaded', false)->assertJsonPath('has_staff', false)->assertJsonPath('others', [])->json();
        $this->assertSame(0, DB::table('services')->where('branch_id', $this->branch)->count());
        $this->assertSame([['Dr. Usama', 'Doctor'], ['Nimer', 'Practitioner'], ['Anas', 'Receptionist']], array_map(fn (array $member): array => [$member['name'], $member['role']], $preview['team']));

        $loaded = $this->postJson($url, ['with_team' => true])->assertOk()->json();
        $services = array_merge(...array_column($preview['categories'], 'services'));
        $this->assertSame([$loaded['categories'], $loaded['services'], $loaded['packages']], [count($preview['categories']), count($services), count($preview['packages'])]);
        $this->assertEqualsCanonicalizing(array_column($services, 'name'), DB::table('services')->where('branch_id', $this->branch)->pluck('name')->all());
        $this->assertSame(array_column($preview['team'], 'email'), array_column($loaded['accounts'], 'email'));
        $this->assertSame(2000, $preview['packages'][0]['saving_cents']);

        DB::table('services')->where('branch_id', $this->branch)->where('name', 'Laser Hair Removal – Face')->update(['name' => 'Haircut']);
        $this->getJson($url)->assertOk()->assertJsonPath('already_loaded', true)->assertJsonPath('others', ['Haircut'])->assertJsonPath('team.0.exists', true);
    }

    public function test_test_logins_never_fall_back_to_an_administrator_role(): void
    {
        DB::table('roles')->where('branch_id', $this->branch)->where('name', 'Doctor')->update(['name' => 'Physician']);
        $this->actingAs($this->owner())->postJson("/api/organization/branches/{$this->branch}/price-list", ['with_team' => true])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'no user type called Doctor'));
        $this->assertSame(0, DB::table('services')->where('branch_id', $this->branch)->count());
        $this->assertFalse(DB::table('users')->where('email', 'like', '%@aroma.test')->exists());
    }

    public function test_migration_adds_the_doctor_user_type_to_existing_branches_once(): void
    {
        $doctor = DB::table('roles')->where('branch_id', $this->branch)->where('name', 'Doctor')->value('id');
        DB::table('permission_role')->where('role_id', $doctor)->delete();
        DB::table('roles')->where('id', $doctor)->delete();
        $permissions = fn (string $role): array => DB::table('permission_role')->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->where('roles.branch_id', $this->branch)->where('roles.name', $role)->orderBy('permission_id')->pluck('permission_id')->all();

        $migration = require database_path('migrations/2026_12_16_000001_add_doctor_user_type.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('roles')->where('branch_id', $this->branch)->where('name', 'Doctor')->count());
        $this->assertNotEmpty($permissions('Doctor'));
        $this->assertSame($permissions('Practitioner'), $permissions('Doctor'));
    }

    public function test_only_the_organization_owner_can_load_the_price_list(): void
    {
        $manager = User::factory()->create(['organization_id' => 1]);
        $this->actingAs($manager)->getJson("/api/organization/branches/{$this->branch}/price-list")->assertForbidden();
        $this->actingAs($manager)->postJson("/api/organization/branches/{$this->branch}/price-list")->assertForbidden();
        $this->assertSame(0, DB::table('services')->where('branch_id', $this->branch)->count());
    }

    public function test_command_loads_into_an_empty_branch_and_assigns_new_practitioners(): void
    {
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown'])->assertSuccessful();
        $this->assertSame(2, DB::table('staff')->where('branch_id', $this->branch)->whereNull('user_id')->count());
        $this->assertTrue(DB::table('service_staff')->where('service_id', $this->serviceId('Body Contouring'))->exists());
        $this->artisan('clinic:load-price-list', ['branch' => 'missing'])->assertFailed();

        $keptBefore = DB::table('services')->where('branch_id', 1)->where('status', 'active')->count();
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-north-york', '--hide-others' => true])->assertSuccessful();
        $this->assertSame(24, DB::table('services')->where('branch_id', 1)->where('status', 'active')->count());
        $this->assertSame($keptBefore + 24, DB::table('services')->where('branch_id', 1)->count());
        $this->get('/book/aroma-north-york')->assertOk()->assertSee('HydraFacial Signature (60 min)')->assertDontSee('Skin consultation');
    }

    public function test_home_page_shows_the_menu_and_packages_and_links_to_the_spa_that_offers_them(): void
    {
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown'])->assertSuccessful();
        DB::table('services')->where('branch_id', '!=', $this->branch)->update(['online_booking' => false]);
        $this->assertGreaterThan(1, DB::table('branches')->where('active', true)->count());

        $this->get('/')->assertOk()
            ->assertSee('Laser Hair Removal')->assertSee('Add to cart')
            ->assertSee(url('/book/aroma-downtown').'#category=Laser%20Hair%20Removal', false)
            ->assertSee(url('/book/aroma-downtown').'#packages', false)
            ->assertSee(url('/book/aroma-downtown').'#gift', false);

        DB::table('services')->update(['online_booking' => false]);
        $this->get('/')->assertOk()->assertDontSee('Add to cart')->assertSee('id="locations"', false)->assertSee('Online booking opens soon');
    }

    public function test_online_booking_gets_a_reference_and_a_signed_pdf(): void
    {
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown']);
        $confirmation = $this->bookOnline('11:00', 'pdf@example.test');

        $id = (int) DB::table('appointments')->where('branch_id', $this->branch)->value('id');
        $this->assertSame('AM-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT), $confirmation['reference']);
        $this->assertSame(7000, $confirmation['price_cents']);
        $this->get($confirmation['pdf_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/book/aroma-downtown/confirmation/{$id}")->assertForbidden();
        $this->get(str_replace("/confirmation/{$id}", '/confirmation/'.($id + 1), $confirmation['pdf_url']))->assertForbidden();
    }

    public function test_staff_reschedule_respects_the_session_buffer_and_documents_download(): void
    {
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown']);
        $this->bookOnline('11:00', 'first@example.test');
        $this->bookOnline('12:00', 'second@example.test');
        $second = DB::table('appointments')->where('branch_id', $this->branch)->orderByDesc('id')->first();
        $this->actingAs($this->owner())->withSession(['branch_id' => $this->branch]);

        $move = fn (string $time) => $this->putJson("/api/modules/appointments/{$second->id}", [
            'client_id' => $second->client_id, 'service_id' => $second->service_id, 'staff_id' => $second->staff_id, 'room_id' => null, 'device_id' => null,
            'client_package_id' => null, 'waitlist_id' => null, 'starts_at' => '2026-10-31T'.$time, 'duration' => $second->duration,
            'buffer' => $second->buffer, 'status' => 'confirmed', 'notes' => $second->notes,
        ]);
        $move('11:20')->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $move('11:30')->assertOk();
        $this->assertSame('2026-10-31 11:30:00', DB::table('appointments')->where('id', $second->id)->value('starts_at'));
        $this->assertTrue(DB::table('audit_logs')->where('entity', 'appointments')->where('entity_id', $second->id)->where('action', 'updated')->exists());

        $this->getJson("/api/appointments/{$second->id}/summary")->assertOk()->assertJsonPath('reference', 'AM-'.str_pad((string) $second->id, 6, '0', STR_PAD_LEFT))->assertJsonPath('invoice', null);
        $this->get("/api/appointments/{$second->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $invoice = $this->postJson('/api/billing/invoices', ['client_id' => $second->client_id, 'appointment_id' => $second->id, 'due_on' => '2026-10-31', 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk()->json('id');
        $this->getJson("/api/appointments/{$second->id}/summary")->assertJsonPath('invoice.id', $invoice);
        $this->get("/api/billing/invoices/{$invoice}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_keep_only_branch_previews_then_deletes_other_branches(): void
    {
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown', '--with-team' => true]);
        $this->bookOnline('11:00', 'gone@example.test');
        $keptServices = DB::table('services')->where('branch_id', 1)->count();
        $downtownLogin = DB::table('users')->where('email', 'usama.aroma-downtown@aroma.test')->value('id');

        $this->artisan('clinic:keep-only-branch', ['branch' => 'aroma-north-york'])->assertSuccessful();
        $this->assertSame(2, DB::table('branches')->count());

        $this->artisan('clinic:keep-only-branch', ['branch' => 'aroma-north-york', '--force' => true])->assertSuccessful();
        $this->assertSame(['aroma-north-york'], DB::table('branches')->pluck('slug')->all());
        foreach (config('tenancy.tables') as $table) {
            $this->assertSame(0, DB::table($table)->where('branch_id', $this->branch)->count(), $table);
        }
        $this->assertSame($keptServices, DB::table('services')->where('branch_id', 1)->count());
        $this->assertFalse((bool) DB::table('users')->where('id', $downtownLogin)->value('active'));
        $this->assertTrue((bool) DB::table('users')->where('email', 'owner@aroma.local')->value('active'));
        $this->actingAs($this->owner())->get('/book/aroma-north-york')->assertOk();
        $this->artisan('clinic:keep-only-branch', ['branch' => 'nope'])->assertFailed();
    }
}
