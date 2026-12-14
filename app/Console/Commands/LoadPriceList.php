<?php

namespace App\Console\Commands;

use App\Services\PriceListLoader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LoadPriceList extends Command
{
    protected $signature = 'clinic:load-price-list {branch : Branch slug} {--with-team : Also create two test practitioners and a front-desk login} {--hide-others : Set treatments that are not on the price list to inactive (nothing is deleted)}';

    protected $description = 'Load the Aroma price list (services, packages, buffers) into one branch; safe to run again';

    public function handle(PriceListLoader $loader): int
    {
        $branchId = DB::table('branches')->where('slug', $this->argument('branch'))->value('id');
        if (! $branchId) {
            $this->error('No branch with slug "'.$this->argument('branch').'". Branches: '.DB::table('branches')->pluck('slug')->implode(', '));

            return self::FAILURE;
        }
        $result = $loader->load($branchId, (bool) $this->option('with-team'), (bool) $this->option('hide-others'));
        $this->info("Loaded {$result['categories']} categories, {$result['services']} services and {$result['packages']} packages.");
        if ($result['hidden']) {
            $this->line("Hidden {$result['hidden']} older treatments (set to inactive; nothing deleted).");
        }
        if ($result['practitioners']) {
            $this->line('Practitioners: '.implode(', ', $result['practitioners']));
        }
        if ($result['accounts']) {
            $this->table(['Name', 'Email', 'Role', 'Password'], array_map(fn ($a) => [$a['name'], $a['email'], $a['role'], $a['password'] ?? '(existing account, unchanged)'], $result['accounts']));
            $this->warn('Passwords are shown once. Save them now; they are not stored in plain text.');
        }

        return self::SUCCESS;
    }
}
