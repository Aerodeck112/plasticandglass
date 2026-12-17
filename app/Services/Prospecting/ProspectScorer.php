<?php

namespace App\Services\Prospecting;

use App\Enums\ContactEligibility;
use App\Models\Prospect;
use App\Services\Prospecting\Support\TextNormalizer;

/**
 * Deterministic 0–100 opportunity score with an explicit, explainable breakdown.
 *
 * Criteria (weights from settings `b2b.score_weights`, normalised to 100):
 *   industry          – relevanța domeniului
 *   proximity         – proximitatea geografică
 *   vehicle_evidence  – dovezi privind utilizarea autovehiculelor
 *   service_fit       – compatibilitatea serviciilor
 *   data_quality      – calitatea datelor
 *   recurring         – potențialul colaborării recurente
 *
 * Only stored facts are used; nothing (fleet size, turnover …) is ever assumed.
 */
class ProspectScorer
{
    public const CRITERIA = ['industry', 'proximity', 'vehicle_evidence', 'service_fit', 'data_quality', 'recurring'];

    public function __construct(
        protected ProspectingSettings $settings,
        protected ServiceMatcher $services,
    ) {}

    /**
     * @return array{score: int, breakdown: array<string, array{label: string, points: int, max: int, explanation: string}>, relevant_services: array<int, array<string, mixed>>, opportunity_reason: string}
     */
    public function score(Prospect $prospect): array
    {
        $max = $this->maxima();
        $services = $this->services->match($prospect->industry_category);

        $ratios = [
            'industry' => $this->industry($prospect),
            'proximity' => $this->proximity($prospect),
            'vehicle_evidence' => $this->vehicleEvidence($prospect),
            'service_fit' => $this->serviceFit($services),
            'data_quality' => $this->dataQuality($prospect),
            'recurring' => $this->recurring($prospect),
        ];

        $breakdown = [];
        $total = 0;

        foreach (self::CRITERIA as $criterion) {
            [$ratio, $explanation] = $ratios[$criterion];
            $points = (int) round($max[$criterion] * max(0.0, min(1.0, $ratio)));
            $total += $points;

            $breakdown[$criterion] = [
                'label' => (string) __('growth.score.criteria.'.$criterion),
                'points' => $points,
                'max' => $max[$criterion],
                'explanation' => $explanation,
            ];
        }

        $total = max(0, min(100, $total));

        return [
            'score' => $total,
            'breakdown' => $breakdown,
            'relevant_services' => $services,
            'opportunity_reason' => $this->reason($prospect, $breakdown, $services, $total),
        ];
    }

    /**
     * Score and persist.
     */
    public function apply(Prospect $prospect): Prospect
    {
        $result = $this->score($prospect);

        $prospect->forceFill([
            'score' => $result['score'],
            'score_breakdown' => $result['breakdown'],
            'relevant_services' => $result['relevant_services'],
            'opportunity_reason' => $result['opportunity_reason'],
        ])->save();

        return $prospect;
    }

    /**
     * Criterion maxima normalised so that they always add up to exactly 100.
     *
     * @return array<string, int>
     */
    public function maxima(): array
    {
        $weights = $this->settings->weights();
        $sum = array_sum($weights);

        if ($sum <= 0) {
            $weights = ProspectingSettings::DEFAULT_WEIGHTS;
            $sum = array_sum($weights);
        }

        $max = [];
        $fractions = [];

        foreach (self::CRITERIA as $criterion) {
            $exact = $weights[$criterion] * 100 / $sum;
            $max[$criterion] = (int) floor($exact);
            $fractions[$criterion] = $exact - floor($exact);
        }

        // Largest remainder method; ties resolved by criterion order (stable → deterministic).
        $remaining = 100 - array_sum($max);
        $order = self::CRITERIA;
        usort($order, fn ($a, $b) => [$fractions[$b], array_search($a, self::CRITERIA, true)] <=> [$fractions[$a], array_search($b, self::CRITERIA, true)]);

        for ($i = 0; $i < $remaining; $i++) {
            $max[$order[$i % count($order)]]++;
        }

        return $max;
    }

    /**
     * @return array{0: float, 1: string}
     */
    protected function industry(Prospect $prospect): array
    {
        $category = $prospect->industry_category;

        if (blank($category)) {
            return [0.0, (string) __('growth.score.explain.industry_unknown')];
        }

        $label = IndustryCatalog::label($category);
        $keywords = $this->evidenceValues($prospect, 'industry', $label);
        $suffix = $keywords !== [] ? ' '.__('growth.score.explain.keywords', ['keywords' => implode('; ', $keywords)]) : '';

        if (in_array($category, $this->settings->list('target_industries'), true)) {
            return [1.0, __('growth.score.explain.industry_target', ['industry' => $label]).$suffix];
        }

        return [0.3, __('growth.score.explain.industry_other', ['industry' => $label]).$suffix];
    }

