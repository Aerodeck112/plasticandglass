<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Starts EMPTY: insurers are managed by the administrator (no logos, no implied partnerships).
        Schema::create('insurers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('claim_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            // Array of InsuranceType values for which the document is mandatory, e.g. ["RCA","CASCO"].
            $table->json('required_for')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->string('insurance_type', 16)->default('other');
            $table->foreignId('insurer_id')->nullable()->constrained('insurers')->nullOnDelete();
            $table->string('insurer_name')->nullable();
            $table->string('insurer_claim_number', 64)->nullable()->index();
            $table->string('policy_number', 64)->nullable();
            $table->date('event_date')->nullable();
            $table->text('event_description')->nullable();
            $table->text('guilty_party_details')->nullable();
            $table->string('status', 32)->default('new')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('deadline_at')->nullable();
            $table->decimal('estimated_value', 12, 2)->nullable();
            $table->decimal('approved_value', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('claim_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('document_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attachment_id')->constrained('attachments')->cascadeOnDelete();
            $table->string('provider', 64)->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->json('extracted')->nullable();
            $table->json('validated')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('validated_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_extractions');
        Schema::dropIfExists('claim_status_changes');
        Schema::dropIfExists('claims');
        Schema::dropIfExists('claim_document_types');
        Schema::dropIfExists('insurers');
    }
};
