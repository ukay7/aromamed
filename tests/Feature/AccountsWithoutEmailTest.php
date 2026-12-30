<?php

namespace Tests\Feature;

use App\Models\CustomerAccount;
use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A clinic whose server has no email service yet. Codes cannot reach clients, so a person who is new to the
 * clinic uses their account straight away, a person the clinic already has records for waits until staff
 * confirm them, and staff read out the code for a new password. Every name, email and number here is made up.
 */
class AccountsWithoutEmailTest extends TestCase
{
    use DatabaseTruncation;

    private const SHOP = '/book/aroma-north-york';

    private const PASSWORD = 'Aroma-test-2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
        config(['clinic.email_codes' => false]);
    }

    private function asOwner(): void
    {
        $this->actingAs(User::where('email', 'owner@aroma.local')->firstOrFail(), 'web');
    }

    private function signUp(string $name, string $email, string $phone = '4165550199'): CustomerAccount
    {
        $this->post('/account/register', ['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertRedirect('/account/verify');

        return CustomerAccount::where('email', strtolower($email))->firstOrFail();
    }

    private function emailsSent(): int
    {
        return count(Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_a_new_person_uses_their_account_and_orders_without_a_code(): void
    {
        $this->post(self::SHOP.'/cart', [
            'type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00', 'for' => 'me',
            'name' => 'Nora New', 'email' => 'nora@example.test', 'phone' => '4165550199', 'acknowledged' => 1,
        ])->assertRedirect(self::SHOP.'/cart');
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect('/account/register?branch=aroma-north-york');
        $this->get('/account/register')->assertOk()->assertSee('book and order right away')->assertDontSee('email you a code');

        $account = $this->signUp('Nora New', 'nora@example.test');
        $this->get('/account/verify')->assertRedirect(self::SHOP.'/cart')->assertSessionHas('account_success');
        $this->assertNotNull($account->fresh()->email_verified_at);
        $this->assertNull($account->fresh()->verification_code);
        $this->assertSame(0, $this->emailsSent(), 'No code is made or sent.');

        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $order = DB::table('orders')->latest('id')->first();
        $this->assertNotNull($order, 'The order is placed.');
        $this->assertSame($account->id, (int) DB::table('clients')->where('id', $order->client_id)->value('customer_account_id'));
        $this->get('/account')->assertOk();

        $this->asOwner();
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(0);
    }

    public function test_a_client_the_clinic_already_has_waits_until_staff_confirm_them(): void
    {
        $known = DB::table('clients')->where('id', 1)->first();
        $account = $this->signUp($known->name, $known->email, '(416) 555-0100');

        $this->get('/account/verify')->assertOk()->assertSee('I have been confirmed')->assertDontSee('name="code"', false);
        $this->get('/account')->assertRedirect('/account/verify');
        $this->post('/account/verify', ['code' => '123456'])->assertRedirect('/account/verify');
        $this->post('/account/verify/resend')->assertRedirect('/account/verify');
        $this->assertNull($account->fresh()->email_verified_at);
        $this->assertNull(DB::table('clients')->where('id', 1)->value('customer_account_id'), 'Their earlier records stay closed until staff confirm them.');
        $this->assertSame(0, $this->emailsSent());
        auth('customer')->logout();

        $this->asOwner();
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $account->id)->assertJsonPath('0.client_id', 1)->assertJsonPath('0.phone_matches', true);
        $this->getJson('/api/clients/1/overview')->assertOk()->assertJsonPath('codes_by_email', false)->assertJsonPath('account.waiting', true);
        $this->postJson('/api/clients/1/account-code')->assertStatus(422);
        $this->postJson("/api/client-accounts/{$account->id}/confirm")->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'confirmed online account')->where('entity_id', $account->id)->count());
        $this->assertNotNull($account->fresh()->email_verified_at);
        $this->assertSame($account->id, (int) DB::table('clients')->where('id', 1)->value('customer_account_id'), 'Confirming opens their earlier records to the account.');
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(0);

        $this->post('/account/login', ['email' => $known->email, 'password' => self::PASSWORD])->assertRedirect('/account');
        $this->get('/account')->assertOk();
    }

    public function test_someone_a_friend_booked_for_waits_too_and_staff_confirm_them_from_the_list(): void
    {
        $friend = DB::table('customer_accounts')->insertGetId(['organization_id' => 1, 'name' => 'Asha Friend', 'email' => 'asha@example.test', 'password' => bcrypt(self::PASSWORD), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $booked = DB::table('clients')->insertGetId(['branch_id' => 1, 'name' => 'Bina Guest', 'phone' => '4165550222', 'status' => 'active', 'customer_account_id' => $friend, 'created_at' => now(), 'updated_at' => now()]);

        $account = $this->signUp('Bina Guest', 'bina@example.test', '(416) 555-0222');
        $this->get('/account/verify')->assertOk()->assertSee('I have been confirmed');
        $this->assertSame(0, DB::table('clients')->where('email', 'bina@example.test')->count(), 'No second record is made for someone already on the list.');
        auth('customer')->logout();

        $this->asOwner();
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $account->id)->assertJsonPath('0.client_id', $booked)->assertJsonPath('0.phone_matches', true);
        $this->postJson("/api/client-accounts/{$account->id}/confirm")->assertOk();
        $record = DB::table('clients')->where('id', $booked)->first();
        $this->assertSame([$account->id, 'bina@example.test'], [(int) $record->customer_account_id, $record->email], 'Their record moves to their own account.');
    }

    public function test_a_waiting_sign_up_stays_with_the_password_it_was_made_with_and_staff_can_remove_it(): void
    {
        $known = DB::table('clients')->where('id', 1)->first();
        $form = ['name' => $known->name, 'email' => $known->email, 'phone' => '4165550178', 'password_confirmation' => 'Someone-else-2026', 'password' => 'Someone-else-2026'];
        $account = $this->signUp($known->name, $known->email, '4165550178');
        auth('customer')->logout();

        $this->post('/account/register', $form)->assertSessionHasErrors('email');
        $this->assertTrue(password_verify(self::PASSWORD, $account->fresh()->password), 'Nobody else can put their own password on a sign-up that waits.');
        $this->post('/account/register', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD] + $form)->assertRedirect('/account/verify');
        auth('customer')->logout();

        $this->asOwner();
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(1)->assertJsonPath('0.phone_matches', false);
        $this->deleteJson("/api/client-accounts/{$account->id}")->assertOk();
        $this->assertNull(CustomerAccount::find($account->id));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'removed online sign-up')->where('entity_id', $account->id)->count());
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(0);

        $this->post('/account/register', $form)->assertRedirect('/account/verify');
        $again = CustomerAccount::where('email', $known->email)->firstOrFail();
        $this->get('/account/verify')->assertOk()->assertSee('I have been confirmed');
        auth('customer')->logout();
        $this->asOwner();
        $this->postJson("/api/client-accounts/{$again->id}/confirm")->assertOk();
        $this->deleteJson("/api/client-accounts/{$again->id}")->assertStatus(422);
        $this->assertNotNull(CustomerAccount::find($again->id), 'An account that is in use is never removed.');
    }

    public function test_a_new_password_closes_every_other_sign_in(): void
    {
        $account = $this->signUp('Nora New', 'nora@example.test');
        $this->get('/account/verify')->assertRedirect('/account');
        $this->put('/account/password', ['current_password' => self::PASSWORD, 'password' => 'Second-test-2026', 'password_confirmation' => 'Second-test-2026'])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get('/account')->assertOk();

        $account->fresh()->forceFill(['password' => 'Third-test-2026'])->save();
        $this->app['auth']->forgetGuards();
        $this->get(self::SHOP)->assertOk();
        $this->assertGuest('customer');

        $this->post('/account/login', ['email' => 'nora@example.test', 'password' => 'Third-test-2026'])->assertRedirect('/account');
        $account->fresh()->forceFill(['password' => 'Fourth-test-2026'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/account')->assertRedirect('/account/login');
        $this->get('/account/login')->assertOk()->assertSee('Please sign in again');
    }

    public function test_a_forgotten_password_is_replaced_with_a_code_that_staff_read_out(): void
    {
        $this->signUp('Nora New', 'nora@example.test');
        $this->get('/account/verify')->assertRedirect('/account');
        $client = (int) DB::table('clients')->where('email', 'nora@example.test')->value('id');
        $this->post('/account/logout');

        $this->get('/account/forgot')->assertOk()->assertSee('I have a code')->assertDontSee('Send code');
        $this->post('/account/forgot', ['email' => 'nora@example.test'])->assertRedirect('/account/reset');
        $this->get('/account/reset')->assertOk()->assertSee('Code from the clinic');
        $new = ['email' => 'nora@example.test', 'password' => 'Another-test-2026', 'password_confirmation' => 'Another-test-2026'];
        $this->post('/account/reset', $new + ['code' => '123456'])->assertSessionHasErrors('code');

        $this->asOwner();
        $this->getJson("/api/clients/{$client}/overview")->assertOk()->assertJsonPath('can.account_code', true);
        $code = $this->postJson("/api/clients/{$client}/account-code")->assertOk()->assertJsonPath('email', 'nora@example.test')->json('code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(0, $this->emailsSent(), 'The code is read out, not emailed.');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'gave a password code')->where('entity_id', $client)->count());

        $this->post('/account/reset', $new + ['code' => $code])->assertRedirect('/account');
        $this->post('/account/logout');
        $this->post('/account/login', ['email' => 'nora@example.test', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->post('/account/login', ['email' => 'nora@example.test', 'password' => 'Another-test-2026'])->assertRedirect('/account');
    }

    public function test_with_an_email_service_the_code_is_emailed_as_before(): void
    {
        config(['clinic.email_codes' => true]);
        $known = DB::table('clients')->where('id', 1)->first();
        $account = $this->signUp($known->name, $known->email, '4165550178');

        $this->assertSame(1, $this->emailsSent());
        $this->get('/account/verify')->assertOk()->assertSee('name="code"', false)->assertDontSee('I have been confirmed');
        $this->assertNull($account->fresh()->email_verified_at);
        auth('customer')->logout();

        $this->asOwner();
        $this->getJson('/api/client-accounts/waiting')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/clients/1/overview')->assertOk()->assertJsonPath('codes_by_email', true)->assertJsonPath('can.account_code', false);
        $this->postJson('/api/clients/1/account-code')->assertStatus(422);
    }

    public function test_the_test_email_command_says_whether_email_can_be_sent(): void
    {
        $this->artisan('clinic:test-email', ['to' => 'not-an-address'])->expectsOutputToContain('is not an email address')->assertFailed();
        $this->artisan('clinic:test-email', ['to' => 'desk@example.test'])->expectsOutputToContain('Sent to desk@example.test')->assertSuccessful();
        $this->assertSame(1, $this->emailsSent());

        config(['mail.default' => 'log']);
        $this->artisan('clinic:test-email', ['to' => 'desk@example.test'])->expectsOutputToContain('No email service is set')->assertFailed();
    }
}
