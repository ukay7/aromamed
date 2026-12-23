<?php

namespace App\Http\Controllers;

use App\Services\SiteCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The public website: home, about, treatments, shop and contact. Each "Book" button leads to a location's
 * booking page, and "Add to cart" uses that location's cart, so the booking flow stays in one place.
 * Every action gets its own catalog, because the catalog keeps what it read for the rest of one request only.
 */
class SiteController extends Controller
{
    public function home(SiteCatalog $site): View
    {
        return $this->page($site, 'site.home', 'home', [
            'categories' => $site->categories(),
            'featured' => $this->featured($site),
            'offers' => $site->bestPackages(),
        ]);
    }

    /**
     * The short booking link, /book. It opens the booking page of the one location that takes bookings,
     * whatever its address is called, so this link can be shared and never changes.
     */
    public function book(SiteCatalog $site): RedirectResponse
    {
        return redirect($site->bookUrl());
    }

    public function about(SiteCatalog $site): View
    {
        return $this->page($site, 'site.about', 'about', ['categories' => $site->categories(), 'about' => $site->about()]);
    }

    public function treatments(SiteCatalog $site): View
    {
        return $this->page($site, 'site.treatments', 'treatments', [
            'categories' => $site->categories(),
            'services' => $site->services(),
            'packages' => $site->packages()->groupBy('service_id'),
        ]);
    }

    public function shop(SiteCatalog $site): View
    {
        return $this->page($site, 'site.shop', 'shop', ['products' => $site->products()]);
    }

    public function contact(SiteCatalog $site): View
    {
        return $this->page($site, 'site.contact', 'contact', ['categories' => $site->categories()]);
    }

    /**
     * Saves a message from the contact form for the clinic's team, who read it in Website messages.
     * A filled "website" box is a robot: it gets the same thanks, and nothing is saved.
     */
    public function send(Request $request, SiteCatalog $site): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'topic' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:3000'],
            'website' => ['nullable', 'string', 'max:255'],
        ], [
            'email.required_without' => 'Add an email or a phone number so we can answer you.',
            'phone.required_without' => 'Add an email or a phone number so we can answer you.',
        ]);
        $main = $site->main();
        abort_unless($main, 404);
        if (! filled($data['website'] ?? null)) {
            DB::table('website_messages')->insert([
                'branch_id' => $main->id, 'name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
                'topic' => $data['topic'] ?? null, 'message' => $data['message'], 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $thanks = 'Thank you. Your message is with our team, and we will get back to you soon.';

        return $request->expectsJson() ? response()->json(['message' => $thanks]) : redirect(url('/contact').'#message')->with('contact_sent', $thanks);
    }

    /**
     * Four treatments for the home page: one from each category first, then others with a picture not shown yet,
     * so the row shows the range of the menu rather than four of the same.
     *
     * @return Collection<int, object>
     */
    private function featured(SiteCatalog $site): Collection
    {
        $services = $site->services()->sortByDesc('price_cents');
        $picked = $services->groupBy('category')->map(fn ($group) => $group->first())->values()->take(4);
        foreach ([true, false] as $newPictureOnly) {
            foreach ($services as $service) {
                if ($picked->count() >= 4) {
                    break 2;
                }
                if (! $picked->contains('id', $service->id) && (! $newPictureOnly || ! $picked->contains('image', $service->image))) {
                    $picked->push($service);
                }
            }
        }

        return $picked->values();
    }

    /**
     * One website page, with what its header and footer show and the numbers the pages quote.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(SiteCatalog $site, string $view, string $page, array $data = []): View
    {
        return view($view, $data + $site->chrome() + [
            'site' => $site,
            'page' => $page,
            'locations' => $site->locations(),
            'faqs' => $site->faqs(),
            'notice' => $site->noticeHours(),
            'stats' => [
                'treatments' => $site->services()->pluck('name')->unique()->count(),
                'categories' => $site->categories()->count(),
                'packages' => $site->packages()->count(),
                'best_saving' => (int) $site->packages()->max('save_percent'),
                'from_cents' => (int) $site->services()->min('price_cents'),
            ],
        ]);
    }
}
