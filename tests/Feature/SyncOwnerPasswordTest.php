<?php

namespace Tests\Feature;

use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SyncOwnerPasswordTest extends TestCase
{
    use DatabaseTruncation;

    private string $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = (string) env('CLINIC_OWNER_PASSWORD');
        $this->seed(ClinicSeeder::class);
    }

    protected function tearDown(): void
    {
        $this->setOwnerPassword($this->original);
        parent::tearDown();
    }

    public function test_owner_password_follows_the_environment(): void
    {
        $this->setOwnerPassword('Changed-On-Live-2026!');
        $this->artisan('clinic:sync-owner-password')->assertSuccessful();

        $this->assertTrue(Hash::check('Changed-On-Live-2026!', DB::table('users')->where('is_org_owner', true)->value('password')));
    }

    public function test_weak_passwords_are_refused_outside_local(): void
    {
        $before = DB::table('users')->where('is_org_owner', true)->value('password');
        $this->setOwnerPassword('aa');
        $this->artisan('clinic:sync-owner-password')->assertFailed();

        $this->assertSame($before, DB::table('users')->where('is_org_owner', true)->value('password'));
    }

    private function setOwnerPassword(string $password): void
    {
        $_ENV['CLINIC_OWNER_PASSWORD'] = $_SERVER['CLINIC_OWNER_PASSWORD'] = $password;
        putenv('CLINIC_OWNER_PASSWORD='.$password);
        Env::enablePutenv();
    }
}
