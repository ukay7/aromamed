<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchProvisioner;
use App\Services\ClinicBrand;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The parts of the website the clinic runs from its workspace: contact messages, questions and answers,
 * the About page, opening hours and the map link, and the one-page booking box with its cart.
 */
class WebsiteContentTest extends TestCase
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
        return User::where('is_org_owner', true)->firstOrFail();
    }

    /** @param  array<string, mixed>  $changes */
    private function saveSettings(array $changes): \Illuminate\Testing\TestResponse
    {
        return $this->putJson('/api/settings', array_replace($this->getJson('/api/settings')->assertOk()->json(), $changes));
    }

    public function test_a_contact_message_lands_in_the_workspace_and_staff_answer_and_delete_it(): void
    {
        $this->postJson('/contact', ['name' => 'Sara Visitor', 'message' => 'Do you treat sensitive skin?'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Add an email or a phone number so we can answer you.');
        $this->postJson('/contact', ['name' => 'Robot', 'email' => 'robot@example.test', 'message' => 'Buy now', 'website' => 'https://spam.example'])->assertOk();
        $this->assertSame(0, DB::table('website_messages')->count(), 'A filled hidden box is a robot, so nothing is saved.');

        $this->postJson('/contact', ['name' => 'Sara Visitor', 'phone' => '4165550177', 'topic' => 'HydraFacial', 'message' => 'Do you treat sensitive skin?'])
            ->assertOk()->assertJsonPath('message', 'Thank you. Your message is with our team, and we will get back to you soon.');
        $this->post('/contact', ['name' => 'Omar Visitor', 'email' => 'omar@example.test', 'message' => 'Is parking free?'])
            ->assertRedirect(url('/contact').'#message')->assertSessionHas('contact_sent');
        $this->assertDatabaseHas('website_messages', ['branch_id' => 1, 'name' => 'Sara Visitor', 'phone' => '4165550177', 'email' => null, 'topic' => 'HydraFacial', 'status' => 'new']);

        $this->getJson('/api/modules/website_messages')->assertUnauthorized();
        $this->actingAs($this->owner());
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('new_messages', 2);
        $rows = collect($this->getJson('/api/modules/website_messages')->assertOk()->json('rows'));
        $this->assertSame(['Omar Visitor', 'Sara Visitor'], $rows->pluck('name')->all(), 'The newest message is first.');
        $sara = $rows->firstWhere('name', 'Sara Visitor');
        $this->assertSame('Oct 30, 2026 · 5:00 AM', $sara['created_at_label'], 'Received at 9:00 UTC, shown in the clinic’s own time.');

        $this->putJson('/api/modules/website_messages/'.$sara['id'], ['status' => 'answered', 'notes' => 'Called back, booked a consultation.'] + $sara)->assertOk();
        $this->assertDatabaseHas('website_messages', ['id' => $sara['id'], 'status' => 'answered', 'notes' => 'Called back, booked a consultation.', 'message' => 'Do you treat sensitive skin?']);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('new_messages', 1);

        $this->getJson('/api/modules/website_messages/'.$sara['id'].'/deletion')->assertOk()->assertJsonPath('name', 'Sara Visitor’s message')->assertJsonPath('in_use', []);
        $this->deleteJson('/api/modules/website_messages/'.$sara['id'])->assertOk()->assertJsonPath('message', 'Sara Visitor’s message deleted.');
        $this->assertDatabaseMissing('website_messages', ['id' => $sara['id']]);
    }

    public function test_the_reception_desk_reads_messages_and_other_roles_do_not(): void
    {
        DB::table('website_messages')->insert(['branch_id' => 1, 'name' => 'Sara Visitor', 'email' => 'sara@example.test', 'message' => 'Hello', 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);
        $member = fn (string $role): User => User::forceCreate([
            'name' => $role.' Member', 'email' => strtolower($role).'@example.test', 'password' => bcrypt('a-long-test-password'), 'active' => true,
            'organization_id' => 1, 'role_id' => DB::table('roles')->where('branch_id', 1)->where('name', $role)->value('id'),
        ]);
        foreach (['Receptionist' => 200, 'Doctor' => 403] as $role => $status) {
            $user = $member($role);
            DB::table('branch_user')->insert(['branch_id' => 1, 'user_id' => $user->id, 'role_id' => $user->role_id, 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($user);
            $this->postJson('/api/branch-selection', ['branch_id' => 1]);
            $this->getJson('/api/modules/website_messages')->assertStatus($status);
        }
    }

    public function test_the_questions_on_the_website_are_the_ones_in_website_faqs(): void
    {
        $this->assertSame(count(config('site_content.faqs')), DB::table('website_faqs')->where('branch_id', 1)->count(), 'A new clinic starts with the starting questions.');
        $this->get('/contact')->assertOk()->assertSee('How do I book?')->assertSee('at least 12 hours of notice')->assertSee('call +1 (416) 555-0100.');

        $this->actingAs($this->owner());
        $parking = ['question' => 'Is parking free?', 'answer' => 'Yes. Call {phone} if the lot is full.', 'sort_order' => 5, 'status' => 'active'];
        $id = $this->postJson('/api/modules/website_faqs', $parking)->assertOk()->json('id');
        $this->assertSame('Is parking free?', $this->getJson('/api/modules/website_faqs')->assertOk()->json('rows.0.question'), 'Questions are listed in the order the website shows them.');
        $this->get('/contact')->assertOk()->assertSeeInOrder(['Is parking free?', 'How do I book?'])->assertSee('Yes. Call +1 (416) 555-0100 if the lot is full.');

        $this->putJson('/api/modules/website_faqs/'.$id, ['status' => 'inactive'] + $parking)->assertOk();
        $this->get('/contact')->assertOk()->assertDontSee('Is parking free?')->assertSee('How do I book?');

        $this->getJson('/api/modules/website_faqs/'.$id.'/deletion')->assertOk()->assertJsonPath('name', '“Is parking free?”');
        $this->deleteJson('/api/modules/website_faqs/'.$id)->assertOk();
        $this->assertDatabaseMissing('website_faqs', ['id' => $id]);

        DB::table('settings')->where('branch_id', 1)->where('key', 'booking_notice_hours')->update(['value' => '0']);
        $this->get('/contact')->assertOk()->assertDontSee('How far ahead should I book?')->assertSee('How do I book?');
    }

    public function test_the_about_page_opening_hours_and_map_link_follow_clinic_settings(): void
    {
        $this->get('/about')->assertOk()->assertSee('Dedicated to healthy, confident skin')->assertSee('Three promises to every client');
        $this->get('/contact')->assertOk()->assertSee('Monday – Saturday')->assertSee('9:00 AM – 7:00 PM')
            ->assertSee('https://www.google.com/maps/search/?api=1&query='.rawurlencode(implode(', ', ClinicBrand::card(1)['address'])));

        $this->actingAs($this->owner());
        $this->postJson('/api/branch-selection', ['branch_id' => 1])->assertOk();
        $this->assertSame('Dedicated to healthy, confident skin', $this->getJson('/api/settings')->assertOk()->json('about_title'), 'The form starts with the text the website shows.');
        $this->saveSettings(['map_link' => 'maps.app.goo.gl/AromaTest'])->assertStatus(422)->assertJsonValidationErrors('map_link');
        $this->saveSettings([
            'address_line' => '25 King St W', 'city_line' => 'Toronto, ON M5H 1A1',
            'about_title' => 'Care that listens first', 'about_points' => "Open late on Fridays\nFree skin review",
            'about_promises' => 'Clear prices: Every price is shown before you book.',
            'opening_hours' => "Monday – Friday: 10:00 AM – 6:00 PM\nSaturday: By appointment\nSunday: Closed",
        ])->assertOk();

        $this->get('/about')->assertOk()
            ->assertSee('Care that listens first')->assertDontSee('Dedicated to healthy, confident skin')
            ->assertSee('Open late on Fridays')->assertSee('Free skin review')
            ->assertSee('Clear prices')->assertSee('Every price is shown before you book.')
            ->assertSee('Matched with the right practitioner');
        $this->get('/contact')->assertOk()
            ->assertSee('Monday – Friday')->assertSee('10:00 AM – 6:00 PM')->assertSee('By appointment')->assertDontSee('9:00 AM – 7:00 PM')
            ->assertSee('https://www.google.com/maps/search/?api=1&query='.rawurlencode('25 King St W, Toronto, ON M5H 1A1'));

        $this->saveSettings(['map_link' => 'https://maps.app.goo.gl/AromaTest', 'opening_hours' => '', 'about_title' => ''])->assertOk();
        $this->get('/contact')->assertOk()->assertSee('href="https://maps.app.goo.gl/AromaTest"', false)->assertSee('9:00 AM – 7:00 PM');
        $this->get('/about')->assertOk()->assertSee('Dedicated to healthy, confident skin');
    }

    public function test_the_short_book_link_opens_the_one_booking_page(): void
    {
        $this->get('/book')->assertRedirect(url(self::SHOP));

        $second = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Downtown Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown'])->assertSuccessful();
        $this->assertTrue(DB::table('services')->where('branch_id', $second)->where('online_booking', true)->exists());
        $this->get('/book')->assertRedirect(url('/').'/#locations');
    }

    public function test_adding_a_branch_is_switched_off_in_the_workspace_and_the_branch_stays_editable(): void
    {
        $this->actingAs($this->owner());
        $this->getJson('/api/bootstrap')->assertOk()->assertJsonPath('features.add_branches', false);
        $this->putJson('/api/organization/branches/1', ['name' => 'Toronto', 'slug' => 'aroma-toronto', 'location' => 'Toronto, Ontario', 'currency' => 'CAD', 'timezone' => 'America/Toronto', 'active' => true])->assertOk();
        $this->get('/book')->assertRedirect(url('/book/aroma-toronto'));

        config(['clinic.add_branches' => true]);
        $this->getJson('/api/bootstrap')->assertOk()->assertJsonPath('features.add_branches', true);
    }

    public function test_the_booking_page_is_one_box_with_a_tab_for_each_kind_of_purchase(): void
    {
        $page = $this->get(self::SHOP)->assertOk()
            ->assertSee('data-tab="visit" data-category="Skin &amp; aesthetics"', false)->assertSee('data-category="Spa &amp; wellness"', false)
            ->assertSee('data-tab="packages"', false)->assertSee('data-tab="products"', false)->assertSee('data-tab="gift"', false)
            ->assertSee('Choose a treatment…')->assertSee('title="HydraFacial"', false)->assertSee('HydraFacial · 60 min · $185')
            ->assertSee('The Skin Ritual · 6 visits')->assertSee('<b>$165</b> per visit', false)->assertSee('Save $120')
            ->assertSee('Gentle Cleanser')
            ->assertSee('Your cart')->assertSee('Nothing here yet.')
            ->assertSee('js/book-one.js', false)->assertSee('js/searchable-select.js', false)->assertDontSee('customer-booking.js', false);
        $this->assertSame(1, substr_count($page->getContent(), 'name="service_id"'), 'One searchable list holds every treatment.');
        $this->assertDoesNotMatchRegularExpression('/data-cart-empty\s+hidden/', $page->getContent(), 'An empty cart says so.');

        DB::table('products')->update(['online_sale' => false]);
        DB::table('packages')->update(['online_sale' => false]);
        $this->get(self::SHOP)->assertOk()->assertDontSee('data-tab="packages"', false)->assertDontSee('data-tab="products"', false)->assertSee('data-tab="gift"', false);
    }

    public function test_each_thing_added_on_the_booking_page_comes_back_as_the_cart_to_show(): void
    {
        $visit = ['type' => 'service', 'service_id' => 1, 'starts_at' => '2026-10-31T16:00', 'for' => 'me', 'name' => 'Sara Client', 'email' => 'sara@example.test', 'phone' => '4165550199', 'acknowledged' => 1];
        $this->postJson(self::SHOP.'/cart', ['starts_at' => '2026-10-30T10:00'] + $visit)->assertStatus(422)->assertJsonValidationErrors('starts_at');

        $added = $this->postJson(self::SHOP.'/cart', $visit)->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('cart.count', 1)
            ->assertJsonPath('cart.lines.0.type', 'service')->assertJsonPath('cart.lines.0.name', 'HydraFacial')
            ->assertJsonPath('cart.lines.0.detail', 'Sat, Oct 31 · 4:00 PM')->assertJsonPath('cart.lines.0.for', 'For you')->assertJsonPath('cart.lines.0.price', '$185')
            ->assertJsonPath('cart.subtotal', '$185')->assertJsonPath('cart.tax_label', 'Tax (13%)')->assertJsonPath('cart.tax', '$24.05')->assertJsonPath('cart.total', '$209.05');
        $this->postJson(self::SHOP.'/cart', ['service_id' => 8, 'package_id' => 2, 'starts_at' => '2026-10-31T11:00', 'for' => 'other', 'name' => 'Omar Guest', 'email' => '', 'phone' => '4165550142'] + $visit)->assertOk()
            ->assertJsonPath('cart.count', 2)->assertJsonPath('cart.lines.1.name', 'Facial Refresh · 3 visits')
            ->assertJsonPath('cart.lines.1.detail', 'First of 3 sessions: Sat, Oct 31 · 11:00 AM')->assertJsonPath('cart.lines.1.for', 'For Omar Guest');
        $this->postJson(self::SHOP.'/cart', ['type' => 'gift_card', 'gift_kind' => 'amount', 'gift_amount' => 150, 'recipient_name' => 'Mia Friend'])->assertOk()
            ->assertJsonPath('cart.count', 3)->assertJsonPath('cart.lines.2.name', 'Gift card · $150')->assertJsonPath('cart.lines.2.price', '$150');
        $this->postJson(self::SHOP.'/cart', ['type' => 'gift_card', 'gift_kind' => 'package', 'gift_package_id' => 1, 'recipient_name' => 'Ayesha Friend'])->assertOk()
            ->assertJsonPath('cart.count', 4)->assertJsonPath('cart.lines.3.name', 'Gift card · The Skin Ritual · 6 visits');

        $page = $this->get(self::SHOP)->assertOk()
            ->assertSee('Sat, Oct 31 · 4:00 PM')->assertSee('For you')->assertSee('For Omar Guest')->assertSee('Gift card · $150')
            ->assertSee('4 items')->assertSee('Same as before:')->assertSee('Omar Guest');
        $this->assertMatchesRegularExpression('/data-cart-empty\s+hidden/', $page->getContent(), 'The empty note is hidden once the cart has lines.');
        $this->assertNotContains('16:00', $this->getJson(self::SHOP.'/slots?service_id=1&date=2026-10-31')->assertOk()->json('days.0.slots'), 'A time in the cart is held.');

        $this->deleteJson(self::SHOP.'/cart/'.$added->json('cart.lines.0.key'))->assertOk()
            ->assertJsonPath('count', 3)->assertJsonPath('cart.count', 3)->assertJsonPath('cart.lines.0.name', 'Facial Refresh · 3 visits');
        $this->assertContains('16:00', $this->getJson(self::SHOP.'/slots?service_id=1&date=2026-10-31')->assertOk()->json('days.0.slots'), 'Removing the visit frees its time.');
    }
}
