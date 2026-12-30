<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class FreshStart extends Command
{
    /**
     * Everything about clients and what happened with them. A table comes before the tables it points at,
     * so the rows can go without switching the database's own checks off.
     */
    private const EMPTIED = [
        'gift_card_uses', 'payments', 'invoice_lines', 'package_redemptions', 'record_amendments', 'stock_movements',
        'treatment_records', 'form_requests', 'consents', 'photos', 'message_outbox', 'order_items', 'orders',
        'gift_cards', 'client_packages', 'invoices', 'follow_ups', 'appointments', 'blocked_times', 'waitlist',
        'memberships', 'reward_entries', 'tasks', 'leads', 'booking_drafts', 'website_messages', 'client_import_rows', 'client_imports', 'clients',
        'customer_accounts', 'audit_logs',
    ];

    /** Links between those tables that go round in a circle. They are cleared first, then the rows can go. */
    private const LINKS = [
        'payments' => ['refund_of'],
        'appointments' => ['client_package_id', 'waitlist_id', 'follow_up_id'],
        'follow_ups' => ['appointment_id', 'booked_appointment_id', 'client_package_id'],
        'client_packages' => ['order_item_id', 'invoice_id'],
        'gift_cards' => ['client_package_id', 'order_item_id'],
        'order_items' => ['appointment_id', 'client_package_id', 'gift_card_id'],
        'orders' => ['gift_card_id', 'invoice_id'],
    ];

    /** What the clinic set up for itself. It is only counted here, never changed. */
    private const KEPT = ['users', 'roles', 'staff', 'services', 'packages', 'products', 'form_templates', 'website_faqs'];

    protected $signature = 'clinic:fresh-start
        {branch? : Slug of the location to keep; needed only when there is more than one}
        {--force : Empty for real (without it, only a preview is shown)}
        {--delete-files : Also delete the client photos stored on the disk}';

    protected $description = 'Empty clients, bookings, orders, invoices and payments for a clean start; the location, logins, roles, team, treatments and website stay';

    public function handle(): int
    {
        $keep = $this->locationToKeep();
        if (! $keep) {
            return self::FAILURE;
        }
        $others = DB::table('branches')->where('id', '!=', $keep->id)->pluck('name');
        $tables = array_values(array_filter(self::EMPTIED, fn (string $table): bool => Schema::hasTable($table)));
        $counts = array_filter(array_combine($tables, array_map(fn (string $table): int => DB::table($table)->count(), $tables)));
        $folder = 'branches/'.$keep->id.'/client-files';
        $files = count(Storage::disk('local')->allFiles($folder));

        $this->line("Location kept: {$keep->name} ({$keep->slug})");
        if ($others->isNotEmpty()) {
            $this->line('The other locations go first, with all of their records and client photos: '.$others->implode(', '));
            if ($this->call('clinic:keep-only-branch', ['branch' => $keep->slug, '--force' => $this->option('force')]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }
        $this->table(['Emptied', 'Rows'], $counts ? array_map(fn (string $table, int $rows): array => [$this->plain($table), $rows], array_keys($counts), $counts) : [['(nothing to empty)', 0]]);
        $this->table(['Kept as it is', 'Rows'], array_map(fn (string $table): array => [$this->plain($table), $this->kept($table, $keep->id)], self::KEPT));
        if ($files) {
            $this->line("Client photos on the disk: {$files}. ".($this->option('delete-files') ? 'They are deleted too.' : 'They stay; add --delete-files to remove them too.'));
        }
        $this->line('Client numbers start again at '.config('clinic.first_client_number').'.');
        if (! $this->option('force')) {
            $this->warn('Preview only. Nothing was deleted. Back up the database, then run again with --force.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($tables): void {
            foreach (self::LINKS as $table => $columns) {
                if (in_array($table, $tables, true)) {
                    DB::table($table)->update(array_fill_keys($columns, null));
                }
            }
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
            if (Schema::hasTable('client_number_counter')) {
                DB::table('client_number_counter')->delete();
            }
            DB::table('campaigns')->where('status', 'prepared')->update(['status' => 'draft']);
        });
        $this->numberFromOneAgain($tables);
        DB::table('audit_logs')->insert(['branch_id' => $keep->id, 'user_id' => null, 'action' => 'fresh_start', 'entity' => 'clients', 'entity_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        if ($this->option('delete-files')) {
            Storage::disk('local')->deleteDirectory($folder);
        }
        $this->info('Done. '.$keep->name.' starts fresh: '.array_sum($counts).' rows emptied. Logins, roles, the team, treatments, packages, products, forms and the website were not touched.');

        return self::SUCCESS;
    }

    /**
     * The location that stays: the only one there is, or the one named when there are several.
     */
    private function locationToKeep(): ?object
    {
        $branches = DB::table('branches')->orderBy('id')->get(['id', 'name', 'slug']);
        $slug = $this->argument('branch');
        if (! $slug && $branches->count() === 1) {
            return $branches->first();
        }
        $keep = $slug ? $branches->firstWhere('slug', $slug) : null;
        if (! $keep) {
            $this->error(($slug ? 'No location with slug "'.$slug.'".' : 'There is more than one location, so say which one stays.').' Locations: '.$branches->pluck('slug')->implode(', '));
        }

        return $keep;
    }

    /**
     * How many rows of a kept table belong to the location that stays.
     */
    private function kept(string $table, int $branchId): int
    {
        return DB::table($table)->when(Schema::hasColumn($table, 'branch_id'), fn ($query) => $query->where('branch_id', $branchId))->count();
    }

    /**
     * New clients, bookings and orders are numbered from 1 again, so the first order is ORD-000001.
     *
     * @param  array<int, string>  $tables
     */
    private function numberFromOneAgain(array $tables): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach ($tables as $table) {
            DB::statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = 1');
        }
    }

    /**
     * A table's name as words, for the lists this command prints.
     */
    private function plain(string $table): string
    {
        return ucfirst(str_replace('_', ' ', $table));
    }
}
