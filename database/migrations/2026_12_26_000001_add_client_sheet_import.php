<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // No column may end in "_label": the screens read "<field>_label" as the text to show for "<field>".
    private const SHORT = [
        'first_name', 'middle_name', 'last_name', 'phonetic_first_name', 'phonetic_middle_name', 'phonetic_last_name',
        'name_prefix', 'name_suffix', 'nickname', 'file_as', 'organization_name', 'organization_title',
        'organization_department', 'phone_type', 'phone_2', 'phone_2_type',
    ];

    private const LONG = ['labels', 'photo_url', 'other_details'];

    /**
     * A client keeps every column of a contacts sheet. An uploaded sheet waits in client_imports and
     * client_import_rows until staff have looked at it, so nothing reaches the client list by accident.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            foreach (self::SHORT as $column) {
                $table->string($column)->nullable();
            }
            foreach (self::LONG as $column) {
                $table->text($column)->nullable();
            }
        });
        Schema::create('client_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('status')->default('waiting');
            $table->json('columns');
            $table->unsignedInteger('added')->default(0);
            $table->timestamps();
        });
        Schema::create('client_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('client_import_id')->constrained('client_imports')->cascadeOnDelete();
            $table->unsignedInteger('line');
            $table->json('data');
            $table->string('state');
            $table->text('note')->nullable();
            $table->index(['client_import_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_import_rows');
        Schema::dropIfExists('client_imports');
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn([...self::SHORT, ...self::LONG]);
        });
    }
};
