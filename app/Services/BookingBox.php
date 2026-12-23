<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the one-page booking box offers: the treatments someone at the branch does, each with its area of
 * care and pictures, their packages, and the products in stock. The website lists only what the clinic
 * offers online, with the consent form a client signs there; staff booking at the desk see everything active.
 */
class BookingBox
{
    /** @return array{services: Collection<int, object>, packages: Collection<int, object>, products: Collection<int, object>} */
    public function catalogue(bool $onlineOnly = true): array
    {
        $services = BranchDB::table('services')->where('status', 'active')->when($onlineOnly, fn (Builder $query) => $query->where('online_booking', true))
            ->whereExists(fn (Builder $query) => $query->select(DB::raw(1))->from('service_staff')->join('staff', 'staff.id', '=', 'service_staff.staff_id')
                ->whereColumn('service_staff.service_id', 'services.id')->where('staff.status', 'active'))->orderBy('id')->get();
        $categories = BranchDB::table('service_categories')->get(['id', 'name', 'image_path'])->keyBy('id');
        $forms = $onlineOnly ? BranchDB::table('form_templates')->where('status', 'active')
            ->whereIn('id', $services->pluck('booking_consent_template_id')->filter())
            ->get(['id', 'name', 'content', 'version'])->keyBy('id') : collect();
        foreach ($services as $service) {
            $category = $categories->get($service->category_id);
            $service->category_name = $category?->name;
            $service->image = BookingImagery::url(BookingImagery::forService($service->name, $category?->name, $service->image_path, $category?->image_path));
            $service->category_image = BookingImagery::url(BookingImagery::forService((string) $category?->name, null, $category?->image_path));
            $service->consent_form = $forms->get($service->booking_consent_template_id);
        }
        $packages = BranchDB::table('packages')->where('status', 'active')->when($onlineOnly, fn (Builder $query) => $query->where('online_sale', true))->whereIn('service_id', $services->pluck('id'))
            ->orderBy('name')->get(['id', 'name', 'description', 'service_id', 'sessions', 'valid_days', 'price_cents']);
        $products = BranchDB::table('products')->where('status', 'active')->when($onlineOnly, fn (Builder $query) => $query->where('online_sale', true))->where('stock', '>', 0)
            ->orderBy('name')->get(['id', 'name', 'description', 'price_cents', 'image_path', 'stock']);

        return compact('services', 'packages', 'products');
    }
}
