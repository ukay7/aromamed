<?php

use App\Services\ClientNumbers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every client gets a client number. The clients already on the list are numbered here, oldest first,
     * from the clinic's first number; client_number_counter remembers the next one for new clients.
     * A step that is already done is skipped, so a run that stopped half way can simply be started again.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'client_number')) {
            Schema::table('clients', function (Blueprint $table): void {
                $table->unsignedBigInteger('client_number')->nullable()->unique()->after('id');
            });
        }
        if (! Schema::hasTable('client_number_counter')) {
            Schema::create('client_number_counter', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('next_number');
            });
        }
        app(ClientNumbers::class)->fillMissing();
    }

    public function down(): void
    {
        Schema::dropIfExists('client_number_counter');
        if (Schema::hasColumn('clients', 'client_number')) {
            Schema::table('clients', function (Blueprint $table): void {
                $table->dropUnique(['client_number']);
                $table->dropColumn('client_number');
            });
        }
    }
};
