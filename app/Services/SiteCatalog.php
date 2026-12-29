<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the public website pages show, read across the open locations: the treatments someone can do,
 * the packages and products sold online, the clinic's contact card, colors and opening hours, and where
 * the cart and the booking buttons lead. Booking itself happens on each location's booking page.
 */
final class SiteCatalog
{
    /** Photos from the clinic's own website, used for the page banners and galleries. */
    public const PHOTOS = [
        'hero' => 'site/images/aroma/hero-video-poster.jpg',
        'laser-face' => 'site/images/aroma/photo-13.jpg',
        'laser-legs' => 'site/images/aroma/photo-4.jpg',
        'legs' => 'site/images/aroma/photo-0.jpg',
        'legs-dark' => 'site/images/aroma/photo-12.jpg',
        'facial' => 'site/images/aroma/photo-14.jpg',
        'skin' => 'site/images/aroma/photo-16.jpg',
        'portrait' => 'site/images/aroma/photo-1.png',
        'cosmelan' => 'site/images/aroma/photo-2.png',
        'before-after' => 'site/images/aroma/photo-3.jpg',
        'body' => 'site/images/aroma/photo-11.jpg',
        'body-care' => 'site/images/aroma/photo-5.jpg',
        'calm' => 'site/images/aroma/photo-15.jpg',
        'roller' => 'site/images/aroma/photo-9.jpg',
        'roses' => 'site/images/aroma/photo-19.jpg',
        'masks' => 'site/images/aroma/photo-10.jpg',
        'logo' => 'site/images/aroma/photo-7.png',
    ];

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * Every treatment clients can book online at an open location, with its picture and booking link.
     *
     * @return Collection<int, object>
     */
    public function services(): Collection
    {
        return $this->memo['services'] ??= DB::table('services')->join('branches', 'branches.id', '=', 'services.branch_id')
            ->leftJoin('service_categories', 'service_categories.id', '=', 'services.category_id')
            ->where('branches.active', true)->where('services.status', 'active')->where('services.online_booking', true)
            ->whereExists(fn (Builder $query) => $this->someoneDoes($query))
            ->orderBy('branches.id')->orderBy('services.id')
            ->get([
                'services.id', 'services.name', 'services.description', 'services.price_cents', 'services.duration', 'services.image_path',
                'services.branch_id', 'branches.slug as branch_slug', 'branches.name as branch_name',
                'service_categories.name as category', 'service_categories.description as category_description', 'service_categories.image_path as category_image',
            ])
            ->map(function (object $service): object {
                $service->category = $service->category ?: 'Treatments';
                $service->image = BookingImagery::url(BookingImagery::forService($service->name, $service->category, $service->image_path, $service->category_image));
                $service->book_url = url('/book/'.$service->branch_slug).'#service='.$service->id;
                $service->short_name = trim((string) preg_replace('/^'.preg_quote($service->category, '/').'\s*[–-]\s*/u', '', $service->name)) ?: $service->name;

                return $service;
            });
    }

    /**
     * The menu by category: how many treatments, the lowest price, a few examples and a picture.
     *
     * @return Collection<int, object>
     */
    public function categories(): Collection
    {
        return $this->memo['categories'] ??= $this->services()->groupBy('category')
            ->map(function (Collection $group, string $name): object {
                $first = $group->first();

                return (object) [
                    'name' => $name,
                    'description' => $group->pluck('category_description')->filter()->first(),
                    'count' => $group->pluck('name')->unique()->count(),
                    'from_cents' => (int) $group->min('price_cents'),
                    'examples' => $group->sortByDesc('price_cents')->pluck('short_name')->unique()->take(4)->values()->all(),
                    'image' => $first->image,
                    'book_url' => url('/book/'.$first->branch_slug).'#category='.rawurlencode($name),
                    'slug' => Str::slug($name),
                ];
            })->sortByDesc('count')->values();
    }

