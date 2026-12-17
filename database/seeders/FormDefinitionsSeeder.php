<?php

namespace Database\Seeders;

use App\Models\FormDefinition;
use App\Services\Forms\FormCatalog;
use App\Support\Settings;
use Illuminate\Database\Seeder;

/**
 * Seeds the public form definitions (form_definitions) from App\Services\Forms\FormCatalog and the neutral
 * defaults of the `forms.*` / `portal.*` settings. Idempotent: a definition that already exists is never
 * overwritten, so labels / options / steps edited in the CMS survive updates. No company facts are seeded.
 */
class FormDefinitionsSeeder extends Seeder
{
    public const SETTINGS = [
        // Legacy rule of the quote form, confirmed by the owner (Dec 2026): an OPEN request for the same number plate
        // in the look-back window blocks a new quote request (friendly message, logged as an archived submission).
        'forms.block_duplicate_plate' => true,
        'forms.duplicate_window_days' => 30,
        'forms.min_fill_seconds' => 3,
        'forms.spam_threshold' => 60,
        'forms.ocr_enabled' => true,
        'forms.consent_note' => null,       // overrides the default notice under the consent checkbox
        'forms.captcha_provider' => null,   // optional: turnstile | hcaptcha (needs an external account – off)
        'portal.session_minutes' => 30,
        'portal.stage_labels' => null,      // optional map pipeline stage key => label shown to customers
    ];

    public function run(): void
    {
        foreach (FormCatalog::all() as $key => $definition) {
            FormDefinition::query()->firstOrCreate(['key' => $key], [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'schema' => $definition['schema'],
                'settings' => $definition['settings'],
                'success_message' => $definition['success_message'],
                'is_active' => true,
            ]);
        }

        $settings = app(Settings::class);

        foreach (self::SETTINGS as $key => $default) {
            $settings->setDefault($key, $default);
        }
    }
}
