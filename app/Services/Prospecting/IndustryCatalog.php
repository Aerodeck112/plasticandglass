<?php

namespace App\Services\Prospecting;

use App\Services\Prospecting\Support\TextNormalizer;

/**
 * Target industry categories with the keywords used to classify a company from its public description.
 * Labels live in lang/ro/growth.php (`growth.industries.*`).
 */
class IndustryCatalog
{
    /** category => keywords (matched diacritics-insensitively on word boundaries / phrases). */
    public const KEYWORDS = [
        'rent_a_car' => ['rent a car', 'rent-a-car', 'inchirieri auto', 'inchirieri masini', 'inchiriere auto', 'inchiriere masini', 'car rental'],
        'courier' => ['curierat', 'curier', 'livrare colete', 'coletarie', 'courier'],
        'leasing' => ['leasing', 'leasing operational', 'leasing auto'],
        'insurance_broker' => ['broker de asigurare', 'broker de asigurari', 'broker asigurari', 'brokeraj asigurari', 'brokeri de asigurari', 'asigurari auto'],
        'car_dealer' => ['dealer auto', 'dealeri auto', 'reprezentanta auto', 'showroom auto', 'vanzari auto', 'autoturisme noi', 'masini second hand', 'auto rulate'],
        'car_park' => ['parc auto', 'parcuri auto', 'parc de masini'],
        'fleet' => ['flota auto', 'flote auto', 'flota de autovehicule', 'flota proprie', 'administrare flota', 'managementul flotei', 'fleet management', 'flota'],
        'logistics' => ['logistica', 'depozitare', 'logistics', 'expeditii', 'case de expeditii'],
        'distribution' => ['distributie', 'distribuitor', 'livrare la domiciliu', 'livrari', 'en-gros', 'engros'],
        'transport' => ['transport marfa', 'transport persoane', 'transport rutier', 'transport international', 'transporturi', 'transport', 'autocare', 'microbuze', 'taxi'],
        'commercial_vehicles' => ['vehicule comerciale', 'autoutilitare', 'utilitare', 'camioane', 'semiremorci', 'autobasculante'],
        'construction' => ['constructii', 'antreprenor general', 'lucrari de constructii', 'utilaje de constructii', 'amenajari'],
        'auto_service' => ['service auto', 'service-uri auto', 'atelier auto', 'vulcanizare', 'itp', 'tinichigerie', 'vopsitorie auto', 'spalatorie auto', 'detailing'],
    ];

    /** Default target list (all categories from the brief). */
    public const DEFAULT_TARGETS = [
        'fleet', 'transport', 'courier', 'distribution', 'logistics', 'rent_a_car', 'car_dealer', 'car_park',
        'leasing', 'insurance_broker', 'construction', 'commercial_vehicles', 'auto_service',
    ];

    /** Categories whose core activity is operating vehicles. */
    public const VEHICLE_BASED = ['fleet', 'transport', 'courier', 'distribution', 'logistics', 'rent_a_car', 'car_park', 'leasing', 'commercial_vehicles'];

    /** Recurring collaboration potential (share of the criterion maximum). */
    public const RECURRING = [
        'fleet' => 1.0, 'transport' => 1.0, 'courier' => 1.0, 'rent_a_car' => 1.0, 'leasing' => 1.0, 'insurance_broker' => 1.0,
        'logistics' => 0.8, 'distribution' => 0.8, 'car_park' => 0.8, 'car_dealer' => 0.7, 'commercial_vehicles' => 0.7,
        'construction' => 0.6, 'auto_service' => 0.5,
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::KEYWORDS);
    }

    public static function label(?string $key): string
    {
        if (blank($key)) {
            return (string) __('growth.industries.unknown');
        }

        $label = __('growth.industries.'.$key);

        return $label === 'growth.industries.'.$key ? (string) $key : (string) $label;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::keys() as $key) {
            $options[$key] = self::label($key);
        }

        return $options;
    }

    /**
     * Classify free text ($primaryText = title / description, weighted higher). Returns the best category and the keywords that matched (deterministic: most hits wins,
     * ties broken by catalogue order).
     *
     * @return array{category: ?string, matches: array<string, array<int, string>>}
     */
    public static function classify(string $text, string $primaryText = ''): array
    {
        $haystack = ' '.TextNormalizer::plain($primaryText.' '.$text).' ';
        $primary = ' '.TextNormalizer::plain($primaryText).' ';
        $matches = [];

        foreach (self::KEYWORDS as $category => $keywords) {
            foreach ($keywords as $keyword) {
                if (preg_match('/(?<![a-z0-9])'.preg_quote(TextNormalizer::plain($keyword), '/').'(?![a-z0-9])/', $haystack)) {
                    $matches[$category][] = $keyword;
                }
            }
        }

        // A phrase contained in a longer matched phrase of the same category counts once ("flota" ⊂ "flota proprie").
        foreach ($matches as $category => $found) {
            $matches[$category] = array_values(array_filter($found, function (string $keyword) use ($found): bool {
                foreach ($found as $other) {
                    if ($other !== $keyword && str_contains($other, $keyword)) {
                        return false;
                    }
                }

                return true;
            }));
        }

        $best = null;
        $bestCount = 0;

        foreach ($matches as $category => $found) {
            // What the company says about itself in the title / meta description weighs three times as much.
            $weight = count($found);

            foreach ($found as $keyword) {
                $weight += str_contains($primary, TextNormalizer::plain($keyword)) ? 2 : 0;
            }

            if ($weight > $bestCount) {
                $best = $category;
                $bestCount = $weight;
            }
        }

        return ['category' => $best, 'matches' => $matches];
    }
}