    /**
     * @return array{0: float, 1: string}
     */
    protected function proximity(Prospect $prospect): array
    {
        $locality = TextNormalizer::localityKey($prospect->locality);
        $county = TextNormalizer::localityKey($prospect->county);
        $keys = fn (string $setting) => array_map([TextNormalizer::class, 'localityKey'], $this->settings->list($setting));

        if ($locality !== '' && in_array($locality, $keys('target_localities'), true)) {
            return [1.0, (string) __('growth.score.explain.proximity_locality', ['locality' => $prospect->locality])];
        }

        if ($county !== '' && in_array($county, $keys('target_counties'), true)) {
            return [0.75, (string) __('growth.score.explain.proximity_county', ['county' => $prospect->county])];
        }

        if ($county !== '' && in_array($county, $keys('nearby_counties'), true)) {
            return [0.4, (string) __('growth.score.explain.proximity_nearby', ['county' => $prospect->county])];
        }

        if ($locality === '' && $county === '') {
            return [0.0, (string) __('growth.score.explain.proximity_unknown')];
        }

        return [0.0, (string) __('growth.score.explain.proximity_far', ['place' => trim($prospect->locality.' '.$prospect->county)])];
    }

    /**
     * @return array{0: float, 1: string}
     */
    protected function vehicleEvidence(Prospect $prospect): array
    {
        $items = array_values(array_filter((array) $prospect->evidence, fn ($e) => ($e['type'] ?? null) === 'vehicle_usage'));
        $phrases = array_values(array_unique(array_map(fn ($e) => (string) ($e['label'] ?? ''), $items)));
        $count = count($phrases);

        if ($count > 0) {
            $ratio = match (true) {
                $count >= 3 => 1.0,
                $count === 2 => 0.75,
                default => 0.5,
            };
            $url = (string) ($items[0]['source_url'] ?? '');

            return [$ratio, (string) __('growth.score.explain.vehicle_found', ['count' => $count, 'phrases' => implode(', ', $phrases), 'url' => $url])];
        }

        if (in_array($prospect->industry_category, IndustryCatalog::VEHICLE_BASED, true)) {
            return [0.5, (string) __('growth.score.explain.vehicle_by_industry', ['industry' => IndustryCatalog::label($prospect->industry_category)])];
        }

        return [0.0, (string) __('growth.score.explain.vehicle_none')];
    }

    /**
     * @param  array<int, array<string, mixed>>  $services
     * @return array{0: float, 1: string}
     */
    protected function serviceFit(array $services): array
    {
        $count = count($services);

        if ($count === 0) {
            return [0.0, (string) __('growth.score.explain.services_none')];
        }

        $ratio = match (true) {
            $count >= 3 => 1.0,
            $count === 2 => 0.75,
            default => 0.5,
        };

        return [$ratio, (string) __('growth.score.explain.services_found', ['services' => implode(', ', array_column($services, 'title'))])];
    }

    /**
     * @return array{0: float, 1: string}
     */
    protected function dataQuality(Prospect $prospect): array
    {
        $checks = [
            'website' => [2, filled($prospect->website)],
            'email' => [3, filled($prospect->general_email) && $prospect->contact_eligibility === ContactEligibility::EligibleB2bGeneric],
            'phone' => [2, filled($prospect->phone)],
            'cui' => [1, filled($prospect->cui)],
            'verified' => [2, filled($prospect->source_url) && $prospect->data_verified_at !== null],
        ];

        $points = 0;
        $present = [];
        $missing = [];

        foreach ($checks as $key => [$weight, $ok]) {
            $label = (string) __('growth.score.data.'.$key);

            if ($ok) {
                $points += $weight;
                $present[] = $label;
            } else {
                $missing[] = $label;
            }
        }

        return [$points / 10, (string) __('growth.score.explain.data_quality', [
            'present' => $present !== [] ? implode(', ', $present) : '–',
            'missing' => $missing !== [] ? implode(', ', $missing) : '–',
        ])];
    }

    /**
     * @return array{0: float, 1: string}
     */
    protected function recurring(Prospect $prospect): array
    {
        $ratio = IndustryCatalog::RECURRING[$prospect->industry_category] ?? null;

        if ($ratio === null) {
            return [0.0, (string) __('growth.score.explain.recurring_unknown')];
        }

        $level = $ratio >= 1.0 ? 'high' : ($ratio >= 0.7 ? 'medium' : 'low');

        return [$ratio, (string) __('growth.score.explain.recurring_'.$level, ['industry' => IndustryCatalog::label($prospect->industry_category)])];
    }

    /**
     * @param  array<string, array{label: string, points: int, max: int, explanation: string}>  $breakdown
     * @param  array<int, array<string, mixed>>  $services
     */
    protected function reason(Prospect $prospect, array $breakdown, array $services, int $total): string
    {
        $strong = [];

        foreach ($breakdown as $row) {
            if ($row['max'] > 0 && $row['points'] / $row['max'] >= 0.7) {
                $strong[] = mb_strtolower($row['label']);
            }
        }

        $parts = [(string) __('growth.score.reason.total', ['score' => $total])];

        if ($strong !== []) {
            $parts[] = (string) __('growth.score.reason.strong', ['criteria' => implode(', ', $strong)]);
        }

        if ($services !== []) {
            $parts[] = (string) __('growth.score.reason.services', ['services' => implode(', ', array_column($services, 'title'))]);
        }

        if ($prospect->contact_eligibility !== ContactEligibility::EligibleB2bGeneric) {
            $parts[] = (string) __('growth.score.reason.no_contact');
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<int, string>
     */
    protected function evidenceValues(Prospect $prospect, string $type, ?string $label = null): array
    {
        $values = [];

        foreach ((array) $prospect->evidence as $item) {
            if (($item['type'] ?? null) === $type && ($label === null || ($item['label'] ?? null) === $label)) {
                $values[] = (string) ($item['value'] ?? '');
            }
        }

        return array_values(array_unique(array_filter($values)));
    }
}
