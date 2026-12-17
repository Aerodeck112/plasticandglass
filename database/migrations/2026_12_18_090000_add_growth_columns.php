<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Growth module (B2B prospecting + e-mail marketing) additive columns.
 *
 * - prospects.evidence: verified facts / evidence snippets, each with source_url + verified_at.
 * - email_contacts.tags: free-form tags used by the segment builder.
 * - email_contacts.locality: locality used by the segment builder (copied from the import / prospect / customer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->json('evidence')->nullable()->after('relevant_services');
        });

        Schema::table('email_contacts', function (Blueprint $table) {
            $table->json('tags')->nullable()->after('consent_source');
            $table->string('locality', 128)->nullable()->after('company');
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn('evidence');
        });

        Schema::table('email_contacts', function (Blueprint $table) {
            $table->dropColumn(['tags', 'locality']);
        });
    }
};
