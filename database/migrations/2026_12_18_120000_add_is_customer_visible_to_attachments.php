<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client portal: staff decide per file whether the customer may see it (before/after photos, documents).
 * Default false – nothing becomes visible in the portal unless somebody marked it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attachments', 'is_customer_visible')) {
            Schema::table('attachments', function (Blueprint $table): void {
                $table->boolean('is_customer_visible')->default(false)->after('uploaded_via')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('attachments', 'is_customer_visible')) {
            Schema::table('attachments', function (Blueprint $table): void {
                $table->dropIndex(['is_customer_visible']);
                $table->dropColumn('is_customer_visible');
            });
        }
    }
};
