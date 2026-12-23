<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BranchProvisioner;
use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebsitePagesTest extends TestCase
{
    use DatabaseTruncation;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 30)->setTime(9, 0));
        $this->seed(ClinicSeeder::class);
        $this->branch = app(BranchProvisioner::class)->create(1, ['name' => 'Downtown', 'slug' => 'aroma-downtown', 'location' => 'Downtown Toronto', 'currency' => 'CAD', 'timezone' => 'America/Toronto']);
        $this->artisan('clinic:load-price-list', ['branch' => 'aroma-downtown'])->assertSuccessful();
        DB::table('services')->where('branch_id', '!=', $this->branch)->update(['online_booking' => false]);
    }

    private function serviceId(string $name): int
    {
        return (int) DB::table('services')->where('branch_id', $this->branch)->where('name', $name)->value('id');
    }

    public function test_every_site_page_opens_and_shows_the_live_menu(): void
    {
        $book = url('/book/aroma-downtown');

        $this->get('/book')->assertRedirect($book);
        $this->get('/')->assertOk()
            ->assertSee('Laser Hair Removal')->assertSee('Add to cart')
            ->assertSee($book.'#category=Laser%20Hair%20Removal', false)
            ->assertSee(url('/about'), false)->assertSee(url('/treatments'), false)->assertSee(url('/contact'), false)
            ->assertSee('Cart, 0 items')
            ->assertSeeInOrder(['site/css/bootstrap.min.css', 'site/css/aroma-links.css', 'site/css/style.css'], false);
        $this->get('/treatments')->assertOk()
            ->assertSee('Laser Hair Removal – Face')->assertSee('$70')
            ->assertSee($book.'#service='.$this->serviceId('Laser Hair Removal – Face'), false)
            ->assertSee('id="packages"', false);
        $this->get('/about')->assertOk()->assertSee('Our story');
        $this->get('/contact')->assertOk()->assertSee('Send us a message');
        $product = DB::table('products')->where('status', 'active')->where('online_sale', true)->where('stock', '>', 0)->orderBy('name')->value('name');
        $this->get('/shop')->assertOk()->assertSee($product)->assertSee('Add to cart');
    }

    public function test_a_package_added_from_the_site_lands_in_the_location_cart(): void
    {
        $package = (int) DB::table('packages')->where('branch_id', $this->branch)->where('status', 'active')->where('online_sale', true)->value('id');

        $this->postJson('/book/aroma-downtown/cart', ['type' => 'package', 'id' => $package])->assertOk()->assertJsonPath('count', 1);

        $this->get('/')->assertOk()->assertSee('Cart, 1 item')->assertSee(url('/book/aroma-downtown/cart'), false);
        $this->get('/book/aroma-downtown/cart')->assertOk()->assertSee(DB::table('packages')->where('id', $package)->value('name'));
    }

    public function test_the_booking_cart_account_and_policy_pages_carry_the_site_header_and_footer(): void
    {
        $package = (int) DB::table('packages')->where('branch_id', $this->branch)->where('status', 'active')->where('online_sale', true)->value('id');
        $this->postJson('/book/aroma-downtown/cart', ['type' => 'package', 'id' => $package])->assertOk();
        config(['clinic.modules.website_pages.hidden' => false]);
        DB::table('website_pages')->insert([
            'branch_id' => $this->branch, 'title' => 'Cancellation policy', 'slug' => 'cancellation-policy', 'content' => 'Tell us a day ahead.',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $policy = url('/page/aroma-downtown/cancellation-policy');

        foreach (['/book/aroma-downtown', '/book/aroma-downtown/cart', '/account/login?branch=aroma-downtown', '/page/aroma-downtown/cancellation-policy'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('class="site-header"', false)->assertSee('class="site-foot"', false)
                ->assertSee('site/css/aroma-chrome.css', false)->assertSee('site/js/aroma-chrome.js', false)
                ->assertSee(url('/about'), false)->assertSee(url('/treatments'), false)->assertSee(url('/contact'), false)
                ->assertSee('Cart, 1 item')->assertSee(url('/book/aroma-downtown/cart'), false)
                ->assertSee(url('/account/login?branch=aroma-downtown'), false)
                ->assertSee('Visit us')->assertSee($policy, false);
        }
        $this->get('/')->assertOk()->assertSee('class="site-foot"', false)->assertSee('site/css/aroma-chrome.css', false)->assertSee($policy, false);
    }

    public function test_the_site_follows_the_details_and_booking_address_the_owner_saves(): void
    {
        $this->actingAs(User::where('is_org_owner', true)->firstOrFail());
        $this->postJson('/api/branch-selection', ['branch_id' => $this->branch])->assertOk();
        $settings = $this->getJson('/api/settings')->assertOk()->json();
        $this->putJson('/api/settings', array_replace($settings, [
            'clinic_name' => 'Glow Clinic', 'phone' => '+1 (416) 555-0188',
            'address_line' => '25 King St W', 'city_line' => 'Toronto, ON M5H 1A1',
        ]))->assertOk();
        $this->putJson('/api/organization/branches/'.$this->branch, [
            'name' => 'King West', 'slug' => 'king-west', 'location' => 'Downtown Toronto',
            'currency' => 'CAD', 'timezone' => 'America/Toronto', 'active' => true,
        ])->assertOk();

        $this->get('/')->assertOk()
            ->assertSee('Glow Clinic home')->assertSee('+1 (416) 555-0188')
            ->assertSee('25 King St W · Toronto, ON M5H 1A1')
            ->assertSee(url('/book/king-west'), false)->assertDontSee('aroma-downtown');
        $this->get('/book/king-west')->assertOk()->assertSee('King West');
        $this->get('/book/aroma-downtown')->assertNotFound();
    }

    public function test_without_online_treatments_the_site_says_booking_opens_soon(): void
    {
        DB::table('services')->update(['online_booking' => false]);

        $this->get('/')->assertOk()->assertSee('Online booking opens soon')->assertDontSee('Add to cart');
        $this->get('/treatments')->assertOk();
        $this->get('/about')->assertOk();
        $this->get('/contact')->assertOk();

        DB::table('products')->update(['online_sale' => false]);
        $this->get('/shop')->assertOk()->assertSee('Our online shop is being stocked.');
    }
}
