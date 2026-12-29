<?php

namespace Tests\Feature;

use App\Models\CustomerAccount;
use App\Services\BranchProvisioner;
use App\Services\SiteCatalog;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Only booking is public while the website's own pages are closed, which is how a clinic starts: they open
 * with CLINIC_WEBSITE=true. The other tests run with the website open; these close it.
 */
class WebsiteClosedTest extends TestCase
{
    use DatabaseTruncation;

    private const CLOSED_PAGES = ['/', '/about', '/treatments', '/shop', '/contact'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ClinicSeeder::class);
        config(['clinic.website' => false]);
    }

    public function test_the_websites_own_pages_lead_to_the_booking_page(): void
    {
        $book = url('/book/aroma-north-york');

        foreach (self::CLOSED_PAGES as $page) {
            $this->get($page)->assertRedirect($book);
        }
        $this->get('/book')->assertRedirect($book);
        $this->get('/book/aroma-north-york')->assertOk();

        $this->post('/contact', ['name' => 'Made Up', 'email' => 'made.up@example.test', 'message' => 'Is anyone there?'])->assertNotFound();
        $this->assertSame(0, DB::table('website_messages')->count());
    }

    public function test_the_booking_cart_account_and_policy_pages_show_no_way_to_the_closed_pages(): void
    {
        config(['clinic.modules.website_pages.hidden' => false]);
        $pages = ['/book/aroma-north-york', '/book/aroma-north-york/cart', '/account/login', '/account/login?branch=aroma-north-york', '/account/register', '/account/forgot', '/page/aroma-north-york/our-care'];

        foreach ($pages as $page) {
            $response = $this->get($page)->assertOk()->assertSee('Cart, 0 items')->assertSee('Sign in')->assertSee(url('/page/aroma-north-york/our-care'), false);
            $this->assertOnlyBookingIsOffered($response, url('/book/aroma-north-york'));
        }
    }

    public function test_a_signed_in_client_sees_no_way_to_the_closed_pages(): void
    {
        $account = DB::table('customer_accounts')->insertGetId(['organization_id' => 1, 'name' => 'Made Up', 'email' => 'made.up@example.test', 'password' => bcrypt('Made-Up-Desk-2026'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs(CustomerAccount::findOrFail($account), 'customer')->get('/account')->assertOk()->assertSee('My account');
        $this->assertOnlyBookingIsOffered($response, url('/book/aroma-north-york'));
    }

    public function test_opening_the_website_brings_the_menu_and_the_pages_back(): void
    {
        config(['clinic.website' => true]);

        $this->get('/')->assertOk()->assertSee('Aroma Med Spa home');
        $this->get('/book/aroma-north-york')->assertOk()
            ->assertSee('class="site-header"', false)->assertSee('class="footer-main"', false)
            ->assertSee('id="navigation"', false)->assertSee('menu-toggle', false)->assertSee('<h3>Explore</h3>', false)
            ->assertSee('class="wordmark" href="'.url('/').'"', false)
            ->assertSee('href="'.url('/about').'"', false)->assertSee('href="'.url('/contact').'"', false);
    }

    public function test_with_several_locations_a_closed_website_sends_visitors_to_the_main_one(): void
    {
        $second = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Downtown Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown'])->assertSuccessful();
        $this->assertSame([1, $second], app(SiteCatalog::class)->locations()->pluck('id')->all());

        $this->get('/')->assertRedirect(url('/book/aroma-north-york'));
        $this->get('/book')->assertRedirect(url('/book/aroma-north-york'));
        $this->assertOnlyBookingIsOffered($this->get('/account/login')->assertOk()->assertSee(url('/book/aroma-north-york/cart'), false), url('/book/aroma-north-york'));
        $this->assertOnlyBookingIsOffered($this->get('/book/aroma-downtown')->assertOk(), url('/book/aroma-downtown'));
    }

    public function test_a_closed_website_has_nothing_to_show_before_a_location_exists(): void
    {
        DB::table('branches')->update(['active' => false]);

        $this->get('/')->assertNotFound();
        $this->get('/book')->assertRedirect(url('/').'/#locations');
        $this->get('/account/login')->assertOk()->assertDontSee('id="navigation"', false)->assertDontSee('<h3>Explore</h3>', false);
    }

    /**
     * The page keeps the header and the footer, with the logo and "Book now" leading to the booking page,
     * and has neither the menu, nor the "Explore" list, nor any other link to one of the closed pages.
     */
    private function assertOnlyBookingIsOffered(TestResponse $response, string $bookUrl): void
    {
        $response->assertSee('class="site-header site-header--booking"', false)->assertSee('class="footer-main footer-main--booking"', false)
            ->assertSee('class="wordmark" href="'.$bookUrl.'"', false)->assertSee('Aroma Med Spa booking')
            ->assertSee('class="thm-btn nav-cta" href="'.$bookUrl.'"', false)->assertSee('Visit us')->assertSee('Book a visit')
            ->assertDontSee('id="navigation"', false)->assertDontSee('menu-toggle', false)->assertDontSee('<h3>Explore</h3>', false)
            ->assertDontSee('/#locations', false)->assertDontSee('href="/"', false);

        foreach (self::CLOSED_PAGES as $closed) {
            $response->assertDontSee('href="'.url($closed).'"', false)->assertDontSee('href="'.url($closed).'#', false);
        }
    }
}
