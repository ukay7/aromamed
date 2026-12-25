<?php

namespace Tests\Feature;

use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The same sheet upload run on the server. Every name and number here is made up.
 */
class ImportClientsCommandTest extends TestCase
{
    use DatabaseTruncation;

    private string $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicSeeder::class);
        $this->sheet = (string) tempnam(sys_get_temp_dir(), 'clients');
        file_put_contents($this->sheet, implode("\r\n", [
            'First Name,Last Name,Phone,Phone 2,Email',
            'Testa,Person,14165550101,14165550102,',
            'Solo,,14165550103,,',
            'Damaged,Number,4.47523E+11,,',
            ',,14165550104,,',
        ])."\r\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->sheet);
        parent::tearDown();
    }

    public function test_it_only_previews_until_forced_and_never_adds_a_client_twice(): void
    {
        $before = DB::table('clients')->count();

        $this->artisan('clinic:import-clients', ['file' => $this->sheet])
            ->expectsOutputToContain('Preview only. Nothing was added.')->assertSuccessful();
        $this->assertSame($before, DB::table('clients')->count());
        $this->assertSame(0, DB::table('client_imports')->count());

        $this->artisan('clinic:import-clients', ['file' => $this->sheet, '--force' => true])
            ->expectsOutputToContain('Added 2 clients')->assertSuccessful();
        $this->assertSame($before + 2, DB::table('clients')->count());
        $this->assertDatabaseHas('clients', ['name' => 'Testa Person', 'first_name' => 'Testa', 'last_name' => 'Person', 'phone' => '14165550101', 'phone_2' => '14165550102', 'email' => null, 'status' => 'active']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'imported', 'entity' => 'clients', 'user_id' => null]);

        $this->artisan('clinic:import-clients', ['file' => $this->sheet, '--force' => true])
            ->expectsOutputToContain('There is no new client to add.')->assertSuccessful();
        $this->assertSame($before + 2, DB::table('clients')->count());
    }

    public function test_it_stops_on_a_wrong_location_or_file(): void
    {
        $this->artisan('clinic:import-clients', ['file' => $this->sheet, 'branch' => 'nowhere', '--force' => true])
            ->expectsOutputToContain('No location with slug')->assertFailed();
        $this->artisan('clinic:import-clients', ['file' => $this->sheet.'.missing'])
            ->expectsOutputToContain('There is no readable file')->assertFailed();
    }
}
