<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->unsignedBigInteger('booking_consent_template_id')->nullable();
            $table->foreign(['branch_id', 'booking_consent_template_id'], 'fk_service_booking_consent')
                ->references(['branch_id', 'id'])->on('form_templates');
        });

        Schema::table('consents', function (Blueprint $table): void {
            $table->unsignedBigInteger('recorded_by')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('consents')->whereNull('recorded_by')->exists()) {
            throw new RuntimeException('Publicly signed consents exist. They must retain their original attribution.');
        }
        Schema::table('consents', function (Blueprint $table): void {
            $table->unsignedBigInteger('recorded_by')->nullable(false)->change();
        });
        Schema::table('services', function (Blueprint $table): void {
            $table->dropForeign('fk_service_booking_consent');
            $table->dropColumn('booking_consent_template_id');
        });
    }
};
