<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('claim_id')->nullable()->constrained('claims')->nullOnDelete();
            $table->string('status', 16)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->string('title')->nullable();
            $table->text('intro')->nullable();
            $table->text('terms')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('currency', 3)->default('RON');
            // All amounts are VAT-exclusive except `total`. See App\Support\Money::totals().
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            // Never hard-coded: defaults to settings('company.vat_rate') when a quote is created (see Quote model).
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('viewed_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->string('accepted_ip', 45)->nullable();
            $table->string('accepted_name')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            // sha256 of the public (customer-facing) token; the plain token is never stored.
            $table->string('public_token_hash', 64)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->string('type', 16)->default('service');
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('description', 1000);
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 16)->nullable();
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('line_total', 12, 2)->default(0);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('quote_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['quote_id', 'version'], 'quote_versions_quote_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_versions');
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
    }
};
