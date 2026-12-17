<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->default('person');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('company_name')->nullable();
            $table->string('cui', 32)->nullable()->index();
            $table->string('reg_com', 32)->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 32)->nullable()->index();
            $table->string('phone_alt', 32)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('county', 128)->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('preferred_contact', 16)->nullable();
            $table->boolean('marketing_consent')->default(false);
            $table->dateTime('marketing_consent_at')->nullable();
            $table->string('source', 64)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->dateTime('anonymized_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            // Nullable so that lead intake can record a vehicle before a customer record exists.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('make', 64)->nullable();
            $table->string('model', 64)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            // Stored normalised (upper-case, no spaces/dashes) – see Vehicle::normalizePlate().
            $table->string('plate', 16)->nullable()->index();
            $table->string('vin', 32)->nullable()->index();
            $table->string('color', 64)->nullable();
            $table->string('fuel', 32)->nullable();
            $table->string('engine', 64)->nullable();
            $table->unsignedInteger('mileage')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('color', 32)->default('gray');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('pipeline_stage_id')->nullable()->constrained('pipeline_stages')->nullOnDelete();
            $table->string('type', 16)->default('other')->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('source', 64)->nullable()->index();
            $table->string('source_detail')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_term')->nullable();
            $table->string('utm_content')->nullable();
            $table->string('referrer', 500)->nullable();
            $table->string('landing_page', 500)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 16)->default('normal')->index();
            $table->decimal('estimated_value', 12, 2)->nullable();
            $table->boolean('via_insurance')->default(false);
            $table->dateTime('due_at')->nullable();
            $table->dateTime('contacted_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('lost_reason', 500)->nullable();
            // Contact snapshot: a lead can exist before a customer record is created/matched.
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable()->index();
            $table->string('contact_phone', 32)->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            $table->index('created_at');
        });

        Schema::create('lead_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('pipeline_stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->nullable()->constrained('pipeline_stages')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('taskable');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('due_at')->nullable()->index();
            $table->dateTime('completed_at')->nullable();
            $table->string('priority', 16)->default('normal');
            $table->timestamps();
        });

        Schema::create('communications', function (Blueprint $table) {
            $table->id();
            // Morph is named `related` (not `subject`) because `subject` is the message subject line.
            $table->nullableMorphs('related');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('channel', 16);
            $table->string('direction', 8)->default('out');
            $table->string('subject')->nullable();
            $table->longText('body')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->dateTime('occurred_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('disk', 32)->default('private');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 127)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable()->index();
            // AttachmentCategory value OR a claim_document_types.key
            $table->string('category', 64)->default('other')->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_via', 16)->default('admin');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('communications');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('lead_stage_changes');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('pipeline_stages');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('customers');
    }
};
