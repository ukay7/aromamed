<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ACTIONS = ['view', 'create', 'edit'];

    /**
     * Team hours are managed under Users, so the separate Team screen leaves the sidebar.
     * Users gets its own permission, apart from Roles & permissions, and every Manager receives it.
     */
    public function up(): void
    {
        if (DB::table('permissions')->where('module', 'access')->exists()) {
            $managers = DB::table('roles')->where('name', 'Manager')->where('is_owner', false)->pluck('id');
            foreach (self::ACTIONS as $action) {
                DB::table('permissions')->updateOrInsert(['name' => "users.{$action}"], ['module' => 'users', 'action' => $action]);
                $permission = DB::table('permissions')->where('name', "users.{$action}")->value('id');
                $holders = DB::table('permission_role')->whereIn('permission_id', DB::table('permissions')->where('name', "access.{$action}")->select('id'))->pluck('role_id');
                DB::table('permission_role')->insertOrIgnore($holders->merge($managers)->unique()->map(fn (int $role): array => ['role_id' => $role, 'permission_id' => $permission])->values()->all());
            }
        }

        foreach (DB::table('menu_items')->where('module', 'staff')->get() as $item) {
            $services = DB::table('menu_items')->where('branch_id', $item->branch_id)->where('module', 'services')->value('id');
            DB::table('menu_items')->where('parent_id', $item->id)->where('module', 'resources')->update(['parent_id' => $services ?? $item->parent_id]);
            DB::table('menu_items')->where('parent_id', $item->id)->update(['parent_id' => $item->parent_id]);
            DB::table('menu_items')->where('id', $item->id)->delete();
        }
    }

    public function down(): void
    {
        $permissions = DB::table('permissions')->where('module', 'users')->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
        foreach (DB::table('menu_items')->where('module', 'services')->get() as $services) {
            $team = DB::table('menu_items')->insertGetId([
                'branch_id' => $services->branch_id, 'label' => 'Team & resources', 'module' => 'staff', 'parent_id' => $services->parent_id,
                'icon' => 'user-friends', 'sort_order' => $services->sort_order, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('menu_items')->where('branch_id', $services->branch_id)->where('module', 'resources')->update(['parent_id' => $team]);
        }
    }
};
