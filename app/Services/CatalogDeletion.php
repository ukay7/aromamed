<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deletes treatments and categories that nothing depends on.
 * Anything already booked, sold or requested stays, so past records keep their meaning.
 * Website messages and questions stand alone, so they can always be deleted.
 */
class CatalogDeletion
{
    /** Records nothing else points to, and the column that names them in the "Delete …?" question. */
    private const STANDALONE = ['website_messages' => 'name', 'website_faqs' => 'question'];

    /** @return array{name:string, in_use:list<string>, also_deletes:list<string>} */
    public function check(string $module, int $id): array
    {
        $record = DB::table($module)->find($id);
        abort_unless($record, 404);
        if (isset(self::STANDALONE[$module])) {
            $label = $module === 'website_messages' ? $record->name.'’s message' : '“'.Str::limit($record->question, 60).'”';

            return ['name' => $label, 'in_use' => [], 'also_deletes' => []];
        }

        return ['name' => $record->name] + ($module === 'services' ? $this->serviceLinks($id) : $this->categoryLinks($id));
    }

    public function delete(string $module, int $id): string
    {
        return DB::transaction(function () use ($module, $id): string {
            DB::table($module)->where('id', $id)->lockForUpdate()->first();
            $check = $this->check($module, $id);
            if ($check['in_use']) {
                throw ValidationException::withMessages(['record' => "{$check['name']} is in use: ".implode(', ', $check['in_use']).'.']);
            }
            if (isset(self::STANDALONE[$module])) {
                DB::table($module)->where('id', $id)->delete();
            } elseif ($module === 'services') {
                DB::table('packages')->where('service_id', $id)->delete();
                DB::table('service_staff')->where('service_id', $id)->delete();
                DB::table('services')->where('id', $id)->delete();
            } else {
                $staffIds = DB::table('staff_categories')->where('service_category_id', $id)->pluck('staff_id')->all();
                DB::table('staff_categories')->where('service_category_id', $id)->delete();
                DB::table('service_categories')->where('id', $id)->delete();
                app(BookingProfileService::class)->refreshSpecialties($staffIds);
            }

            return $check['name'];
        });
    }

    /** @return array{in_use:list<string>, also_deletes:list<string>} */
    private function serviceLinks(int $id): array
    {
        $packages = DB::table('packages')->where('service_id', $id)->orderBy('id')->pluck('name', 'id');
        $invoices = DB::table('invoice_lines')->where(fn ($query) => $query
            ->where(fn ($line) => $line->where('item_type', 'service')->where('item_id', $id))
            ->orWhere(fn ($line) => $line->where('item_type', 'package')->whereIn('item_id', $packages->keys())))->distinct()->count('invoice_id');
        $inUse = $this->counts([
            'booking' => DB::table('appointments')->where('service_id', $id)->count(),
            'sold package' => DB::table('client_packages')->whereIn('package_id', $packages->keys())->count(),
            'invoice' => $invoices,
            'waitlist request' => DB::table('waitlist')->where('service_id', $id)->count(),
            'lead' => DB::table('leads')->where('service_id', $id)->count(),
        ]);

        return ['in_use' => $inUse, 'also_deletes' => $inUse ? [] : $packages->values()->all()];
    }

    /** @return array{in_use:list<string>, also_deletes:list<string>} */
    private function categoryLinks(int $id): array
    {
        return ['in_use' => $this->counts(['treatment' => DB::table('services')->where('category_id', $id)->count()]), 'also_deletes' => []];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<string>
     */
    private function counts(array $counts): array
    {
        $used = array_filter($counts);

        return array_map(fn (string $name, int $count): string => $count.' '.Str::plural($name, $count), array_keys($used), $used);
    }
}
