<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Client logins, website orders from a cart, follow-ups that link one visit to the next,
     * and gift cards worth an amount or a package.
     */
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('verification_code')->nullable();
            $table->timestamp('verification_sent_at')->nullable();
            $table->unsignedTinyInteger('verification_attempts')->default(0);
            $table->rememberToken();
            $table->timestamps();
            $table->unique(['organization_id', 'email']);
        });
        Schema::table('clients', function (Blueprint $table): void {
            $table->foreignId('customer_account_id')->nullable()->constrained('customer_accounts')->nullOnDelete();
        });

        Schema::create('gift_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('code', 20);
            $table->string('kind')->default('amount');
            $table->unsignedInteger('initial_cents')->default(0);
            $table->unsignedInteger('balance_cents')->default(0);
            $table->foreignId('package_id')->nullable()->constrained('packages');
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->text('message')->nullable();
            $table->foreignId('purchaser_client_id')->nullable()->constrained('clients');
            $table->foreignId('holder_client_id')->nullable()->constrained('clients');
            $table->foreignId('client_package_id')->nullable()->constrained('client_packages');
            $table->string('status')->default('active');
            $table->date('expires_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('number', 20);
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('customer_account_id')->nullable()->constrained('customer_accounts');
            $table->string('source')->default('online');
            $table->string('status')->default('placed');
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->foreignId('gift_card_id')->nullable()->constrained('gift_cards');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'number']);
            $table->index(['branch_id', 'client_id']);
        });
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('item_type');
            $table->unsignedBigInteger('item_id');
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('total_cents');
            $table->foreignId('appointment_id')->nullable()->constrained('appointments');
            $table->foreignId('client_package_id')->nullable()->constrained('client_packages');
            $table->foreignId('gift_card_id')->nullable()->constrained('gift_cards');
            $table->json('details')->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
        });
        Schema::table('client_packages', function (Blueprint $table): void {
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
        });

        Schema::create('gift_card_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('gift_card_id')->constrained('gift_cards');
            $table->foreignId('client_id')->nullable()->constrained('clients');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices');
            $table->foreignId('payment_id')->nullable()->constrained('payments');
            $table->integer('amount_cents')->default(0);
            $table->string('note');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('appointment_id')->nullable()->constrained('appointments');
            $table->foreignId('service_id')->nullable()->constrained('services');
            $table->foreignId('client_package_id')->nullable()->constrained('client_packages');
            $table->date('due_on');
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->string('status')->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->foreignId('booked_appointment_id')->nullable()->constrained('appointments');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['branch_id', 'status', 'due_on']);
        });
        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('follow_up_id')->nullable()->constrained('follow_ups')->nullOnDelete();
        });

        foreach (DB::table('branches')->pluck('id') as $branch) {
            if (! DB::table('payment_methods')->where('branch_id', $branch)->where('name', 'Gift card')->exists()) {
                DB::table('payment_methods')->insert(['branch_id' => $branch, 'name' => 'Gift card', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('follow_up_id');
        });
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('gift_card_uses');
        Schema::table('client_packages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_item_id');
            $table->dropConstrainedForeignId('invoice_id');
        });
        Schema::table('gift_cards', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('order_item_id');
        });
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('gift_cards');
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_account_id');
        });
        Schema::dropIfExists('customer_accounts');
        DB::table('payment_methods')->where('name', 'Gift card')->whereNotIn('id', DB::table('payments')->select('payment_method_id'))->delete();
    }
};
