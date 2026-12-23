<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Loading a contacts sheet: it waits to be looked at, and only then are its new clients added.
 * Every name and number here is made up.
 */
class ClientImportTest extends TestCase
{
    use DatabaseTruncation;

    private const HEADINGS = 'First Name,Middle Name,Last Name,Phonetic First Name,Phonetic Middle Name,Phonetic Last Name,Name Prefix,Name Suffix,Nickname,File As,Organization Name,Organization Title,Organization Department,Birthday,Notes,Photo,Labels,Phone 1 - Label,Phone 1 - Value';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicSeeder::class);
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail());
    }

    private function upload(string $contents, string $name = 'contacts.csv'): TestResponse
    {
        return $this->post('/api/client-imports', ['file' => UploadedFile::fake()->createWithContent($name, $contents)], ['Accept' => 'application/json']);
    }

    /** @param  array<string, string>  $values  sheet heading to value; the rest stay empty */
    private function row(array $values): string
    {
        return implode(',', array_map(fn (string $heading): string => '"'.str_replace('"', '""', $values[$heading] ?? '').'"', explode(',', self::HEADINGS)));
    }

    private function sheet(string ...$rows): string
    {
        return "\u{FEFF}".self::HEADINGS."\r\n".implode("\r\n", $rows)."\r\n";
    }

    public function test_an_uploaded_sheet_is_shown_first_and_added_only_when_asked(): void
    {
        $before = DB::table('clients')->count();
        $full = $this->row([
            'First Name' => 'Testa', 'Middle Name' => 'Mid', 'Last Name' => 'Person', 'Phonetic First Name' => 'TES-ta', 'Phonetic Middle Name' => 'mid', 'Phonetic Last Name' => 'PER-son',
            'Name Prefix' => 'Dr.', 'Name Suffix' => 'Jr.', 'Nickname' => 'Tee', 'File As' => 'Person, Testa', 'Organization Name' => 'Example Co', 'Organization Title' => 'Lead', 'Organization Department' => 'Care',
            'Birthday' => '1990-05-14', 'Notes' => "Line one\nLine two", 'Photo' => 'https://example.test/photo.jpg', 'Labels' => 'Canada ::: * myContacts', 'Phone 1 - Label' => 'Mobile', 'Phone 1 - Value' => '+14165557001 ::: 416-555-7002',
        ]);
        $short = $this->row(['First Name' => 'Solo', 'Phone 1 - Value' => '4165557003']);

        $id = $this->upload($this->sheet($full, $short))->assertOk()->json('id');

        $this->assertSame($before, DB::table('clients')->count());
        $this->getJson("/api/client-imports/{$id}")->assertOk()
            ->assertJsonPath('status', 'waiting')->assertJsonPath('new', 2)->assertJsonPath('total', 2)
            ->assertJsonCount(19, 'columns')->assertJsonPath('columns.0.field', 'first_name')->assertJsonPath('columns.0.filled', 2)
            ->assertJsonPath('rows.0.data.name', 'Testa Mid Person')->assertJsonPath('rows.0.data.phone_2', '416-555-7002');

        $this->postJson("/api/client-imports/{$id}/add")->assertOk()->assertJsonPath('added', 2);

        $client = DB::table('clients')->where('phone', '+14165557001')->first();
        $this->assertSame(
            ['Testa Mid Person', 'Testa', 'Mid', 'Person', 'TES-ta', 'Dr.', 'Jr.', 'Tee', 'Person, Testa', 'Example Co', 'Lead', 'Care', '1990-05-14', "Line one\nLine two", 'https://example.test/photo.jpg', 'Canada, * myContacts', 'Mobile', 'active', 0],
            [$client->name, $client->first_name, $client->middle_name, $client->last_name, $client->phonetic_first_name, $client->name_prefix, $client->name_suffix, $client->nickname, $client->file_as, $client->organization_name, $client->organization_title, $client->organization_department, $client->birth_date, $client->notes, $client->photo_url, $client->labels, $client->phone_type, $client->status, (int) $client->marketing_consent],
        );
        $this->assertSame($before + 2, DB::table('clients')->count());
        $this->getJson('/api/modules/clients?search=Testa')->assertOk()->assertJsonPath('rows.0.first_name', 'Testa');

        $this->postJson("/api/client-imports/{$id}/add")->assertStatus(422);
        $this->assertSame($before + 2, DB::table('clients')->count());
    }

    public function test_clients_already_on_file_and_unusable_rows_are_skipped(): void
    {
        DB::table('clients')->insert(['branch_id' => 1, 'name' => 'Onfile Person', 'phone' => '+1 (416) 555-7100', 'status' => 'active']);
        $before = DB::table('clients')->count();

        $id = $this->upload($this->sheet(
            $this->row(['First Name' => 'Onfile', 'Phone 1 - Value' => '4165557100']),
            $this->row(['First Name' => 'Relative', 'Phone 1 - Value' => '4165557100']),
            $this->row(['First Name' => 'Twice', 'Phone 1 - Value' => '4165557101']),
            $this->row(['First Name' => 'Twice', 'Phone 1 - Value' => '+14165557101']),
            $this->row(['Phone 1 - Value' => '4165557102']),
            $this->row(['First Name' => 'Damaged', 'Phone 1 - Value' => '1.4166E+10']),
            ',,,,,,,,,,,,,,,,,,',
        ))->assertOk()->json('id');

        $this->getJson("/api/client-imports/{$id}")->assertOk()
            ->assertJsonPath('total', 6)->assertJsonPath('new', 2)->assertJsonPath('duplicate', 2)->assertJsonPath('problem', 2)
            ->assertJsonPath('rows.1.note', 'Same phone as Onfile Person.');
        $this->getJson("/api/client-imports/{$id}?state=problem")->assertOk()->assertJsonCount(2, 'rows');

        $this->postJson("/api/client-imports/{$id}/add")->assertOk()->assertJsonPath('added', 2);
        $this->assertSame($before + 2, DB::table('clients')->count());

        $again = $this->upload($this->sheet($this->row(['First Name' => 'Relative', 'Phone 1 - Value' => '4165557100'])))->assertOk()->json('id');
        $this->getJson("/api/client-imports/{$again}")->assertOk()->assertJsonPath('new', 0)->assertJsonPath('duplicate', 1);
    }

    public function test_clients_are_still_recognised_when_the_list_is_long(): void
    {
        DB::table('clients')->insert(array_map(fn (int $number): array => ['branch_id' => 1, 'name' => "Listed{$number}", 'phone' => (string) (4370000000 + $number), 'status' => 'active'], range(1, 1500)));

        $id = $this->upload($this->sheet($this->row(['First Name' => 'Listed1500', 'Phone 1 - Value' => '4370001500'])))->assertOk()->json('id');

        $this->getJson("/api/client-imports/{$id}")->assertOk()->assertJsonPath('duplicate', 1)->assertJsonPath('new', 0);
    }

    public function test_extra_columns_are_kept_and_unreadable_values_are_not_lost(): void
    {
        $id = $this->upload("First Name,Birthday,E-mail 1 - Value,Phone 1 - Value,Favourite colour\nExtra,--05-14,not-an-email,4165557200,Green\nMail,,MAIL@example.test,,\n")->assertOk()->json('id');
        $this->postJson("/api/client-imports/{$id}/add")->assertOk()->assertJsonPath('added', 2);

        $client = DB::table('clients')->where('first_name', 'Extra')->first();
        $this->assertNull($client->birth_date);
        $this->assertNull($client->email);
        $this->assertSame("Favourite colour: Green\nEmail as written: not-an-email\nBirthday as written: --05-14", $client->other_details);
        $this->assertSame('MAIL@example.test', DB::table('clients')->where('first_name', 'Mail')->value('email'));
    }

    public function test_a_waiting_sheet_can_be_discarded_and_a_wrong_file_is_refused(): void
    {
        $before = DB::table('clients')->count();
        $id = $this->upload($this->sheet($this->row(['First Name' => 'Never', 'Phone 1 - Value' => '4165557300'])))->assertOk()->json('id');

        $this->deleteJson("/api/client-imports/{$id}")->assertOk();

        $this->assertSame([$before, 0, 0], [DB::table('clients')->count(), DB::table('client_imports')->count(), DB::table('client_import_rows')->count()]);
        $this->upload("Item,Price\nSoap,4\n")->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload(self::HEADINGS."\n")->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload("PK\x03\x04", 'contacts.csv')->assertStatus(422)->assertJsonValidationErrors('file');
        $this->upload('x', 'contacts.pdf')->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_only_people_who_may_add_clients_can_import(): void
    {
        $role = DB::table('roles')->insertGetId(['branch_id' => 1, 'name' => 'Viewer', 'is_owner' => false]);
        DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => DB::table('permissions')->where('name', 'clients.view')->value('id')]);
        $user = User::factory()->create(['organization_id' => 1, 'role_id' => $role]);
        DB::table('branch_user')->insert(['branch_id' => 1, 'user_id' => $user->id, 'role_id' => $role, 'active' => true]);
        $this->actingAs($user);

        $this->getJson('/api/client-imports')->assertForbidden();
        $this->upload($this->sheet($this->row(['First Name' => 'Blocked'])))->assertForbidden();
    }
}
