<?php

namespace Tests\Feature;

use App\Models\CustomerAccount;
use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ShopAndAccountsTest extends TestCase
{
    use DatabaseTruncation;

    private const SHOP = '/book/aroma-north-york';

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

    /** The 6-digit code from the last email the app sent. */
    private function lastCode(): string
    {
        $html = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
        preg_match('/>(\d{6})</', $html, $match);

        return $match[1];
    }

    private function signUp(string $email = 'sara@example.test'): CustomerAccount
    {
        $this->post('/account/register', ['name' => 'Sara Client', 'email' => $email, 'phone' => '4165550199', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026'])
            ->assertRedirect('/account/verify');
        $this->post('/account/verify', ['code' => $this->lastCode()]);

        return CustomerAccount::where('email', $email)->firstOrFail();
    }

    /**
     * A treatment booked on the booking page and put in the cart.
     *
     * @param  array<string, mixed>  $extra
     */
    private function bookVisit(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(self::SHOP.'/cart', $extra + [
            'type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00', 'for' => 'me',
            'name' => 'Sara Client', 'email' => 'sara@example.test', 'phone' => '4165550199', 'acknowledged' => 1,
        ]);
    }

    /** @return array{0: int, 1: CustomerAccount} order id and account */
    private function placeOrder(): array
    {
        $this->bookVisit()->assertRedirect(self::SHOP.'/cart');
        $this->post(self::SHOP.'/cart', ['type' => 'package', 'id' => 1])->assertRedirect(self::SHOP.'/cart');
        $this->post(self::SHOP.'/cart', ['type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend', 'recipient_email' => 'mia@example.test'])->assertRedirect(self::SHOP.'/cart');
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect('/account/register?branch=aroma-north-york');
        $account = $this->signUp();
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();

        return [(int) DB::table('orders')->latest('id')->value('id'), $account];
    }

    public function test_client_shops_signs_up_with_an_email_code_orders_books_and_cancels(): void
    {
        $this->get(self::SHOP)->assertOk()->assertSee('Add to cart')->assertSee('For me')->assertSee('Someone else');
        [$orderId, $account] = $this->placeOrder();

        $this->assertNotNull($account->fresh()->email_verified_at);
        $order = DB::table('orders')->find($orderId);
        $service = DB::table('services')->find(1);
        $package = DB::table('packages')->find(1);
        $this->assertSame('ORD-'.str_pad((string) $orderId, 6, '0', STR_PAD_LEFT), $order->number);
        $this->assertSame($service->price_cents + $package->price_cents + 10000, $order->subtotal_cents);
        $this->assertSame((int) round(($service->price_cents + $package->price_cents) * 0.13), $order->tax_cents, 'Gift cards are not taxed.');
        $this->assertSame($account->id, DB::table('clients')->where('id', $order->client_id)->value('customer_account_id'));
        $this->assertSame(['scheduled', 'active', 'pending'], DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->pluck('status')->all());
        $this->assertSame('pending', DB::table('gift_cards')->value('status'));
        $item = DB::table('order_items')->where('order_id', $orderId)->where('item_type', 'service')->first();
        $visit = DB::table('appointments')->find($item->appointment_id);
        $this->assertSame([$order->client_id, 'confirmed', '2026-10-31 16:00:00', null], [$visit->client_id, $visit->status, $visit->starts_at, $visit->staff_id], 'The time chosen on the booking page is booked with the order; the practitioner is chosen at check-in.');
        $this->get('/account/orders/'.$orderId)->assertOk()->assertSee($order->number)->assertSee('Booked')->assertDontSee('Choose a time');
        $this->get(self::SHOP.'/cart')->assertOk()->assertSee('Your cart is empty');
        $this->get('/account/bookings?view=calendar&month=2026-10')->assertOk()->assertSee($service->name);

        $clientPackage = DB::table('client_packages')->where('client_id', $order->client_id)->first();
        $this->post('/account/schedule', ['client_package_id' => $clientPackage->id, 'starts_at' => '2026-11-02T11:00'])->assertRedirect('/account/bookings');
        $this->get('/account/bookings')->assertSee('Session 1 of '.$package->sessions);

        $this->post('/account/bookings/'.$visit->id.'/cancel')->assertRedirect();
        $this->assertSame('cancelled', DB::table('appointments')->where('id', $visit->id)->value('status'));
        $this->assertSame(['to_schedule', null], array_values((array) DB::table('order_items')->where('id', $item->id)->first(['status', 'appointment_id'])));
        $this->getJson('/account/slots?order_item_id='.$item->id.'&date=2026-10-31')->assertOk()->assertJsonFragment(['date' => '2026-10-31']);
        $this->get('/account/orders/'.$orderId)->assertSee('Choose a time');
        $this->post('/account/schedule', ['order_item_id' => $item->id, 'starts_at' => '2026-10-30T10:00'])->assertSessionHasErrors('starts_at');
        $this->post('/account/schedule', ['order_item_id' => $item->id, 'starts_at' => '2026-10-31T16:00'])->assertRedirect('/account/bookings');
        $this->assertSame('scheduled', DB::table('order_items')->where('id', $item->id)->value('status'));
    }

    public function test_a_treatment_needs_a_time_and_can_be_booked_for_someone_else(): void
    {
        $this->post(self::SHOP.'/cart', ['type' => 'service', 'id' => 1])->assertSessionHasErrors(['starts_at', 'for'])->assertSessionDoesntHaveErrors('staff_id');
        $this->bookVisit(['starts_at' => '2026-10-30T10:00'])->assertSessionHasErrors('starts_at');
        $this->assertSame(0, app(\App\Services\ShopCart::class)->count(1));
        $account = $this->signUp();

        $this->bookVisit(['for' => 'other', 'name' => 'Omar Guest', 'email' => '', 'phone' => '4165550142'])->assertRedirect(self::SHOP.'/cart');
        $this->bookVisit(['for' => 'me', 'name' => '', 'phone' => ''])->assertSessionHasErrors('starts_at');
        $this->assertNotContains('16:00', collect($this->getJson(self::SHOP.'/slots?service_id=1&date=2026-10-31')->assertOk()->json('days.0.slots'))->all(), 'The treatment’s one place at that time is already in the cart.');
        DB::table('services')->where('id', 1)->update(['capacity' => 2]);
        $this->assertContains('16:00', collect($this->getJson(self::SHOP.'/slots?service_id=1&date=2026-10-31')->assertOk()->json('days.0.slots'))->all(), 'Two clients can have it at once now.');
        $this->bookVisit(['for' => 'other', 'name' => 'Omar Guest', 'email' => '', 'phone' => '4165550142'])->assertSessionHasErrors('starts_at');
        $this->bookVisit(['for' => 'me', 'name' => '', 'phone' => ''])->assertRedirect(self::SHOP.'/cart');
        $this->get(self::SHOP.'/cart')->assertSee('For Omar Guest')->assertSee('For you')->assertSee('Sat, Oct 31 · 4:00 PM');
        $this->get(self::SHOP)->assertSee('Omar Guest');

        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $own = DB::table('clients')->where('email', 'sara@example.test')->value('id');
        $omar = DB::table('clients')->where('name', 'Omar Guest')->first();
        $this->assertSame([$account->id, '4165550142', null], [(int) $omar->customer_account_id, $omar->phone, $omar->email]);
        $this->assertEqualsCanonicalizing([[$own, 0], [$omar->id, 0]], DB::table('appointments')->where('starts_at', '2026-10-31 16:00:00')->where('status', 'confirmed')->get(['client_id', 'staff_id'])->map(fn ($v): array => [(int) $v->client_id, (int) $v->staff_id])->all());
        $this->get('/account/bookings')->assertSee('For Omar Guest');
        $this->put('/account/profile', ['name' => 'Sara Renamed', 'phone' => '4165550111'])->assertRedirect();
        $this->assertSame(['Sara Renamed', 'Omar Guest'], [DB::table('clients')->where('id', $own)->value('name'), DB::table('clients')->where('id', $omar->id)->value('name')], 'Saving my details never changes the people I booked for.');
        $this->get('/account/profile')->assertSee('Sara Renamed');

        $this->bookVisit(['for' => 'other', 'name' => 'omar guest', 'email' => '', 'phone' => '4165550142', 'starts_at' => '2026-11-02T11:00'])->assertRedirect();
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('clients')->whereRaw('lower(name) = ?', ['omar guest'])->count(), 'The same person is not added twice.');

        $this->actingAs($this->owner());
        $this->getJson("/api/clients/{$omar->id}/overview")->assertOk()->assertJsonPath('account.own', false)->assertJsonPath('account.owner.id', $own);
        $this->getJson("/api/clients/{$own}/overview")->assertOk()->assertJsonPath('account.own', true)->assertJsonPath('account.people.0.name', 'Omar Guest');
        $orderId = DB::table('orders')->orderBy('id')->value('id');
        $this->getJson("/api/orders/{$orderId}")->assertOk()->assertJsonPath('data.account.email', 'sara@example.test')->assertJsonFragment(['client_id' => $omar->id, 'name' => 'Omar Guest']);
    }

    public function test_friends_booked_with_a_phone_or_an_email_get_their_visits_when_they_sign_up(): void
    {
        $sara = $this->signUp();
        $this->bookVisit(['for' => 'other', 'name' => 'Omar Guest', 'email' => '', 'phone' => '416-555-0142'])->assertRedirect();
        $this->bookVisit(['for' => 'other', 'name' => 'Lina Friend', 'email' => 'Lina@Example.test', 'phone' => '4165550177', 'starts_at' => '2026-11-02T16:00'])->assertRedirect();
        DB::table('services')->where('id', 1)->update(['capacity' => 2]);
        $this->bookVisit(['for' => 'me', 'name' => '', 'phone' => ''])->assertRedirect();
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $orderId = (int) DB::table('orders')->value('id');
        $own = (int) DB::table('clients')->where('email', 'sara@example.test')->value('id');
        $omar = DB::table('clients')->where('name', 'Omar Guest')->first();
        $omarVisit = (int) DB::table('appointments')->where('client_id', $omar->id)->value('id');
        $this->assertSame([$sara->id, null], [(int) $omar->customer_account_id, $omar->email]);
        $this->get('/account')->assertViewHas('counts', ['own' => 1, 'others' => 2]);
        $this->get('/account/bookings?who=others')->assertOk()->assertViewHas('counts', ['own' => 1, 'others' => 2])
            ->assertViewHas('visits', fn ($visits): bool => $visits->pluck('for')->sort()->values()->all() === ['Lina Friend', 'Omar Guest']);
        $this->get('/account/bookings?who=mine')->assertViewHas('visits', fn ($visits): bool => $visits->count() === 1 && $visits->first()->for === null);
        $this->post('/account/logout');

        $this->travel(1)->minutes();
        $this->post('/account/register', ['name' => 'Eve Other', 'email' => 'eve@example.test', 'phone' => '4165550142', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026']);
        $this->post('/account/verify', ['code' => $this->lastCode()])->assertRedirect();
        $this->assertSame($sara->id, (int) DB::table('clients')->where('id', $omar->id)->value('customer_account_id'), 'The same phone with another name does not take the record.');
        $this->post('/account/logout');

        $this->travel(1)->minutes();
        $this->post('/account/register', ['name' => 'Omar Guest', 'email' => 'omar@example.test', 'phone' => '(416) 555-0142', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026']);
        $this->post('/account/verify', ['code' => $this->lastCode()])->assertRedirect();
        $omarAccount = CustomerAccount::where('email', 'omar@example.test')->first();
        $this->assertSame([$omarAccount->id, 'omar@example.test'], [(int) DB::table('clients')->where('id', $omar->id)->value('customer_account_id'), DB::table('clients')->where('id', $omar->id)->value('email')]);
        $this->get('/account/bookings')->assertOk()->assertSee(\App\Services\BookingDocuments::reference($omarVisit))->assertSee('Booked by Sara Client')->assertDontSee('For Omar Guest');
        $this->get('/account/orders/'.$orderId)->assertNotFound();

        $this->bookVisit(['for' => 'me', 'starts_at' => '2026-11-02T11:00', 'name' => '', 'email' => '', 'phone' => ''])->assertRedirect();
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('clients')->whereRaw('lower(name) = ?', ['omar guest'])->count(), 'Omar keeps one profile.');
        $omarOwnVisit = (int) DB::table('appointments')->where('client_id', $omar->id)->max('id');
        $this->assertNotSame($omarVisit, $omarOwnVisit);
        $this->get('/account/bookings')->assertViewHas('counts', ['own' => 2, 'others' => 0])->assertSee(\App\Services\BookingDocuments::reference($omarOwnVisit));
        $this->post('/account/logout');

        $this->travel(1)->minutes();
        $this->post('/account/register', ['name' => 'Lina Friend', 'email' => 'lina@example.test', 'phone' => '4165550177', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026']);
        $this->post('/account/verify', ['code' => $this->lastCode()])->assertRedirect();
        $this->get('/account/bookings')->assertOk()->assertViewHas('counts', ['own' => 1, 'others' => 0])->assertSee('Booked by Sara Client');
        $this->post('/account/logout');

        $this->post('/account/login', ['email' => 'sara@example.test', 'password' => 'Aroma-test-2026'])->assertRedirect();
        $this->get('/account/bookings')->assertOk()->assertViewHas('counts', ['own' => 1, 'others' => 2])
            ->assertSee(\App\Services\BookingDocuments::reference($omarVisit))->assertDontSee(\App\Services\BookingDocuments::reference($omarOwnVisit));
        $this->get('/account/orders/'.$orderId)->assertOk()->assertSee('for Omar Guest');

        $this->actingAs($this->owner());
        $this->getJson("/api/clients/{$own}/overview")->assertOk()->assertJsonPath('account.counts', ['own' => 1, 'others' => 2]);
        $this->getJson("/api/clients/{$omar->id}/overview")->assertOk()->assertJsonPath('account.own', true)->assertJsonPath('account.counts', ['own' => 2, 'others' => 0])
            ->assertJsonPath('booked_by.0.id', $own);
    }

    public function test_a_gift_card_code_pays_the_order_and_cards_show_in_the_right_accounts(): void
    {
        $this->actingAs($this->owner());
        $amount = $this->postJson('/api/gift-cards', ['kind' => 'amount', 'amount' => 50, 'recipient_name' => 'Sara', 'recipient_email' => 'sara@example.test', 'how' => 'free'])->assertCreated()->json('id');
        $mail = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $code = DB::table('gift_cards')->where('id', $amount)->value('code');
        $this->assertSame('sara@example.test', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString(\App\Services\GiftCards::pretty($code), $mail->getHtmlBody());
        $package = $this->postJson('/api/gift-cards', ['kind' => 'package', 'package_id' => 2, 'recipient_name' => 'Mia', 'recipient_phone' => '(416) 555-0177', 'how' => 'free'])->assertCreated()->json('id');
        $loose = $this->postJson('/api/gift-cards', ['kind' => 'amount', 'amount' => 25, 'recipient_name' => 'Whoever', 'how' => 'free'])->assertCreated()->json('id');
        auth()->logout();

        $this->signUp();
        $this->get('/account/gift-cards')->assertOk()->assertSee(\App\Services\GiftCards::pretty($code))->assertDontSee('Add to my packages');
        $this->bookVisit()->assertRedirect();
        $this->post(self::SHOP.'/cart/gift-card', ['gift_card_code' => 'AROMA-NOPE-NOPE'])->assertSessionHasErrors('gift_card_code');
        $this->post(self::SHOP.'/cart/gift-card', ['gift_card_code' => \App\Services\GiftCards::pretty(DB::table('gift_cards')->where('id', $package)->value('code'))])->assertSessionHasErrors('gift_card_code');
        $this->post(self::SHOP.'/cart/gift-card', ['gift_card_code' => strtolower($code)])->assertRedirect(self::SHOP.'/cart');
        $this->get(self::SHOP.'/cart')->assertSee('To pay at the clinic');
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect();
        $order = DB::table('orders')->latest('id')->first();
        $this->assertSame($amount, (int) $order->gift_card_id);
        $this->get('/account/orders/'.$order->id)->assertSee('pays up to');
        $this->post('/account/gift-cards', ['code' => \App\Services\GiftCards::pretty(DB::table('gift_cards')->where('id', $loose)->value('code'))])->assertRedirect('/account/gift-cards');
        $this->assertSame(DB::table('clients')->where('email', 'sara@example.test')->value('id'), DB::table('gift_cards')->where('id', $loose)->value('holder_client_id'));

        $this->actingAs($this->owner());
        $invoiceId = $this->postJson("/api/orders/{$order->id}/invoice")->assertOk()->json('invoice_id');
        $paid = (int) DB::table('payments')->where('invoice_id', $invoiceId)->sum('amount_cents');
        $this->assertSame(min(5000, (int) $order->total_cents), $paid, 'The gift card given at checkout pays towards the invoice by itself.');
        $this->assertSame(max(0, 5000 - (int) $order->total_cents), (int) DB::table('gift_cards')->where('id', $amount)->value('balance_cents'));
        auth()->logout();
        $this->actingAs(CustomerAccount::where('email', 'sara@example.test')->firstOrFail(), 'customer');
        $invoiceNumber = DB::table('invoices')->where('id', $invoiceId)->value('number');
        $state = $paid >= (int) $order->total_cents ? 'Paid' : 'Part paid';
        $this->get('/account/invoices')->assertOk()->assertSeeInOrder([$invoiceNumber, 'For order', $order->number, $state]);
        $this->get('/account/invoices/'.$invoiceId)->assertOk()->assertSee($order->number)->assertSee('Payment · Gift card')->assertSee(\App\Services\GiftCards::pretty($code))->assertSee($state);
        $this->get('/account/orders')->assertOk()->assertSeeInOrder([$order->number, $invoiceNumber, $state]);
        $this->get('/account/orders/'.$order->id)->assertOk()->assertSee($invoiceNumber);
        $this->get('/account/invoices/999999')->assertNotFound();
        $this->post('/account/logout');

        $this->travel(1)->minutes();
        $this->post('/account/register', ['name' => 'Mia Friend', 'email' => 'mia@example.test', 'phone' => '416 555 0177', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026']);
        $this->post('/account/verify', ['code' => $this->lastCode()]);
        $this->get('/account/gift-cards')->assertOk()->assertSee('Add to my packages')->assertDontSee(\App\Services\GiftCards::pretty($code));
        $this->post("/account/gift-cards/{$package}/redeem")->assertRedirect('/account/packages');
        $mia = DB::table('clients')->where('email', 'mia@example.test')->value('id');
        $this->assertSame(['used', $mia], array_values((array) DB::table('gift_cards')->where('id', $package)->first(['status', 'holder_client_id'])));
        $this->assertSame(1, DB::table('client_packages')->where('client_id', $mia)->where('package_id', 2)->count());
        $this->post("/account/gift-cards/{$amount}/redeem")->assertNotFound();
    }

    public function test_a_gift_card_in_the_cart_is_changed_in_place(): void
    {
        $this->postJson(self::SHOP.'/cart', ['type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend'])->assertOk()->assertJsonPath('count', 1);
        $key = session('shop.cart.'.DB::table('branches')->where('slug', 'aroma-north-york')->value('id'))[0]['key'];

        $this->post(self::SHOP.'/cart', ['type' => 'gift_card', 'key' => $key, 'gift_kind' => 'amount', 'gift_amount' => 150, 'recipient_name' => 'Mia Khan'])
            ->assertRedirect(self::SHOP.'/cart')->assertSessionHas('cart_message', 'Gift card updated.');
        $this->get(self::SHOP.'/cart')->assertOk()->assertSee('Gift card · CAD 150.00')->assertSee('For Mia Khan')->assertDontSee('For Mia Friend')->assertSee('data-gift-edit', false);

        $this->post(self::SHOP.'/cart', ['type' => 'gift_card', 'key' => 'zzzzzzzzzz', 'gift_kind' => 'amount', 'gift_amount' => 50, 'recipient_name' => 'Nobody'])->assertSessionHasErrors('cart');
        $this->post(self::SHOP.'/cart', ['type' => 'gift_card', 'key' => $key, 'gift_kind' => 'amount', 'gift_amount' => 5, 'recipient_name' => 'Mia Khan'])->assertSessionHasErrors('gift_amount');
        $this->get(self::SHOP.'/cart')->assertSee('Gift card · CAD 150.00');
    }

    public function test_wrong_codes_and_other_peoples_records_are_refused(): void
    {
        $this->post('/account/register', ['name' => 'Ali Client', 'email' => 'ali@example.test', 'phone' => '4165550100', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026']);
        $this->get('/account')->assertRedirect('/account/verify');
        $this->post('/account/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull(CustomerAccount::where('email', 'ali@example.test')->value('email_verified_at'));
        $this->bookVisit();
        $this->post(self::SHOP.'/checkout', ['agree' => 1])->assertRedirect('/account/verify');
        $this->assertSame(0, DB::table('orders')->count());
        $this->post('/account/logout');

        [$orderId] = $this->placeOrder();
        $this->post('/account/logout');
        $this->travel(1)->minutes();
        $this->signUp('someone@example.test');
        $this->get('/account/orders/'.$orderId)->assertNotFound();
        $item = DB::table('order_items')->where('order_id', $orderId)->where('item_type', 'service')->value('id');
        $this->post('/account/schedule', ['order_item_id' => $item, 'starts_at' => '2026-11-02T16:00'])->assertSessionHasErrors('order_item_id');
        $this->assertSame('scheduled', DB::table('order_items')->where('id', $item)->value('status'));
        $this->get('/account/slots?order_item_id='.$item.'&date=2026-10-31')->assertNotFound();
    }

    public function test_front_desk_invoices_an_order_and_a_paid_gift_card_pays_another_invoice(): void
    {
        [$orderId] = $this->placeOrder();
        $this->actingAs($this->owner());
        $this->getJson('/api/orders')->assertOk()->assertJsonPath('data.0.id', $orderId);
        $invoiceId = $this->postJson("/api/orders/{$orderId}/invoice")->assertOk()->json('invoice_id');
        $order = DB::table('orders')->find($orderId);
        $this->assertSame($order->total_cents, DB::table('invoices')->where('id', $invoiceId)->value('total_cents'));
        $this->assertSame(1, DB::table('client_packages')->where('client_id', $order->client_id)->count(), 'The package bought online is not made twice.');

        $cash = DB::table('payment_methods')->where('branch_id', 1)->where('name', 'Cash')->value('id');
        $giftMethod = DB::table('payment_methods')->where('branch_id', 1)->where('name', 'Gift card')->value('id');
        $code = DB::table('gift_cards')->value('code');
        $other = $this->postJson('/api/billing/invoices', ['client_id' => 1, 'due_on' => '2026-10-30', 'discount' => 0, 'request_id' => (string) \Illuminate\Support\Str::uuid(), 'lines' => [['type' => 'product', 'item_id' => 1, 'quantity' => 1]]])->assertOk()->json('id');
        $this->postJson("/api/billing/invoices/{$other}/payments", ['amount' => 10, 'payment_method_id' => $giftMethod, 'gift_card_code' => $code, 'request_id' => (string) \Illuminate\Support\Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('gift_card_code');

        $this->postJson("/api/billing/invoices/{$invoiceId}/payments", ['amount' => $order->total_cents / 100, 'payment_method_id' => $cash, 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->assertSame(['active', 'paid', 'active'], [DB::table('gift_cards')->value('status'), DB::table('orders')->where('id', $orderId)->value('status'), DB::table('order_items')->where('item_type', 'gift_card')->value('status')]);

        $total = DB::table('invoices')->where('id', $other)->value('total_cents');
        $this->postJson("/api/billing/invoices/{$other}/payments", ['amount' => min(100, $total / 100), 'payment_method_id' => $giftMethod, 'gift_card_code' => strtolower(\App\Services\GiftCards::pretty($code)), 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $card = DB::table('gift_cards')->first();
        $this->assertSame([10000 - min(10000, $total), 1], [(int) $card->balance_cents, (int) $card->holder_client_id]);
        $this->assertSame(-min(10000, $total), (int) DB::table('gift_card_uses')->value('amount_cents'));
        $this->getJson("/api/gift-cards/{$card->id}")->assertOk()->assertJsonPath('data.holder', DB::table('clients')->where('id', 1)->value('name'));
    }

    public function test_desk_sells_and_gives_gift_cards_and_a_package_card_becomes_a_clients_package(): void
    {
        $this->actingAs($this->owner());
        $sold = $this->postJson('/api/gift-cards', ['kind' => 'amount', 'amount' => 75, 'recipient_name' => 'Nora', 'how' => 'sell', 'purchaser_client_id' => 2])->assertCreated()->json();
        $this->assertSame('pending', DB::table('gift_cards')->where('id', $sold['id'])->value('status'));
        $this->assertSame(7500, DB::table('invoices')->where('id', $sold['invoice_id'])->value('total_cents'), 'No tax on a gift card.');

        $free = $this->postJson('/api/gift-cards', ['kind' => 'package', 'package_id' => 2, 'recipient_name' => 'Winner', 'how' => 'free'])->assertCreated()->json();
        $this->assertNull($free['invoice_id']);
        $this->postJson("/api/gift-cards/{$free['id']}/redeem", ['client_id' => 3])->assertOk();
        $package = DB::table('client_packages')->where('client_id', 3)->where('package_id', 2)->first();
        $this->assertSame(3, $package->sessions_total);
        $this->assertSame(['used', 3, $package->id], array_values((array) DB::table('gift_cards')->where('id', $free['id'])->first(['status', 'holder_client_id', 'client_package_id'])));
        $this->postJson("/api/gift-cards/{$free['id']}/redeem", ['client_id' => 3])->assertUnprocessable();
        $this->postJson("/api/gift-cards/{$sold['id']}/void")->assertOk();
        $this->getJson('/api/gift-cards/lookup?code='.\App\Services\GiftCards::pretty(DB::table('gift_cards')->where('id', $sold['id'])->value('code')))->assertOk()->assertJsonPath('data.status', 'void');
    }

    public function test_clinic_sales_show_in_orders_and_gift_card_money_is_counted_once(): void
    {
        $this->actingAs($this->owner());
        $cash = DB::table('payment_methods')->where('branch_id', 1)->where('name', 'Cash')->value('id');
        $giftMethod = DB::table('payment_methods')->where('branch_id', 1)->where('name', 'Gift card')->value('id');
        $invoice = $this->postJson('/api/billing/invoices', ['client_id' => 1, 'due_on' => '2026-10-30', 'request_id' => (string) \Illuminate\Support\Str::uuid(), 'lines' => [
            ['type' => 'product', 'item_id' => 1, 'quantity' => 1], ['type' => 'package', 'item_id' => 1, 'quantity' => 1],
        ]])->assertOk()->json('id');
        $order = DB::table('orders')->where('invoice_id', $invoice)->first();
        $this->assertSame(['clinic', 'invoiced', 1], [$order->source, $order->status, (int) $order->client_id]);
        $this->assertSame([['product', 'collected'], ['package', 'active']], DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get(['item_type', 'status'])->map(fn (object $item): array => [$item->item_type, $item->status])->all());
        $this->assertSame((int) DB::table('client_packages')->where('invoice_id', $invoice)->value('id'), (int) DB::table('order_items')->where('order_id', $order->id)->where('item_type', 'package')->value('client_package_id'));
        $this->assertSame('clinic', $this->getJson('/api/orders?status=all')->assertOk()->json('data.0.source'));

        $sold = $this->postJson('/api/gift-cards', ['kind' => 'amount', 'amount' => 50, 'recipient_name' => 'Nora', 'how' => 'sell', 'purchaser_client_id' => 2])->assertCreated()->json();
        $this->assertTrue(DB::table('orders')->where('invoice_id', $sold['invoice_id'])->where('source', 'clinic')->exists(), 'A gift card sold at the desk is an order too.');
        $this->postJson("/api/billing/invoices/{$sold['invoice_id']}/payments", ['amount' => 50, 'payment_method_id' => $cash, 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();

        $before = $this->getJson('/api/reports?from=2026-10-01&to=2026-10-31')->assertOk()->json();
        $code = DB::table('gift_cards')->where('id', $sold['id'])->value('code');
        $this->postJson("/api/billing/invoices/{$invoice}/payments", ['amount' => 20, 'payment_method_id' => $giftMethod, 'gift_card_code' => $code, 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $after = $this->getJson('/api/reports?from=2026-10-01&to=2026-10-31')->assertOk()->json();
        $this->assertSame($before['collected_cents'], $after['collected_cents'], 'Money paid by gift card came in when the card was sold.');
        $this->assertSame($before['gift_card_cents'] + 2000, $after['gift_card_cents']);
        $this->assertSame($before['outstanding_cents'] - 2000, $after['outstanding_cents']);

        $left = (int) DB::table('invoices')->where('id', $invoice)->value('total_cents') - 2000;
        $this->postJson("/api/billing/invoices/{$invoice}/payments", ['amount' => $left / 100, 'payment_method_id' => $cash, 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->assertSame('paid', DB::table('orders')->where('id', $order->id)->value('status'));
        $this->assertSame($before['collected_cents'] + $left, $this->getJson('/api/reports?from=2026-10-01&to=2026-10-31')->json('collected_cents'));
    }

    public function test_staff_see_a_new_sign_up_and_can_check_its_email(): void
    {
        $this->post('/account/register', ['name' => 'Nina Web', 'email' => 'nina@example.test', 'phone' => '4165550177', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026'])
            ->assertRedirect('/account/verify');
        $account = CustomerAccount::where('email', 'nina@example.test')->firstOrFail();
        $client = DB::table('clients')->where('email', 'nina@example.test')->first();
        $this->assertSame($account->id, (int) $client->customer_account_id, 'The sign-up is on the client list before the email is checked.');
        auth('customer')->logout();

        $this->actingAs($this->owner());
        $this->getJson("/api/clients/{$client->id}/overview")->assertOk()->assertJsonPath('account.email_verified_at', null);
        $this->postJson("/api/clients/{$client->id}/verify-email")->assertOk();
        $this->assertNotNull($account->fresh()->email_verified_at);

        $known = DB::table('clients')->where('id', 1)->first();
        $this->app['auth']->forgetGuards();
        $this->post('/account/register', ['name' => $known->name, 'email' => $known->email, 'phone' => '4165550178', 'password' => 'Aroma-test-2026', 'password_confirmation' => 'Aroma-test-2026'])
            ->assertRedirect('/account/verify');
        $this->assertNull(DB::table('clients')->where('id', 1)->value('customer_account_id'), 'A client the clinic has is not linked before the email is checked.');
        $this->assertSame(1, DB::table('clients')->whereRaw('lower(email) = ?', [strtolower($known->email)])->count());
        auth('customer')->logout();
        $this->actingAs($this->owner());
        $this->getJson('/api/clients/1/overview')->assertOk()->assertJsonPath('account.waiting', true);
        $this->postJson('/api/clients/1/verify-email')->assertOk();
        $this->assertNotNull(DB::table('clients')->where('id', 1)->value('customer_account_id'), 'Checking the email links the client.');
    }

    public function test_a_photo_form_lists_only_the_chosen_clients_visits(): void
    {
        $this->actingAs($this->owner());
        $all = collect($this->getJson('/api/modules/photos/lookup/appointment_id')->assertOk()->json())->pluck('id')->map(fn ($id): int => (int) $id);
        $mine = collect($this->getJson('/api/modules/photos/lookup/appointment_id?client=1')->assertOk()->json())->pluck('id')->map(fn ($id): int => (int) $id);
        $this->assertNotEmpty($mine);
        $this->assertLessThan($all->count(), $mine->count());
        $this->assertSame([1], DB::table('appointments')->whereIn('id', $mine)->distinct()->pluck('client_id')->map(fn ($id): int => (int) $id)->all());
    }

    public function test_one_invoice_covers_several_visits(): void
    {
        $this->actingAs($this->owner());
        $visits = DB::table('appointments')->where('client_id', 1)->whereNotIn('status', ['cancelled', 'no_show'])
            ->whereNotIn('id', DB::table('invoices')->whereNotNull('appointment_id')->select('appointment_id'))->pluck('id');
        if ($visits->count() < 2) {
            foreach (['2026-11-03 10:00:00', '2026-11-04 10:00:00'] as $start) {
                $visits->push(DB::table('appointments')->insertGetId(['branch_id' => 1, 'client_id' => 1, 'service_id' => 1, 'staff_id' => 1, 'starts_at' => $start, 'ends_at' => date('Y-m-d H:i:s', strtotime($start) + 3600), 'duration' => 60, 'buffer' => 0, 'status' => 'confirmed', 'price_cents' => 5000, 'created_at' => now(), 'updated_at' => now()]));
            }
        }
        $pair = $visits->take(2)->map(fn ($v): int => (int) $v)->sort()->values()->all();
        $id = $this->postJson('/api/billing/invoices', ['client_id' => 1, 'due_on' => '2026-10-30', 'appointment_ids' => $pair, 'lines' => [], 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk()->json('id');
        $this->assertSame($pair, DB::table('invoice_lines')->where('invoice_id', $id)->where('item_type', 'appointment')->orderBy('item_id')->pluck('item_id')->map(fn ($v): int => (int) $v)->sort()->values()->all());
        $this->assertNull(DB::table('invoices')->where('id', $id)->value('appointment_id'));
        $this->postJson('/api/billing/invoices', ['client_id' => 1, 'due_on' => '2026-10-30', 'appointment_ids' => [$pair[0]], 'lines' => [], 'request_id' => (string) \Illuminate\Support\Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('appointment_id');
        $this->assertNotContains($pair[0], collect($this->getJson('/api/billing/options')->json('appointments'))->pluck('id')->all());
    }

    public function test_client_fills_a_built_form_from_their_account_and_known_details_are_saved(): void
    {
        $this->actingAs($this->owner());
        $fields = ['sections' => [['title' => 'About you', 'fields' => [
            ['id' => 'full_name', 'type' => 'text', 'label' => 'Full name', 'required' => true, 'prefill' => 'name'],
            ['id' => 'job', 'type' => 'text', 'label' => 'Occupation', 'prefill' => 'occupation'],
            ['id' => 'skin', 'type' => 'checkbox', 'label' => 'Skin concerns', 'options' => ['Acne', 'Dryness'], 'other' => true],
            ['id' => 'meds', 'type' => 'yesno', 'label' => 'Any medication?', 'required' => true, 'detail' => 'Which?'],
        ]]]];
        $formId = $this->postJson('/api/forms', ['name' => 'Intake', 'kind' => 'intake', 'content' => 'I agree.', 'status' => 'active', 'fields' => $fields])->assertSuccessful()->json('id');
        $form = (array) DB::table('form_templates')->find($formId);
        $this->app['auth']->forgetGuards();

        $this->signUp();
        $client = (int) DB::table('clients')->where('email', 'sara@example.test')->where('customer_account_id', CustomerAccount::value('id'))->value('id');
        $this->assertGreaterThan(0, $client, 'Signing up makes the client record.');
        $this->get('/account/forms/'.$form['id'])->assertOk()->assertSee('Intake');
        $answers = ['full_name' => 'Sara Client', 'job' => 'Designer', 'skin' => ['Acne', 'Other'], 'skin__other' => 'Redness', 'meds' => 'Yes', 'meds__detail' => 'Vitamin D'];
        $this->post('/account/forms/'.$form['id'], ['client' => $client, 'version' => 99, 'answers' => $answers, 'signed_name' => 'Sara Client', 'signature' => self::SIGNATURE, 'acknowledged' => 1])->assertSessionHasErrors('version');
        $this->post('/account/forms/'.$form['id'], ['client' => $client, 'version' => $form['version'], 'answers' => $answers, 'signed_name' => 'Sara Client', 'signature' => self::SIGNATURE, 'acknowledged' => 1])->assertRedirect('/account/forms');

        $consent = DB::table('consents')->where('client_id', $client)->first();
        $this->assertSame('Redness', json_decode($consent->answers, true)['skin__other']);
        $this->assertSame('Designer', DB::table('clients')->where('id', $client)->value('occupation'));
        $this->get('/account/signed/'.$consent->id)->assertOk();
        $this->get('/account/forms')->assertOk()->assertSee('Signed');
    }
}
