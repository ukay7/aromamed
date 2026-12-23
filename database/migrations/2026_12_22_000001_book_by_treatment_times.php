<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clients book a treatment at the times the clinic sets for it, without choosing a practitioner.
     * The practitioner is chosen at check-in, or by staff when they book. Each treatment can have its
     * own days and hours, its own gap between start times, and a number of clients at the same time.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_id')->nullable()->change();
        });
        Schema::table('services', function (Blueprint $table): void {
            $table->unsignedSmallInteger('slot_minutes')->nullable()->after('buffer');
            $table->unsignedTinyInteger('capacity')->default(1)->after('slot_minutes');
        });
        Schema::create('service_hours', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('service_id');
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->index(['service_id', 'weekday']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
            $table->foreign(['branch_id', 'service_id'], 'fk_branch_service_hours_service_id')->references(['branch_id', 'id'])->on('services')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_hours');
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn(['slot_minutes', 'capacity']);
        });
        Schema::table('appointments', function (Blueprint $table): void {
            $table->unsignedBigInteger('staff_id')->nullable(false)->change();
        });
    }
};
