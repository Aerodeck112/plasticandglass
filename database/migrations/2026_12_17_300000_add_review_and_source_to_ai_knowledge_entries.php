<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI module: review flag + origin of a knowledge entry (manual | seed | site).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_knowledge_entries', function (Blueprint $table) {
            $table->boolean('needs_review')->default(false)->after('is_published');
            $table->string('source', 16)->default('manual')->after('needs_review');
            $table->string('source_key', 120)->nullable()->after('source')->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_knowledge_entries', function (Blueprint $table) {
            $table->dropIndex(['source_key']);
            $table->dropColumn(['needs_review', 'source', 'source_key']);
        });
    }
};
