<?php

namespace Tests\Feature;

use App\Models\CustomerAccount;
use App\Models\User;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Booking at the desk: staff use the website's booking box for a client they choose. What they add is that
 * client's draft until it is confirmed into an order with one appointment for each visit.
 */
class StaffBookingTest extends TestCase
{
    use DatabaseTruncation;

    private const CART = '/api/staff-booking/cart';

    private const DISCOUNT = '/api/staff-booking/discount';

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

    /** A member of staff of the given user type, with access to the branch. */
    private function staffMember(string $type): User
    {
        $role = DB::table('roles')->where('name', $type)->value('id');
        $user = User::factory()->create(['organization_id' => 1, 'role_id' => $role]);
        DB::table('branch_user')->insert(['branch_id' => 1, 'user_id' => $user->id, 'role_id' => $role, 'active' => true]);

        return $user;
    }

    /**
     * A treatment with its time, added to a client's booking. Olivia Chen, a HydraFacial, tomorrow at four.
     *
     * @param  array<string, mixed>  $extra
     */
    private function addVisit(array $extra = []): TestResponse
    {
        return $this->postJson(self::CART, $extra + ['client_id' => 2, 'type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00']);
    }

    /** A piece of the booking data as the page carries it for its script, where quotes are written as \u0022. */
    private function inPage(string $json): string
    {
        return str_replace('"', '\u0022', $json);
    }

    /** @return list<array<string, mixed>> the items kept in a client's draft */
    private function draft(int $clientId): array
    {
        return json_decode((string) DB::table('booking_drafts')->where('client_id', $clientId)->value('items'), true) ?? [];
    }

