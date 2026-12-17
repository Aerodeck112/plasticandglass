<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_logs', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('subject');
            $table->string('email')->nullable()->index();
            $table->string('type', 32)->index();
            $table->boolean('granted')->default(false);
            $table->string('policy_version', 32)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('source', 64)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('gdpr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('type', 16);
            $table->string('requester_name')->nullable();
            $table->string('email')->index();
            $table->text('details')->nullable();
            $table->string('status', 16)->default('new')->index();
            $table->string('verify_token_hash', 64)->nullable()->index();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gdpr_requests');
        Schema::dropIfExists('consent_logs');
    }
};
