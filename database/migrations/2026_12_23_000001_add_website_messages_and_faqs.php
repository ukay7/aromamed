<?php

use App\Services\SiteContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ACTIONS = ['view', 'create', 'edit'];

    /** New screen => [menu group, icon, title, the screen whose holders also get it, screen it sits after]. */
    private const SCREENS = [
        'website_messages' => ['Your clinic', 'envelope-open-text', 'Website messages', 'waitlist', 'follow_ups'],
        'website_faqs' => ['Manage', 'question-circle', 'Website FAQs', 'settings', 'settings'],
    ];

    /**
     * The website's contact form now lands in the workspace instead of the visitor's email app, and the
     * questions on the website become records the clinic can edit. Each branch gets the starting questions.
     * Roles that work the waitlist also get the messages; roles that can open settings also get the questions.
     */
    public function up(): void
    {
        Schema::create('website_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('name', 100);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('topic', 150)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('new');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });
        Schema::create('website_faqs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('question');
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->index(['branch_id', 'sort_order']);
        });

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
                $neighbour = DB::table('menu_items')->where('branch_id', $branch)->where('module', $after)->value('sort_order');
                DB::table('menu_items')->insert([
                    'branch_id' => $branch, 'label' => $title, 'module' => $module, 'parent_id' => $parent, 'icon' => $icon,
                    'sort_order' => $neighbour ?? 0, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        foreach (DB::table('branches')->pluck('id') as $branch) {
            SiteContent::seedFaqs((int) $branch);
        }
    }

    public function down(): void
    {
        $modules = array_keys(self::SCREENS);
        DB::table('menu_items')->whereIn('module', $modules)->delete();
        $permissions = DB::table('permissions')->whereIn('module', $modules)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissions)->delete();
        DB::table('permissions')->whereIn('id', $permissions)->delete();
        Schema::dropIfExists('website_faqs');
        Schema::dropIfExists('website_messages');
    }
};
