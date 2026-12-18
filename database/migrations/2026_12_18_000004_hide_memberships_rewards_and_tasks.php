<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MODULES = ['membership_plans', 'memberships', 'reward_entries', 'tasks', 'leads'];

    /**
     * Gift cards replace memberships and rewards, and follow-ups replace the task list, so those screens leave
     * the sidebar. Their records stay.
     */
    public function up(): void
    {
        DB::table('menu_items')->whereIn('module', self::MODULES)->update(['active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('module', self::MODULES)->update(['active' => true, 'updated_at' => now()]);
    }
};
