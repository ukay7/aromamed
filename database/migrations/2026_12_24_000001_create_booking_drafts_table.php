<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A booking staff start at the desk and have not confirmed yet: one per client, holding the same lines as
     * the website cart. It stays while staff serve the next client. Nothing in it is booked or held until it
     * is confirmed.
     */
    public function up(): void
    {
        Schema::create('booking_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('items');
            $table->timestamps();
            $table->unique(['branch_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_drafts');
    }
};
