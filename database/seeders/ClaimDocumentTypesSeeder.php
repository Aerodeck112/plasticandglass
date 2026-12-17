<?php

namespace Database\Seeders;

use App\Models\ClaimDocumentType;
use Illuminate\Database\Seeder;

/**
 * Generic document checklist for insurance claim files.
 *
 * `required_for` is only a configurable DEFAULT – actual requirements differ per insurer and per case,
 * and the administrator can change them at any time. Idempotent: existing types (by key) are not modified.
 */
class ClaimDocumentTypesSeeder extends Seeder
{
    public const TYPES = [
        // key => [name, description, required_for]
        'registration' => ['Talon / certificat de înmatriculare', 'Copie a certificatului de înmatriculare al vehiculului avariat.', ['RCA', 'CASCO']],
        'identity' => ['Carte de identitate / permis conducător', 'Actul de identitate al proprietarului și permisul conducătorului auto.', ['RCA', 'CASCO']],
        'insurance_policy' => ['Poliță de asigurare', 'Polița în baza căreia se deschide dosarul de daună.', ['CASCO']],
        'accident_report' => ['Constatare amiabilă sau proces-verbal poliție', 'Formularul de constatare amiabilă de accident sau documentul emis de poliție.', ['RCA', 'CASCO']],
        'repair_authorization' => ['Autorizație de reparație', 'Autorizația de reparație eliberată de poliție, atunci când este cazul.', []],
        'damage_photos' => ['Fotografii avarie', 'Fotografii clare ale avariilor și ale vehiculului.', ['RCA', 'CASCO']],
        'estimate' => ['Deviz', 'Devizul estimativ de reparație.', []],
        'insurer_assessment' => ['Notă de constatare asigurător', 'Documentul de constatare a daunelor emis de asigurător.', ['RCA', 'CASCO']],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::TYPES as $key => [$name, $description, $requiredFor]) {
            $order += 10;

            ClaimDocumentType::query()->firstOrCreate(['key' => $key], [
                'name' => $name,
                'description' => $description,
                'required_for' => $requiredFor,
                'is_active' => true,
                'sort_order' => $order,
            ]);
        }
    }
}
