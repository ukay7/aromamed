<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A discount staff give on a booking at the desk. While the booking is a draft it is kept as it was typed:
     * an amount in cents, or a percent in hundredths (1250 is 12.5%). On the order it is the money taken off,
     * with the percent beside it when it was given as one. The order's invoice then carries the same discount.
     */
    public function up(): void
    {
        Schema::table('booking_drafts', function (Blueprint $table): void {
            $table->string('discount_type', 10)->nullable()->after('items');
            $table->unsignedInteger('discount_value')->default(0)->after('discount_type');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedInteger('discount_cents')->default(0)->after('subtotal_cents');
            $table->decimal('discount_percent', 5, 2)->nullable()->after('discount_cents');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['discount_cents', 'discount_percent']);
        });
        Schema::table('booking_drafts', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'discount_value']);
        });
    }
};
