<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchContext;
use App\Services\BranchDB;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Client numbers: every client has one, they run 2700001, 2700002, 2700003 in the order clients are added,
 * and a number is never given twice. Every name and number here is made up.
 */
class ClientNumbersTest extends TestCase
{
    use DatabaseTruncation;

    /** The eight sample clients take the first eight numbers, so this is the next one. */
    private const NEXT = 2700009;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
    }

    private function asOwner(): void
    {
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail());
    }

    /** @return list<int> the numbers of the clients found, oldest client first */
    private function numbers(string $column, string $like): array
    {
        return DB::table('clients')->where($column, 'like', $like)->orderBy('id')->pluck('client_number')->map(fn (mixed $number): int => (int) $number)->all();
    }

    private function numberOf(int $clientId): int
    {
        return (int) DB::table('clients')->where('id', $clientId)->value('client_number');
    }

    private function deskClient(string $name, string $phone): int
    {
        return $this->postJson('/api/staff-booking/clients', ['name' => $name, 'phone' => $phone])->assertOk()->assertJsonPath('existing', false)->json('id');
    }

    public function test_clients_already_on_the_list_are_numbered_oldest_first_and_only_once(): void
    {
        $this->assertSame(range(2700001, 2700008), $this->numbers('name', '%'));

        DB::table('clients')->insert([
            ['branch_id' => 1, 'name' => 'Earlier One', 'phone' => '4165550111', 'status' => 'active'],
            ['branch_id' => 1, 'name' => 'Earlier Two', 'phone' => '4165550112', 'status' => 'active'],
        ]);
        $this->assertSame(2, DB::table('clients')->whereNull('client_number')->count());

        $this->artisan('clinic:number-clients')
            ->expectsOutputToContain('Clients on the list: 10')
            ->expectsOutputToContain('Numbered now: 2 (2700009 to 2700010)')
            ->expectsOutputToContain('Client numbers in use: 2700001 to 2700010')
            ->expectsOutputToContain('The next new client gets 2700011.')->assertSuccessful();
        $this->assertSame([2700009, 2700010], $this->numbers('name', 'Earlier%'));

        $this->artisan('clinic:number-clients')
            ->expectsOutputToContain('Every client already has a number.')
            ->expectsOutputToContain('The next new client gets 2700011.')->assertSuccessful();
        $this->assertSame(range(2700001, 2700010), $this->numbers('name', '%'));
    }

    public function test_numbering_that_stopped_half_way_can_be_started_again(): void
    {
        DB::table('migrations')->where('migration', 'like', '%_add_client_numbers')->delete();
        Schema::drop('client_number_counter');
        DB::table('clients')->update(['client_number' => null]);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertSame(range(2700001, 2700008), $this->numbers('name', '%'));
        $this->asOwner();
        $this->assertSame(self::NEXT, $this->numberOf($this->deskClient('After Person', '4165550161')));
    }

    public function test_staff_adding_a_client_in_any_way_gives_the_next_number(): void
    {
        $this->asOwner();

        $form = $this->postJson('/api/modules/clients', ['name' => 'Form Person', 'email' => 'form@example.test', 'status' => 'active'])->assertOk()->json('id');
        $this->assertSame(self::NEXT, $this->numberOf($form));

        $desk = $this->deskClient('Desk Person', '4165550121');
        $this->assertSame(self::NEXT + 1, $this->numberOf($desk));

        $lead = $this->postJson('/api/modules/leads', ['name' => 'Lead Person', 'email' => 'lead@example.test', 'service_id' => 1, 'source' => 'website', 'status' => 'new'])->assertOk()->json('id');
        $converted = $this->postJson("/api/leads/{$lead}/convert")->assertOk()->json('id');
        $this->assertSame(self::NEXT + 2, $this->numberOf($converted));

        $sheet = (string) tempnam(sys_get_temp_dir(), 'clients');
        file_put_contents($sheet, implode("\r\n", ['First Name,Last Name,Phone,Email', 'Sheet,One,14165550131,', 'Sheet,Two,14165550132,', 'Sheet,Three,14165550133,'])."\r\n");
        try {
            $this->artisan('clinic:import-clients', ['file' => $sheet, '--force' => true])->expectsOutputToContain('Added 3 clients')->assertSuccessful();
        } finally {
            @unlink($sheet);
        }
        $this->assertSame([self::NEXT + 3, self::NEXT + 4, self::NEXT + 5], $this->numbers('name', 'Sheet %'));

        $this->assertSame(range(2700001, self::NEXT + 5), $this->numbers('name', '%'));
    }

    public function test_people_who_book_or_sign_up_on_the_website_get_the_next_number(): void
    {
        $this->post('/book/aroma-north-york', [
            'service_id' => 1, 'staff_id' => 1, 'starts_at' => '2026-10-31T16:00',
            'name' => 'Online Guest', 'email' => 'guest@example.test', 'phone' => '5550123', 'acknowledged' => true,
        ])->assertRedirect('/book/aroma-north-york')->assertSessionHasNoErrors();
        $this->assertSame([self::NEXT], $this->numbers('email', 'guest@example.test'));

        $this->post('/account/register', ['name' => 'Sara Client', 'email' => 'sara@example.test', 'phone' => '4165550199', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026'])
            ->assertRedirect('/account/verify');
        $this->assertSame([self::NEXT + 1], $this->numbers('email', 'sara@example.test'));
    }

    public function test_a_booking_that_fails_gives_its_number_back(): void
    {
        app(BranchContext::class)->setBranch(DB::table('branches')->where('slug', 'aroma-north-york')->first());
        $client = fn (string $name): array => ['name' => $name, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()];

        try {
            BranchDB::transaction(function () use ($client): void {
                BranchDB::table('clients')->insertGetId($client('Half Booked'));
                throw new RuntimeException('The time was taken.');
            });
        } catch (RuntimeException) {
            $this->assertDatabaseMissing('clients', ['name' => 'Half Booked']);
        }

        BranchDB::table('clients')->insertGetId($client('Fully Booked'));
        $this->assertSame([self::NEXT], $this->numbers('name', 'Fully Booked'));
    }

    public function test_a_number_is_never_given_again(): void
    {
        $this->asOwner();
        $gone = $this->deskClient('Gone Person', '4165550141');
        DB::table('clients')->where('id', $gone)->delete();

        $this->assertSame(self::NEXT + 1, $this->numberOf($this->deskClient('Next Person', '4165550142')));

        // A counter that was lost goes on after the highest number in use.
        DB::table('client_number_counter')->delete();
        $this->assertSame(self::NEXT + 2, $this->numberOf($this->deskClient('Later Person', '4165550143')));
    }

    public function test_the_number_is_shown_and_found_but_cannot_be_typed_over(): void
    {
        $this->asOwner();
        $sofia = DB::table('clients')->where('client_number', 2700003)->sole();

        $rows = $this->getJson('/api/modules/clients?search=2700003')->assertOk()->json('rows');
        $this->assertSame([[(int) $sofia->id, 2700003]], array_map(fn (array $row): array => [$row['id'], $row['client_number']], $rows));
        $this->getJson('/api/staff-booking/clients?search=2700003')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', (int) $sofia->id);
        $this->getJson("/api/clients/{$sofia->id}/overview")->assertOk()->assertJsonPath('client.client_number', 2700003);

        $this->putJson("/api/modules/clients/{$sofia->id}", ['name' => $sofia->name, 'email' => $sofia->email, 'status' => 'active', 'client_number' => 5])->assertOk();
        $this->assertSame(2700003, $this->numberOf((int) $sofia->id));
    }

    public function test_a_fresh_start_begins_the_numbers_again(): void
    {
        $this->artisan('clinic:fresh-start', ['--force' => true])
            ->expectsOutputToContain('Client numbers start again at 2700001.')->assertSuccessful();
        $this->assertSame(0, DB::table('clients')->count());

        $this->asOwner();
        $this->assertSame(2700001, $this->numberOf($this->deskClient('First Person', '4165550151')));
    }
}
