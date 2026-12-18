<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pictures and descriptions for the website catalogue, forms built from questions,
     * and the client details an intake form asks for.
     */
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
        });
        Schema::table('services', function (Blueprint $table): void {
            $table->string('image_path')->nullable();
        });
        Schema::table('packages', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->boolean('online_sale')->default(true);
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('online_sale')->default(true);
        });
        Schema::table('clients', function (Blueprint $table): void {
            $table->string('occupation')->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_phone')->nullable();
        });
        Schema::table('form_templates', function (Blueprint $table): void {
            $table->string('kind')->default('consent');
            $table->json('fields')->nullable();
            $table->text('content')->nullable()->change();
        });
        Schema::table('consents', function (Blueprint $table): void {
            $table->json('answers')->nullable();
            $table->json('fields_snapshot')->nullable();
            $table->text('responses')->nullable()->change();
        });
        Schema::create('form_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('appointment_id')->nullable()->constrained('appointments');
            $table->foreignId('form_template_id')->constrained('form_templates');
            $table->string('status')->default('pending');
            $table->foreignId('consent_id')->nullable()->constrained('consents');
            $table->foreignId('requested_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['branch_id', 'client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_requests');
        Schema::table('consents', function (Blueprint $table): void {
            $table->dropColumn(['answers', 'fields_snapshot']);
        });
        Schema::table('form_templates', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'fields']);
        });
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn(['occupation', 'emergency_name', 'emergency_phone']);
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['description', 'image_path', 'online_sale']);
        });
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn(['description', 'online_sale']);
        });
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
        Schema::table('service_categories', function (Blueprint $table): void {
            $table->dropColumn(['description', 'image_path']);
        });
    }
};