    public function test_the_desk_shows_the_website_booking_box_with_prices_packages_and_the_client_chosen(): void
    {
        DB::table('services')->where('id', 2)->update(['online_booking' => false]);
        $this->get('/admin/book')->assertRedirect('/login');
        $this->actingAs($this->owner());

        $this->get('/admin/book')->assertOk()->assertSee('Choose a client')->assertSee('HydraFacial')->assertSee('$185')
            ->assertSee('The Skin Ritual')->assertSee('Gentle Cleanser')->assertSee('Add to booking')->assertSee('Confirm booking')
            ->assertSee('Skin consultation')->assertDontSee('Someone else')->assertDontSee('Add to cart')
            ->assertSee('desk-mast', false)->assertDontSee('site-foot', false)->assertDontSee('aroma-chrome', false);
        $this->get('/book/aroma-north-york')->assertOk()->assertSee('Add to cart')->assertDontSee('Skin consultation')->assertDontSee('Add to booking')
            ->assertSee('site-foot', false)->assertDontSee('desk-mast', false);

        $this->get('/admin/book?client=1')->assertOk()->assertSee('Maya Bennett')->assertSee('Sample alert: adhesive sensitivity')
            ->assertSee($this->inPage('"left":6'), false)->assertSee('For this client');
        $this->get('/admin/book?client=1&service=1&use=1')->assertOk()->assertSee($this->inPage('"open":{"service":1,"use":1}'), false);
        $this->get('/admin/book?client=999')->assertOk()->assertSee('Choose a client');

        $week = $this->getJson('/api/staff-booking/slots?service_id=1&date=2026-10-31&client_id=2')->assertOk()->json('days');
        $this->assertCount(7, $week);
        $this->assertContains('16:00', $week[0]['slots']);
        $this->assertSame([1, 2], $week[0]['team']['16:00']);
        $this->getJson('/api/staff-booking/slots?service_id=1&date=2026-10-29')->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_a_booking_is_kept_as_the_clients_draft_while_staff_serve_someone_else(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit(['staff_id' => 1, 'notes' => 'Sensitive skin'])->assertOk()
            ->assertJsonPath('cart.count', 1)->assertJsonPath('cart.lines.0.name', 'HydraFacial')->assertJsonPath('cart.lines.0.for', 'With Emma Wilson')
            ->assertJsonPath('cart.lines.0.price', '$185')->assertJsonPath('cart.lines.0.stale', false);
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'package', 'id' => 2])->assertOk()->assertJsonPath('cart.count', 2);
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1, 'quantity' => 2])->assertOk()->assertJsonPath('cart.count', 4);
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend'])
            ->assertOk()->assertJsonPath('cart.count', 5)->assertJsonPath('cart.lines.3.name', 'Gift card · $100');

        $this->assertCount(4, $this->draft(2));
        $this->assertSame(0, DB::table('orders')->count(), 'A draft is not an order.');
        $this->assertSame(0, DB::table('appointments')->where('client_id', 2)->where('starts_at', '2026-10-31 16:00:00')->count(), 'A draft books nothing.');

        $this->addVisit(['client_id' => 3, 'service_id' => 2, 'starts_at' => '2026-10-31T10:00'])->assertOk()->assertJsonPath('cart.lines.0.for', 'Practitioner at check-in');
        $drafts = $this->getJson('/api/staff-booking/drafts')->assertOk()->json('drafts');
        $this->assertEqualsCanonicalizing([[2, 'Olivia Chen', 5], [3, 'Sofia Laurent', 1]], array_map(fn (array $draft): array => [$draft['client_id'], $draft['name'], $draft['count']], $drafts));
        $this->assertSame('Clinic Owner', $drafts[0]['by']);

        $this->get('/admin/book?client=2')->assertOk()->assertSee('With Emma Wilson')->assertSee('Mia Friend')->assertSee('Sofia Laurent');
        $key = $this->draft(2)[1]['key'];
        $this->deleteJson(self::CART.'/'.$key.'?client_id=2')->assertOk()->assertJsonPath('cart.count', 4);
        $this->deleteJson(self::CART.'/'.$key)->assertUnprocessable()->assertJsonValidationErrors('client_id');

        $this->deleteJson('/api/staff-booking/drafts/3')->assertOk()->assertJsonCount(1, 'drafts');
        $this->assertSame(0, DB::table('booking_drafts')->where('client_id', 3)->count());
        $this->assertCount(3, $this->draft(2));
    }

    public function test_confirming_books_every_visit_for_the_client_in_one_order(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit(['staff_id' => 1, 'notes' => 'Sensitive skin'])->assertOk();
        $this->addVisit(['service_id' => 8, 'starts_at' => '2026-11-02T10:00', 'package_id' => 2])->assertOk()->assertJsonPath('cart.lines.1.name', 'Facial Refresh · 3 visits');
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk();
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend'])->assertOk();

        $done = $this->postJson('/api/staff-booking/confirm', ['client_id' => 2, 'notes' => 'Pays by card'])->assertOk()->json('redirect');
        $order = DB::table('orders')->sole();
        $this->assertStringEndsWith('/admin/book?done='.$order->id, $done);
        $this->assertSame(['staff', 'placed', 2, 'Pays by card', 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)], [$order->source, $order->status, $order->client_id, $order->notes, $order->number]);
        $this->assertSame(18500 + 36000 + 3500 + 10000, $order->subtotal_cents);
        $this->assertSame(0, DB::table('booking_drafts')->count(), 'Confirming empties the draft.');

        $first = DB::table('appointments')->where('client_id', 2)->where('starts_at', '2026-10-31 16:00:00')->sole();
        $this->assertSame([1, 1, 'confirmed', 18500, null], [$first->service_id, $first->staff_id, $first->status, $first->price_cents, $first->client_package_id]);
        $this->assertSame('Booked by Clinic Owner in order '.$order->number.'. Sensitive skin', $first->notes);
        $second = DB::table('appointments')->where('client_id', 2)->where('starts_at', '2026-11-02 10:00:00')->sole();
        $bought = DB::table('client_packages')->where('client_id', 2)->sole();
        $this->assertSame([8, null, $bought->id, 0], [$second->service_id, $second->staff_id, $second->client_package_id, $second->price_cents]);
        $this->assertSame([2, 3], [$bought->package_id, $bought->sessions_total]);

        $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertSame([['service', 'scheduled'], ['package', 'active'], ['product', 'to_collect'], ['gift_card', 'pending']], $items->map(fn (object $item): array => [$item->item_type, $item->status])->all());
        $this->assertSame([$first->id, $second->id], [$items[0]->appointment_id, $items[1]->appointment_id]);

        $this->get('/admin/book?done='.$order->id)->assertOk()->assertSee('Booked for')->assertSee('Olivia Chen')->assertSee($order->number)
            ->assertSee('AM-'.str_pad((string) $first->id, 6, '0', STR_PAD_LEFT))->assertSee('Emma Wilson')->assertSee('First session booked')->assertSee('2 appointments on the calendar');
        $this->getJson('/api/orders/'.$order->id)->assertOk()->assertJsonPath('data.source', 'staff')->assertJsonCount(4, 'data.items');
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2])->assertUnprocessable()->assertJsonValidationErrors('cart');

        $invoiceId = $this->postJson('/api/orders/'.$order->id.'/invoice')->assertOk()->json('invoice_id');
        $this->assertSame($order->total_cents, DB::table('invoices')->where('id', $invoiceId)->value('total_cents'));
    }

    public function test_a_session_of_a_package_the_client_already_has_costs_nothing(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit(['client_id' => 2, 'client_package_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('client_package_id');
        $this->addVisit(['client_id' => 1, 'service_id' => 2, 'starts_at' => '2026-10-31T10:00', 'client_package_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('client_package_id');
        $this->addVisit(['client_id' => 1, 'client_package_id' => 1, 'package_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('package_id');

        $this->addVisit(['client_id' => 1, 'client_package_id' => 1])->assertOk()
            ->assertJsonPath('cart.lines.0.price', '$0')->assertJsonPath('cart.total', '$0')->assertJsonPath('owned.0.left', 5)
            ->assertJsonPath('cart.lines.0.detail', 'Sat, Oct 31 · 4:00 PM · from their The Skin Ritual · 6 visits');

        $this->postJson('/api/staff-booking/confirm', ['client_id' => 1])->assertOk();
        $order = DB::table('orders')->sole();
        $visit = DB::table('appointments')->where('client_id', 1)->where('starts_at', '2026-10-31 16:00:00')->sole();
        $this->assertSame([1, 0], [$visit->client_package_id, $visit->price_cents]);
        $item = DB::table('order_items')->where('order_id', $order->id)->sole();
        $this->assertSame(['HydraFacial · package session', 0, null, $visit->id], [$item->description, $item->total_cents, $item->client_package_id, $item->appointment_id]);
        $this->get('/admin/book?client=1')->assertOk()->assertSee($this->inPage('"left":5'), false);

        $this->postJson('/api/orders/'.$order->id.'/cancel')->assertOk();
        $this->assertSame('cancelled', DB::table('appointments')->where('id', $visit->id)->value('status'));
        $this->assertSame(1, DB::table('client_packages')->where('id', 1)->count(), 'Cancelling the booking leaves the package the client already had.');
        $this->get('/admin/book?client=1')->assertOk()->assertSee($this->inPage('"left":6'), false);
    }

    public function test_a_time_taken_since_the_draft_was_saved_is_flagged_and_cannot_be_confirmed(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit(['starts_at' => '2026-10-31T16:07'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->addVisit(['staff_id' => 3])->assertUnprocessable()->assertJsonValidationErrors('staff_id');
        $this->addVisit(['staff_id' => 1])->assertOk();
        $this->addVisit(['service_id' => 2, 'starts_at' => '2026-10-31T16:30'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $free = $this->getJson('/api/staff-booking/slots?service_id=2&date=2026-10-31&client_id=2')->assertOk()->json('days.0.slots');
        $this->assertNotContains('16:30', $free, 'A visit already in the draft keeps the client busy.');
        $this->assertContains('17:15', $free);

        $this->postJson('/api/modules/appointments', ['client_id' => 3, 'service_id' => 1, 'staff_id' => 1, 'room_id' => null, 'device_id' => null, 'client_package_id' => null,
            'starts_at' => '2026-10-31T16:00', 'duration' => 60, 'buffer' => 10, 'status' => 'confirmed', 'notes' => null])->assertOk();

        $this->get('/admin/book?client=2')->assertOk()->assertSee('This time is no longer free');
        $this->addVisit(['client_id' => 4, 'service_id' => 2, 'starts_at' => '2026-10-31T16:15', 'staff_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('staff_id');
        $this->addVisit(['client_id' => 4, 'service_id' => 2, 'starts_at' => '2026-10-31T16:15'])->assertOk()->assertJsonPath('cart.lines.0.stale', false);

        $answer = $this->postJson('/api/staff-booking/confirm', ['client_id' => 2])->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertStringContainsString('is no longer free', $answer->json('errors.cart.0'));
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertCount(1, $this->draft(2), 'The draft stays, so staff can choose another time.');

        DB::table('services')->where('id', 2)->update(['status' => 'inactive']);
        $this->get('/admin/book?client=4')->assertOk()->assertSee('1 item was taken out of this draft');
        $this->assertSame(0, DB::table('booking_drafts')->where('client_id', 4)->count());
    }

    public function test_only_staff_who_may_book_use_the_desk_and_a_walk_in_is_not_added_twice(): void
    {
        $this->actingAs($this->staffMember('Accountant'));
        $this->get('/admin/book')->assertForbidden();
        $this->addVisit()->assertForbidden();
        $this->getJson('/api/staff-booking/drafts')->assertForbidden();
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2])->assertForbidden();
        $this->postJson('/api/staff-booking/clients', ['name' => 'Zara New', 'phone' => '416 555 7788'])->assertForbidden();

        $this->actingAs($this->owner());
        $this->addVisit(['client_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $this->postJson(self::CART, ['type' => 'product', 'id' => 1])->assertUnprocessable()->assertJsonValidationErrors('client_id');

        $new = $this->postJson('/api/staff-booking/clients', ['name' => 'Zara New', 'phone' => '416 555 7788'])->assertOk()->assertJsonPath('existing', false)->json('id');
        $this->assertSame(['Zara New', '416 555 7788', 'active'], array_values((array) DB::table('clients')->where('id', $new)->first(['name', 'phone', 'status'])));
        $this->postJson('/api/staff-booking/clients', ['name' => 'zara other', 'phone' => '(416) 555-7788'])->assertOk()->assertJsonPath('existing', true)->assertJsonPath('id', $new);
        $this->postJson('/api/staff-booking/clients', ['name' => 'Someone Else', 'phone' => '416 555 0000', 'email' => 'SAMPLE2@example.test'])->assertOk()->assertJsonPath('existing', true)->assertJsonPath('id', 2);
        $this->postJson('/api/staff-booking/clients', ['name' => 'No Phone'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->addVisit(['client_id' => $new])->assertOk();

        $found = fn (string $search): array => array_column($this->getJson('/api/staff-booking/clients?search='.urlencode($search))->assertOk()->json(), 'id');
        $this->assertSame([2], $found('olivia'));
        $this->assertSame([2], $found('4165550101'));
        $this->assertSame([$new], $found('zara'));
        $this->assertSame([], $found('nobody-by-this-name'));
        $this->assertContains(2, array_column($this->getJson('/api/staff-booking/clients?search=zara&keep=2')->assertOk()->json(), 'id'));
    }

    public function test_staff_take_an_amount_or_a_percent_off_and_tax_is_counted_after_it(): void
    {
        $this->actingAs($this->owner());
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 10])->assertUnprocessable()->assertJsonPath('errors.discount.0', 'Add something to the booking first.');
        $this->addVisit()->assertOk()->assertJsonPath('cart.discount', null)->assertJsonPath('cart.discount_input', ['type' => 'amount', 'value' => '']);
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk()->assertJsonPath('cart.subtotal', '$220')->assertJsonPath('cart.total', '$248.60');

        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 20])->assertOk()->assertJsonPath('message', 'Discount saved.')
            ->assertJsonPath('cart.discount', '$20')->assertJsonPath('cart.discount_cents', 2000)->assertJsonPath('cart.discount_label', 'Discount')
            ->assertJsonPath('cart.tax', '$26')->assertJsonPath('cart.total', '$226')->assertJsonPath('cart.discount_input', ['type' => 'amount', 'value' => '20']);
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'percent', 'discount_value' => 12.5])->assertOk()
            ->assertJsonPath('cart.discount', '$27.50')->assertJsonPath('cart.discount_label', 'Discount (12.5%)')
            ->assertJsonPath('cart.tax', '$25.03')->assertJsonPath('cart.total', '$217.53')->assertJsonPath('cart.discount_input', ['type' => 'percent', 'value' => '12.5']);
        $this->get('/admin/book?client=2')->assertOk()->assertSee('Discount (12.5%)')->assertSee('$217.53');

        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'percent', 'discount_value' => 101])->assertUnprocessable()->assertJsonPath('errors.discount.0', 'A discount cannot be more than 100%.');
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 500])->assertUnprocessable()->assertJsonPath('errors.discount.0', 'The discount cannot be more than the subtotal of $220.');
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 'ten'])->assertUnprocessable()->assertJsonPath('errors.discount_value.0', 'Type the discount as a number, like 10 or 12.50.');
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'half', 'discount_value' => 5])->assertUnprocessable()->assertJsonPath('errors.discount_type.0', 'Choose a discount in dollars or in percent.');
        $this->assertSame(['percent', 1250], array_values((array) DB::table('booking_drafts')->where('client_id', 2)->first(['discount_type', 'discount_value'])), 'A refused discount leaves the one before it.');

        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 100, 'recipient_name' => 'Mia Friend'])->assertOk()->assertJsonPath('cart.subtotal', '$320');
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 20])->assertOk()
            ->assertJsonPath('cart.tax', '$26')->assertJsonPath('cart.total', '$326');
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => null])->assertOk()
            ->assertJsonPath('cart.discount', null)->assertJsonPath('cart.total', '$348.60')->assertJsonPath('cart.discount_input', ['type' => 'amount', 'value' => '']);
        $this->assertNull(DB::table('booking_drafts')->where('client_id', 2)->value('discount_type'));

        $this->actingAs($this->staffMember('Accountant'));
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 5])->assertForbidden();
    }

    public function test_the_order_keeps_the_discount_and_its_invoice_comes_to_the_same_total(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit(['staff_id' => 1])->assertOk();
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk();

        $done = $this->postJson('/api/staff-booking/confirm', ['client_id' => 2, 'discount_type' => 'percent', 'discount_value' => 10])->assertOk()->json('redirect');
        $order = DB::table('orders')->sole();
        $this->assertSame([22000, 2200, '10.00', 2574, 22374], [$order->subtotal_cents, $order->discount_cents, $order->discount_percent, $order->tax_cents, $order->total_cents]);
        $this->assertSame(0, DB::table('booking_drafts')->count());
        $this->get($done)->assertOk()->assertSee('Discount (10%)')->assertSee('$223.74');
        $this->getJson('/api/orders/'.$order->id)->assertOk()->assertJsonPath('data.discount_cents', 2200)->assertJsonPath('data.total_cents', 22374);

        $invoiceId = $this->postJson('/api/orders/'.$order->id.'/invoice')->assertOk()->json('invoice_id');
        $invoice = DB::table('invoices')->where('id', $invoiceId)->sole();
        $this->assertSame([22000, 2200, 2574, 22374], [$invoice->subtotal_cents, $invoice->discount_cents, $invoice->tax_cents, $invoice->total_cents]);
        $this->get('/api/billing/invoices/'.$invoiceId.'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->addVisit(['client_id' => 3, 'starts_at' => '2026-11-03T16:00'])->assertOk();
        $this->postJson(self::DISCOUNT, ['client_id' => 3, 'discount_type' => 'amount', 'discount_value' => 15.5])->assertOk();
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 3])->assertOk();
        $second = DB::table('orders')->where('client_id', 3)->sole();
        $this->assertSame([18500, 1550, null, 2204, 19154], [$second->subtotal_cents, $second->discount_cents, $second->discount_percent, $second->tax_cents, $second->total_cents]);
        $this->assertSame($second->total_cents, DB::table('invoices')->where('id', $this->postJson('/api/orders/'.$second->id.'/invoice')->assertOk()->json('invoice_id'))->value('total_cents'));

        $account = DB::table('customer_accounts')->insertGetId(['organization_id' => 1, 'name' => 'Olivia Chen', 'email' => 'sample2@example.test', 'password' => bcrypt('Olivia-Desk-2026'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('clients')->where('id', 2)->update(['customer_account_id' => $account]);
        $this->actingAs(CustomerAccount::findOrFail($account), 'customer')->get('/account/orders/'.$order->id)->assertOk()->assertSeeInOrder(['Subtotal', 'Discount (10%)', '22', 'Total']);
    }

    public function test_a_discount_bigger_than_what_is_left_stops_the_booking_and_an_emptied_draft_loses_it(): void
    {
        $this->actingAs($this->owner());
        $this->addVisit()->assertOk();
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk();
        $this->postJson(self::DISCOUNT, ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 190])->assertOk()->assertJsonPath('cart.total', '$33.90')->assertJsonPath('cart.discount_note', null);

        [$visit, $product] = array_column($this->draft(2), 'key');
        $this->deleteJson(self::CART.'/'.$visit.'?client_id=2')->assertOk()->assertJsonPath('cart.subtotal', '$35')->assertJsonPath('cart.discount', '$35')->assertJsonPath('cart.total', '$0')
            ->assertJsonPath('cart.discount_note', 'This discount is more than the subtotal now. Lower it before you confirm.');
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2])->assertUnprocessable()->assertJsonPath('errors.discount.0', 'The discount is more than the subtotal of this booking. Lower it or take it off.');
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2, 'discount_type' => 'amount', 'discount_value' => 190])->assertUnprocessable()->assertJsonPath('errors.discount.0', 'The discount cannot be more than the subtotal of $35.');
        $this->assertSame(0, DB::table('orders')->count());

        $this->deleteJson(self::CART.'/'.$product.'?client_id=2')->assertOk()->assertJsonPath('cart.count', 0);
        $this->postJson(self::CART, ['client_id' => 2, 'type' => 'product', 'id' => 1])->assertOk()->assertJsonPath('cart.discount', null)->assertJsonPath('cart.total', '$39.55');
        $this->postJson('/api/staff-booking/confirm', ['client_id' => 2])->assertOk();
        $this->assertSame([3500, 0, 3955], array_values((array) DB::table('orders')->sole(['subtotal_cents', 'discount_cents', 'total_cents'])));
    }
}