    /**
     * Packages sold online for those treatments, with what they save against single visits.
     *
     * @return Collection<int, object>
     */
    public function packages(): Collection
    {
        return $this->memo['packages'] ??= DB::table('packages')->join('services', 'services.id', '=', 'packages.service_id')
            ->join('branches', 'branches.id', '=', 'packages.branch_id')
            ->whereIn('packages.service_id', $this->services()->pluck('id'))->where('packages.status', 'active')->where('packages.online_sale', true)
            ->orderBy('packages.id')
            ->get(['packages.id', 'packages.name', 'packages.description', 'packages.sessions', 'packages.valid_days', 'packages.price_cents', 'packages.service_id',
                'services.name as service', 'services.price_cents as visit_cents', 'branches.slug as branch_slug'])
            ->map(function (object $package): object {
                $sessions = max(1, (int) $package->sessions);
                $package->full_cents = (int) $package->visit_cents * $sessions;
                $package->save_cents = max(0, $package->full_cents - (int) $package->price_cents);
                $package->save_percent = $package->full_cents > 0 ? (int) round($package->save_cents * 100 / $package->full_cents) : 0;
                $package->per_visit_cents = (int) round((int) $package->price_cents / $sessions);
                $package->cart_url = url('/book/'.$package->branch_slug.'/cart');
                $package->book_url = url('/book/'.$package->branch_slug).'#packages';
                $service = $this->services()->firstWhere('id', $package->service_id);
                $package->image = $service?->image;
                $package->category = $service?->category;

                return $package;
            });
    }

    /** @return Collection<int, object> */
    public function bestPackages(int $limit = 6): Collection
    {
        return $this->packages()->sortByDesc(fn (object $package): array => [$package->save_percent, $package->price_cents])
            ->unique('service')->take($limit)->values();
    }

    /**
     * Products in stock that clients can buy online at an open location.
     *
     * @return Collection<int, object>
     */
    public function products(): Collection
    {
        return $this->memo['products'] ??= DB::table('products')->join('branches', 'branches.id', '=', 'products.branch_id')
            ->where('branches.active', true)->where('products.status', 'active')->where('products.online_sale', true)->where('products.stock', '>', 0)
            ->orderBy('products.name')
            ->get(['products.id', 'products.name', 'products.description', 'products.price_cents', 'products.image_path', 'products.stock', 'branches.slug as branch_slug'])
            ->map(function (object $product): object {
                $product->image = BookingImagery::url($product->image_path ?: BookingImagery::PRODUCTS);
                $product->cart_url = url('/book/'.$product->branch_slug.'/cart');

                return $product;
            });
    }

    /**
     * Open locations that take online bookings, in the order they were added.
     *
     * @return Collection<int, object>
     */
    public function locations(): Collection
    {
        return $this->memo['locations'] ??= DB::table('branches')->where('active', true)
            ->whereIn('id', $this->services()->pluck('branch_id')->unique())->orderBy('id')
            ->get(['id', 'name', 'slug', 'location'])
            ->map(function (object $branch): object {
                $branch->brand = ClinicBrand::card((int) $branch->id);
                $branch->hours = $this->hours((int) $branch->id);
                $branch->directions = SiteContent::directions((int) $branch->id, $branch->brand);
                $branch->book_url = url('/book/'.$branch->slug);

                return $branch;
            });
    }

    /** The location the site speaks for: the first one taking bookings, else the first open one. */
    public function main(): ?object
    {
        return $this->memo['main'] ??= $this->locations()->first()
            ?? DB::table('branches')->where('active', true)->orderBy('id')->first(['id', 'name', 'slug', 'location']);
    }

    /** Whether the website's own pages (home, about, treatments, shop, contact) are open. Booking, the cart and accounts always are. */
    public function websiteOpen(): bool
    {
        return (bool) config('clinic.website');
    }

    /** Where "Book now" goes: straight to the booking page when there is one place to book, else the list of locations. */
    public function bookUrl(): string
    {
        $place = $this->onlyPlace();

        return $place ? url('/book/'.$place->slug) : url('/').'/#locations';
    }

    /**
     * How many things are in the visitor's carts, and the cart to open: the one with items, or the main location's.
     *
     * @return array{count: int, url: string}
     */
    public function cart(): array
    {
        $branches = DB::table('branches')->where('active', true)->orderBy('id')->get(['id', 'slug']);
        $count = 0;
        $filled = null;
        foreach ($branches as $branch) {
            $items = $this->inCart((int) $branch->id);
            $count += $items;
            $filled ??= $items > 0 ? $branch->slug : null;
        }
        $slug = $filled ?? $this->onlyPlace()?->slug;

        return ['count' => $count, 'url' => $slug ? url('/book/'.$slug.'/cart') : url('/').'/#locations'];
    }

