<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospect_sources', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('type', 16)->default('manual');
            $table->json('config')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->dateTime('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('legal_name')->nullable();
            $table->string('cui', 32)->nullable()->index();
            $table->string('website', 500)->nullable();
            $table->string('domain')->nullable()->index();
            $table->string('industry')->nullable();
            $table->string('industry_category', 64)->nullable()->index();
            $table->string('locality', 128)->nullable();
            $table->string('county', 128)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('general_email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('source_key', 64)->nullable()->index();
            $table->string('source_url', 500)->nullable();
            $table->dateTime('data_verified_at')->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('score_breakdown')->nullable();
            $table->json('relevant_services')->nullable();
            $table->text('opportunity_reason')->nullable();
            $table->string('proposal_subject')->nullable();
            $table->longText('proposal_draft')->nullable();
            $table->string('status', 16)->default('new')->index();
            $table->string('contact_eligibility', 32)->default('unknown');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('dedupe_hash', 64)->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('prospecting_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 16)->default('manual');
            $table->string('status', 16)->default('running');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->json('stats')->nullable();
            $table->decimal('cost_estimate', 10, 4)->nullable();
            $table->longText('log')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospecting_runs');
        Schema::dropIfExists('prospects');
        Schema::dropIfExists('prospect_sources');
    }
};
