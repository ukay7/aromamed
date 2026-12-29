<?php

namespace App\Http\Middleware;

use App\Services\SiteCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the website's own pages: home, about, treatments, shop and contact. Until CLINIC_WEBSITE=true
 * they stay closed, and a visitor who asks for one is taken to the booking page, the public page for now.
 * Nothing can be sent to a closed page, and with no location to book at there is nothing to show.
 */
class WebsiteOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        $site = app(SiteCatalog::class);
        if ($site->websiteOpen()) {
            return $next($request);
        }
        $main = $site->main();
        abort_if(! $main || $request->isMethod('POST'), 404);

        return redirect('/book/'.$main->slug);
    }
}
