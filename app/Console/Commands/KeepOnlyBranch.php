<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Schema, Storage};

class KeepOnlyBranch extends Command
{
    protected $signature = 'clinic:keep-only-branch {branch : Slug of the branch to keep} {--force : Delete for real (without it, only a preview is shown)}';

    protected $description = 'Delete every other branch and all of its records; the kept branch and organization owners are untouched';

    public function handle(): int
    {
        $keep = DB::table('branches')->where('slug', $this->argument('branch'))->first();
        if (! $keep) {
            $this->error('No branch with slug "'.$this->argument('branch').'". Branches: '.DB::table('branches')->pluck('slug')->implode(', '));

            return self::FAILURE;
        }
        $remove = DB::table('branches')->where('id', '!=', $keep->id)->get();
        if ($remove->isEmpty()) {
            $this->info("Only {$keep->name} exists. Nothing to delete.");

            return self::SUCCESS;
        }
        $ids = $remove->pluck('id')->all();
        $tables = array_values(array_filter(config('tenancy.tables'), fn ($table) => Schema::hasTable($table)));
        $rows = [];
        foreach ($tables as $table) {
            $count = DB::table($table)->whereIn('branch_id', $ids)->count();
            if ($count) {
                $rows[] = [$table, $count];
            }
        }
        $this->line("Keeping: {$keep->name} ({$keep->slug})");
        $this->table(['Branch to delete', 'Slug'], $remove->map(fn ($b) => [$b->name, $b->slug])->all());
        $this->table(['Table', 'Rows to delete'], $rows ?: [['(no records)', 0]]);
        $orphans = DB::table('users')->where('is_org_owner', false)
            ->whereIn('id', DB::table('branch_user')->whereIn('branch_id', $ids)->select('user_id'))
            ->whereNotIn('id', DB::table('branch_user')->where('branch_id', $keep->id)->select('user_id'))->get(['id', 'email']);
        if ($orphans->isNotEmpty()) {
            $this->line('Logins that only belong to deleted branches will be deactivated (not deleted): '.$orphans->pluck('email')->implode(', '));
        }
        if (! $this->option('force')) {
            $this->warn('Preview only. Nothing was deleted. Run again with --force to delete.');

            return self::SUCCESS;
        }

        $photoPaths = Schema::hasTable('photos') ? DB::table('photos')->whereIn('branch_id', $ids)->pluck('path')->filter()->all() : [];
        DB::transaction(function () use ($ids, $tables, $orphans): void {
            $roleIds = DB::table('roles')->whereIn('branch_id', $ids)->pluck('id');
            DB::table('users')->whereIn('role_id', $roleIds)->update(['role_id' => null]);
            DB::table('users')->whereIn('id', $orphans->pluck('id'))->update(['active' => false]);
            DB::table('branch_user')->whereIn('branch_id', $ids)->delete();
            DB::table('permission_role')->whereIn('role_id', $roleIds)->delete();
            Schema::disableForeignKeyConstraints();
            try {
                foreach ($tables as $table) {
                    DB::table($table)->whereIn('branch_id', $ids)->delete();
                }
                DB::table('branches')->whereIn('id', $ids)->delete();
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
        foreach ($photoPaths as $path) {
            Storage::disk('local')->delete($path);
        }
        $this->info('Done. Only '.$keep->name.' remains.');

        return self::SUCCESS;
    }
}
