<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchProvisioner;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A fresh start before the clinic opens: clients and everything that happened with them go, and what the
 * clinic set up for itself (its location, logins, roles, team, treatments and website) stays as it is.
 */
class FreshStartTest extends TestCase
{
    use DatabaseTruncation;

    /** What the clinic set up for itself. A fresh start leaves every row of it. */
    private const SETUP = [
        'organizations', 'branches', 'users', 'branch_user', 'roles', 'permissions', 'permission_role', 'menu_items', 'settings', 'staff',
        'staff_categories', 'service_categories', 'services', 'service_staff', 'resources', 'packages', 'products', 'suppliers',
        'payment_methods', 'membership_plans', 'form_templates', 'campaigns', 'website_pages', 'website_faqs',
    ];

    /** Tables that are emptied without having a client column of their own. */
    private const HISTORY = [
        'clients', 'customer_accounts', 'appointments', 'order_items', 'invoice_lines', 'payments', 'package_redemptions',
        'treatment_records', 'record_amendments', 'stock_movements', 'blocked_times', 'website_messages',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'owner@aroma.local')->firstOrFail();
    }

    /**
     * Olivia books at the desk (a visit, a package with its first session, a product and a gift card, with a
     * discount), the order is invoiced, part paid and part refunded, and the rest of her file is filled in.
     * Every kind of link between the tables that hold a client's history is then in use.
     */
    private function fillOliviasFile(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $cart = '/api/staff-booking/cart';
        $this->postJson($cart, ['client_id' => 2, 'type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00'])->assertOk();
        $this->postJson($cart, ['client_id' => 2, 'type' => 'service', 'service_id' => 8, 'starts_at' => '2026-11-02T10:00', 'package_id' => 2])->assertOk();
        $this->postJson($cart, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk();
        $this->postJson($cart, ['client_id' => 2, 'type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend'])->assertOk();
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2, 'discount_type' => 'percent', 'discount_value' => 10])->assertOk();
        $order = DB::table('orders')->sole();
        $invoice = $this->postJson('/api/orders/'.$order->id.'/invoice')->assertOk()->json('invoice_id');
        $this->postJson($cart, ['client_id' => 3, 'type' => 'product', 'id' => 2])->assertOk();

        $stamp = ['branch_id' => 1, 'created_at' => now(), 'updated_at' => now()];
        $paid = DB::table('payments')->insertGetId($stamp + ['invoice_id' => $invoice, 'payment_method_id' => 1, 'amount_cents' => 5000, 'request_id' => 'fresh-paid', 'user_id' => $owner->id]);
        DB::table('payments')->insert($stamp + ['invoice_id' => $invoice, 'payment_method_id' => 1, 'amount_cents' => -2000, 'refund_of' => $paid, 'request_id' => 'fresh-refund', 'user_id' => $owner->id]);
        $visit = DB::table('appointments')->where('client_id', 2)->where('starts_at', '2026-10-31 16:00:00')->value('id');
        $bought = DB::table('client_packages')->where('client_id', 2)->value('id');
        $followUp = DB::table('follow_ups')->insertGetId($stamp + ['client_id' => 2, 'appointment_id' => $visit, 'service_id' => 8, 'client_package_id' => $bought, 'due_on' => '2026-11-20', 'reason' => 'Next session', 'created_by' => $owner->id]);
        DB::table('appointments')->where('id', $visit)->update(['follow_up_id' => $followUp]);
        $account = DB::table('customer_accounts')->insertGetId(['organization_id' => 1, 'name' => 'Olivia Chen', 'email' => 'olivia@example.test', 'password' => bcrypt('Olivia-Fresh-2026'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('clients')->where('id', 2)->update(['customer_account_id' => $account]);
        DB::table('orders')->where('id', $order->id)->update(['customer_account_id' => $account]);
        DB::table('photos')->insert($stamp + ['client_id' => 2, 'appointment_id' => $visit, 'caption' => 'Before', 'stage' => 'before', 'taken_on' => '2026-10-30', 'path' => 'branches/1/client-files/before.jpg', 'mime' => 'image/jpeg']);
        DB::table('blocked_times')->insert($stamp + ['staff_id' => 1, 'starts_at' => '2026-11-05 09:00:00', 'ends_at' => '2026-11-05 12:00:00', 'reason' => 'Training']);
        DB::table('website_messages')->insert($stamp + ['name' => 'A Visitor', 'email' => 'visitor@example.test', 'message' => 'Do you open on Sundays?']);
        DB::table('campaigns')->update(['status' => 'prepared']);
        DB::table('message_outbox')->insert($stamp + ['client_id' => 2, 'campaign_id' => 1, 'channel' => 'email', 'subject' => 'A birthday wish', 'body' => 'Hello Olivia', 'dedup_key' => 'campaign-1-2']);
    }

    /**
     * @param  array<int, string>  $tables
     * @return array<string, int> how many rows each table holds
     */
    private function rowsIn(array $tables): array
    {
        return array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables));
    }

    public function test_without_force_it_only_shows_what_would_go(): void
    {
        $this->fillOliviasFile();
        $before = $this->rowsIn([...self::SETUP, ...self::HISTORY, 'orders', 'invoices', 'audit_logs']);

        $this->artisan('clinic:fresh-start')->expectsOutputToContain('Preview only. Nothing was deleted.')->assertSuccessful();

        $this->assertSame($before, $this->rowsIn(array_keys($before)));
        $this->assertSame('prepared', DB::table('campaigns')->value('status'));
    }

    public function test_it_empties_clients_and_their_history_and_keeps_what_the_clinic_set_up(): void
    {
        $this->fillOliviasFile();
        $setup = $this->rowsIn(self::SETUP);
        $stock = DB::table('products')->orderBy('id')->pluck('stock', 'id')->all();
        $this->assertGreaterThan(0, DB::table('audit_logs')->count());

        $this->artisan('clinic:fresh-start', ['--force' => true])->expectsOutputToContain('North York starts fresh')->assertSuccessful();

        foreach (array_column(Schema::getTables(), 'name') as $table) {
            if (Schema::hasColumn($table, 'client_id') || in_array($table, self::HISTORY, true)) {
                $this->assertSame(0, DB::table($table)->count(), $table.' still has rows.');
            }
        }
        $this->assertSame($setup, $this->rowsIn(self::SETUP));
        $this->assertSame($stock, DB::table('products')->orderBy('id')->pluck('stock', 'id')->all(), 'Stock on the shelf is not history.');
        $this->assertSame('draft', DB::table('campaigns')->value('status'), 'A campaign whose messages went can be used again.');
        $this->assertSame([[1, 'fresh_start']], DB::table('audit_logs')->get(['id', 'action'])->map(fn (object $entry): array => [$entry->id, $entry->action])->all());

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('stats.clients', 0)->assertJsonPath('stats.collected_cents', 0)
            ->assertJsonPath('stats.outstanding_cents', 0)->assertJsonPath('new_orders', 0)->assertJsonCount(0, 'appointments');
        $first = $this->postJson('/api/staff-booking/clients', ['name' => 'First Client', 'phone' => '416 555 0001'])->assertOk()->json('id');
        $this->assertSame(1, $first, 'Numbers start from 1 again.');
        $this->postJson('/api/staff-booking/cart', ['client_id' => $first, 'type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00'])->assertOk();
        $this->postJson('/api/staff-booking/confirm', ['client_id' => $first])->assertOk();
        $this->assertSame([1, 'ORD-000001'], array_values((array) DB::table('orders')->sole(['id', 'number'])));
        $this->assertSame(1, DB::table('appointments')->sole()->id);
    }

    public function test_the_location_to_keep_is_named_when_there_are_several(): void
    {
        app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Downtown Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $clients = DB::table('clients')->count();

        $this->artisan('clinic:fresh-start', ['--force' => true])->expectsOutputToContain('say which one stays')->assertFailed();
        $this->artisan('clinic:fresh-start', ['branch' => 'nowhere', '--force' => true])->expectsOutputToContain('No location with slug "nowhere"')->assertFailed();
        $this->artisan('clinic:fresh-start', ['branch' => 'aroma-north-york'])->expectsOutputToContain('Downtown')->assertSuccessful();
        $this->assertSame([2, $clients], [DB::table('branches')->count(), DB::table('clients')->count()]);

        $this->artisan('clinic:fresh-start', ['branch' => 'aroma-north-york', '--force' => true])->assertSuccessful();
        $this->assertSame(['aroma-north-york'], DB::table('branches')->pluck('slug')->all());
        $this->assertSame(0, DB::table('clients')->count());
        $this->assertGreaterThan(0, DB::table('services')->where('branch_id', 1)->count());
        $this->assertTrue((bool) DB::table('users')->where('email', 'owner@aroma.local')->value('active'));
        $this->actingAs($this->owner())->get('/admin/book')->assertOk();
    }

    public function test_client_photos_stay_on_the_disk_until_they_are_asked_for(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('branches/1/client-files/before.jpg', 'photo');
        Storage::disk('local')->put('media/branches/1/logo/logo.png', 'logo');

        $this->artisan('clinic:fresh-start', ['--force' => true])->expectsOutputToContain('add --delete-files to remove them too')->assertSuccessful();
        Storage::disk('local')->assertExists('branches/1/client-files/before.jpg');

        $this->artisan('clinic:fresh-start', ['--force' => true, '--delete-files' => true])->assertSuccessful();
        Storage::disk('local')->assertMissing('branches/1/client-files/before.jpg');
        Storage::disk('local')->assertExists('media/branches/1/logo/logo.png');
    }
}