    /**
     * What the header and the footer of every public page show: the clinic's card, its colors and hours,
     * the menu, and where the cart, the account and "Book now" lead.
     * The website's own pages speak for the main location. A booking, cart or account page gives its own
     * location, so the phone, the hours, the cart and the policy pages are that location's.
     *
     * While the website's own pages are closed, "website" is false: the menu is empty and the logo leads to
     * the booking page, so nothing on a booking, cart or account page takes a visitor to the closed pages.
     *
     * @param  object{id: int, slug: string}|null  $branch
     * @return array{brand: array<string, mixed>, theme: array<string, string>, website: bool, homeUrl: string, bookUrl: string, cart: array{count: int, url: string}, hours: list<array{days: string, hours: string, open: bool}>, directions: ?string, hasShop: bool, nav: list<array{0: string, 1: string, 2: string}>, accountLink: array{url: string, label: string}, giftUrl: string, pages: Collection<int, object>}
     */
    public function chrome(?object $branch = null): array
    {
        $place = $branch ?? $this->main();
        $placeId = $place ? (int) $place->id : null;
        $brand = $branch ? ClinicBrand::card($placeId) : $this->brand();
        $bookUrl = $branch ? url('/book/'.$branch->slug) : $this->bookUrl();
        $signedIn = auth('customer')->check();
        $hasShop = $this->products()->isNotEmpty();
        $website = $this->websiteOpen();

        return [
            'brand' => $brand,
            'theme' => $this->theme($placeId),
            'website' => $website,
            'homeUrl' => $website ? url('/') : $bookUrl,
            'bookUrl' => $bookUrl,
            'cart' => $branch ? ['count' => $this->inCart($placeId), 'url' => $bookUrl.'/cart'] : $this->cart(),
            'hours' => $this->hours($placeId),
            'directions' => SiteContent::directions($placeId, $brand),
            'hasShop' => $hasShop,
            'nav' => $website ? array_values(array_filter([
                ['home', url('/'), 'Home'],
                ['about', url('/about'), 'About us'],
                ['treatments', url('/treatments'), 'Treatments'],
                $hasShop ? ['shop', url('/shop'), 'Shop'] : null,
                ['contact', url('/contact'), 'Contact'],
            ])) : [],
            'accountLink' => [
                'url' => url($signedIn ? '/account' : '/account/login'.($branch ? '?branch='.$branch->slug : '')),
                'label' => $signedIn ? 'My account' : 'Sign in',
            ],
            'giftUrl' => $branch || $this->onlyPlace() ? $bookUrl.'#gift' : url('/').'/#locations',
            'pages' => $this->pages($place),
        ];
    }

    /**
     * The header and the footer of the page being shown, read once for both of them and for the page's colors.
     *
     * @param  object{id: int, slug: string}|null  $branch
     * @return array<string, mixed>
     */
    public static function chromeFor(?object $branch = null): array
    {
        $kept = request()->attributes;
        $key = 'site.chrome.'.($branch->id ?? 'main');
        if (! $kept->has($key)) {
            $kept->set($key, app(self::class)->chrome($branch));
        }

        return $kept->get($key);
    }

    /**
     * Opening hours: the ones the clinic typed in Clinic settings → Website, or else read from the team's
     * working days, with the earliest start and the latest finish on each day.
     * Days with the same hours are joined, so the list reads "Monday – Saturday · 9:00 AM – 7:00 PM".
     *
     * @return list<array{days: string, hours: string, open: bool}>
     */
    public function hours(?int $branchId = null): array
    {
        $branchId ??= $this->main()?->id;
        if (! $branchId) {
            return [];
        }

        return SiteContent::hours((int) $branchId) ?? $this->teamHours((int) $branchId);
    }

    /**
     * Opening hours as the team's working days give them, which the website shows until the clinic types its own.
     *
     * @return list<array{days: string, hours: string, open: bool}>
     */
    public function teamHours(int $branchId): array
    {
        $team = DB::table('staff')->where('branch_id', $branchId)->where('status', 'active')->get(['starts_at', 'ends_at', 'working_days']);
        $names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $days = [];
        foreach ([1, 2, 3, 4, 5, 6, 0] as $day) {
            $working = $team->filter(fn (object $member): bool => in_array((string) $day, array_map('strval', (array) json_decode((string) $member->working_days, true)), true));
            $days[] = [
                'day' => $names[$day],
                'hours' => $working->isEmpty() ? 'Closed' : $this->time($working->min('starts_at')).' – '.$this->time($working->max('ends_at')),
            ];
        }
        $rows = [];
        foreach ($days as $day) {
            $last = array_key_last($rows);
            if ($last !== null && $rows[$last]['hours'] === $day['hours']) {
                $rows[$last]['to'] = $day['day'];
            } else {
                $rows[] = ['from' => $day['day'], 'to' => null, 'hours' => $day['hours']];
            }
        }

        return array_map(fn (array $row): array => [
            'days' => $row['to'] ? $row['from'].' – '.$row['to'] : $row['from'],
            'hours' => $row['hours'],
            'open' => $row['hours'] !== 'Closed',
        ], $rows);
    }

