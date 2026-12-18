<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ACTIONS = ['view', 'create', 'edit'];

    /** New screen => [menu group, icon, title, the screen whose holders also get it, screen it sits after]. */
    private const SCREENS = [
        'follow_ups' => ['Your clinic', 'phone-alt', 'Follow-ups', 'appointments', 'appointments'],
        'orders' => ['Business', 'shopping-bag', 'Orders', 'invoices', null],
        'gift_cards' => ['Business', 'gift', 'Gift cards', 'invoices', 'invoices'],
    ];

    /**
     * Follow-ups, website orders and gift cards get their own permissions, given to every role that can
     * already work with appointments (follow-ups) or invoices (orders and gift cards), and a sidebar entry.
     */
    public function up(): void
    {
        $hasPermissions = DB::table('permissions')->exists();
        foreach (self::SCREENS as $module => [$group, $icon, $title, $source, $after]) {
            if ($hasPermissions) {
                foreach (self::ACTIONS as $action) {
                    DB::table('permissions')->updateOrInsert(['name' => "{$module}.{$action}"], ['module' => $module, 'action' => $action]);
                    $permission = DB::table('permissions')->where('name', "{$module}.{$action}")->value('id');
                    $holders = DB::table('permission_role')->whereIn('permission_id', DB::table('permissions')->where('name', "{$source}.{$action}")->select('id'))->pluck('role_id');
                    DB::table('permission_role')->insertOrIgnore($holders->unique()->map(fn (int $role): array => ['role_id' => $role, 'permission_id' => $permission])->values()->all());
                }
            }
            foreach (DB::table('branches')->pluck('id') as $branch) {
                if (DB::table('menu_items')->where('branch_id', $branch)->where('module', $module)->exists()) {
                    continue;
                }
                $parent = DB::table('menu_items')->where('branch_id', $branch)->whereNull('module')->whereNull('parent_id')->where('label', $group)->value('id');
                if (! $parent) {
                    continue;
                }
                $neighbour = $after ? DB::table('menu_items')->where('branch_id', $branch)->where('module', $after)->value('sort_order') : null;
                DB::table('menu_items')->insert([
                    'branch_id' => $branch, 'label' => $title, 'module' => $module, 'parent_id' => $parent, 'icon' => $icon,
                    'sort_order' => $neighbour !== null ? $neighbour : 0, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        DB::table('menu_items')->where('module', 'consents')->update(['label' => 'Signed forms']);
        DB::table('menu_items')->where('module', 'products')->where('label', 'Products & inventory')->update(['label' => 'Products']);
    }

    public function down(): void
    {
        $modules = array_keys(self::SCREENS);
        DB::table('menu_items')->whereIn('module', $modules)->delete();
        $permissions = DB::table('permissions')->whereIn('module', $modules)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
        DB::table('menu_items')->where('module', 'consents')->update(['label' => 'Signed consents']);
    }
};
