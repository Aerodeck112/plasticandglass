<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('type', 16)->default('custom');
            $table->timestamps();
        });

        Schema::create('email_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('prospect_id')->nullable()->constrained('prospects')->nullOnDelete();
            $table->string('status', 16)->default('pending')->index();
            $table->string('consent_basis', 32)->default('none');
            $table->dateTime('consent_at')->nullable();
            $table->string('consent_source')->nullable();
            $table->string('unsubscribe_token', 64)->unique();
            $table->dateTime('unsubscribed_at')->nullable();
            $table->unsignedSmallInteger('bounce_count')->default(0);
            $table->timestamps();
        });

        Schema::create('email_contact_list', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_contact_id')->constrained('email_contacts')->cascadeOnDelete();
            $table->foreignId('email_list_id')->constrained('email_lists')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['email_contact_id', 'email_list_id'], 'email_contact_list_unique');
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 16)->default('marketing');
            $table->string('subject')->nullable();
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->json('variables')->nullable();
            $table->timestamps();
        });

        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subject')->nullable();
            $table->string('preheader')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_email')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('email_templates')->nullOnDelete();
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->foreignId('list_id')->nullable()->constrained('email_lists')->nullOnDelete();
            $table->json('segment')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->dateTime('scheduled_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('ai_generated')->default(false);
            $table->json('stats')->nullable();
            $table->timestamps();
        });

        Schema::create('email_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('email_contacts')->cascadeOnDelete();
            $table->string('email');
            $table->string('status', 16)->default('queued')->index();
            $table->string('skip_reason')->nullable();
            $table->string('message_id')->nullable()->index();
            $table->string('tracking_token', 64)->unique();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('clicked_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            // A contact can never receive the same campaign twice.
            $table->unique(['campaign_id', 'contact_id'], 'email_sends_campaign_contact_unique');
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('reason', 32)->nullable();
            $table->string('source', 64)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('email_sends');
        Schema::dropIfExists('email_campaigns');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('email_contact_list');
        Schema::dropIfExists('email_contacts');
        Schema::dropIfExists('email_lists');
    }
};
