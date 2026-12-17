<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('disk', 32)->default('private');
            $table->string('path');
            $table->string('type', 16)->default('full');
            $table->string('trigger', 16)->default('manual');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->string('status', 16)->default('pending')->index();
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('restored_at')->nullable();
            $table->timestamps();
        });

        Schema::create('update_logs', function (Blueprint $table) {
            $table->id();
            $table->string('from_version', 32)->nullable();
            $table->string('to_version', 32);
            $table->string('status', 16)->default('pending')->index();
            $table->string('package_sha256', 64)->nullable();
            $table->foreignId('backup_id')->nullable()->constrained('backups')->nullOnDelete();
            $table->longText('log')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('rolled_back_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->string('command')->index();
            $table->string('status', 16)->default('running');
            $table->dateTime('started_at')->nullable()->index();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('output')->nullable();
        });

        // First-party, cookieless analytics. `meta` must never contain PII.
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->index();
            $table->string('session_hash', 64)->nullable()->index();
            $table->string('path', 500)->nullable();
            $table->string('source')->nullable();
            $table->string('medium')->nullable();
            $table->string('campaign')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('cron_runs');
        Schema::dropIfExists('update_logs');
        Schema::dropIfExists('backups');
    }
};