    /**
     * The About page as the clinic wrote it in Clinic settings → Website.
     *
     * @return array<string, mixed>
     */
    public function about(): array
    {
        return SiteContent::about($this->mainId(), $this->brand(), $this->noticeHours());
    }

    /**
     * The questions and answers from Website FAQs, in the clinic's order.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function faqs(): array
    {
        return $this->memo['faqs'] ??= SiteContent::faqs($this->mainId(), $this->brand(), $this->noticeHours());
    }

    /** Hours a visit must be booked ahead online, from the main location's settings. */
    public function noticeHours(): int
    {
        $main = $this->main();

        return $main ? (int) DB::table('settings')->where('branch_id', $main->id)->where('key', 'booking_notice_hours')->value('value') : 0;
    }

    /**
     * The colors of one location, the main one unless told, ready for CSS.
     *
     * @return array{primary: string, primary_rgb: string, deep: string, deep_rgb: string, background: string, background_rgb: string}
     */
    public function theme(?int $branchId = null): array
    {
        $palette = app(BranchTheme::class)->forBranch($branchId ?? $this->mainId());
        $rgb = static fn (string $hex): string => implode(', ', array_map('hexdec', str_split(ltrim($hex, '#'), 2)));

        return [
            'primary' => $palette['primary'], 'primary_rgb' => $rgb($palette['primary']),
            'deep' => $palette['sidebar'], 'deep_rgb' => $rgb($palette['sidebar']),
            'background' => $palette['background'], 'background_rgb' => $rgb($palette['background']),
        ];
    }

    /** @return array<string, mixed> */
    public function brand(): array
    {
        return $this->memo['brand'] ??= ClinicBrand::card($this->main()?->id ? (int) $this->main()->id : null);
    }

    public function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /**
     * Published pages of one location, the main one unless told, such as policies, for the footer.
     *
     * @param  object{id: int, slug: string}|null  $place
     * @return Collection<int, object>
     */
    public function pages(?object $place = null): Collection
    {
        $place ??= $this->main();
        if (! $place || ! app(ClinicAccess::class)->hasScreen('website_pages')) {
            return collect();
        }

        return DB::table('website_pages')->where('branch_id', $place->id)->where('status', 'published')->orderBy('title')->get(['title', 'slug'])
            ->map(fn (object $page): object => (object) ['title' => $page->title, 'url' => url('/page/'.$place->slug.'/'.$page->slug)]);
    }

    private function mainId(): ?int
    {
        return $this->main()?->id ? (int) $this->main()->id : null;
    }

    /**
     * The one place a visitor books at: the only location taking bookings. While the website's own pages are
     * closed there is no list of locations to choose from, so the main location stands in for it.
     */
    private function onlyPlace(): ?object
    {
        if ($this->locations()->count() === 1) {
            return $this->locations()->first();
        }

        return $this->websiteOpen() ? null : $this->main();
    }

    /** How many things the visitor has in one location's cart. */
    private function inCart(?int $branchId): int
    {
        return $branchId ? (int) collect(session('shop.cart.'.$branchId, []))->sum('quantity') : 0;
    }

    private function time(?string $value): string
    {
        return $value ? CarbonImmutable::createFromFormat('H:i:s', strlen($value) === 5 ? $value.':00' : $value)->format('g:i A') : '';
    }

    /** Narrows a treatment query to treatments at least one active practitioner does. */
    private function someoneDoes(Builder $query): void
    {
        $query->select(DB::raw(1))->from('service_staff')->join('staff', 'staff.id', '=', 'service_staff.staff_id')
            ->whereColumn('service_staff.service_id', 'services.id')->where('staff.status', 'active');
    }
}
