<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Users carry the "clients can book this person" choice, and a practitioner's
     * specialties are service categories instead of free text.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone')->nullable()->after('email');
        });
        Schema::table('branch_user', function (Blueprint $table): void {
            $table->boolean('bookable')->default(false)->after('active');
        });
        Schema::create('staff_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('service_category_id');
            $table->primary(['staff_id', 'service_category_id']);
            $table->foreign(['branch_id', 'staff_id'], 'fk_branch_staff_categories_staff_id')->references(['branch_id', 'id'])->on('staff')->cascadeOnDelete();
            $table->foreign(['branch_id', 'service_category_id'], 'fk_branch_staff_categories_category_id')->references(['branch_id', 'id'])->on('service_categories')->cascadeOnDelete();
        });

        DB::table('staff_categories')->insertUsing(
            ['branch_id', 'staff_id', 'service_category_id'],
            DB::table('service_staff')->join('services', 'services.id', '=', 'service_staff.service_id')
                ->distinct()->select('service_staff.branch_id', 'service_staff.staff_id', 'services.category_id')
        );
        foreach (DB::table('staff')->whereNotNull('user_id')->where('status', 'active')->get(['branch_id', 'user_id']) as $staff) {
            DB::table('branch_user')->where('branch_id', $staff->branch_id)->where('user_id', $staff->user_id)->update(['bookable' => true]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_categories');
        Schema::table('branch_user', function (Blueprint $table): void {
            $table->dropColumn('bookable');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('phone');
        });
    }
};
