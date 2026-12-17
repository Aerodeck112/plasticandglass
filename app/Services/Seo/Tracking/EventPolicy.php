<?php

namespace App\Services\Seo\Tracking;

/**
 * Allow-lists and PII scrubber for analytics events. The same rules are implemented in
 * resources/js/entries/tracking.js (browser → dataLayer / pixels) – keep both in sync
 * (tests: tests/Unit/Seo/EventPolicyTest.php and tests/Js/Seo/tracking.test.js).
 *
 * Rule: an analytics platform never receives names, e-mail addresses, phone numbers, plates, VINs, free text,
 * file names or anything typed by a visitor. Only allow-listed keys with short categorical values pass.
 */
final class EventPolicy
{
    public const EVENTS = [
        'generate_lead', 'form_start', 'form_step', 'form_submit', 'form_error',
        'phone_click', 'whatsapp_click', 'email_click', 'directions_click', 'social_click', 'cta_click',
        'appointment_request', 'claim_request', 'service_interaction', 'b2b_lead', 'quote_accepted', 'quote_rejected',
    ];

    public const PARAM_KEYS = [
        'form_key', 'form_name', 'step', 'step_name', 'service', 'service_slug', 'lead_type', 'location', 'link_type',
        'interaction', 'animation', 'item', 'position', 'variant', 'method', 'page_type', 'network', 'status',
        'has_photos', 'photo_count', 'event_id',
    ];

    public const MAX_VALUE_LENGTH = 80;

    public static function allowsEvent(mixed $name): bool
    {
        return is_string($name) && in_array($name, self::EVENTS, true);
    }

    /**
     * @param  array<array-key, mixed>  $params
     * @return array<string, scalar>
     */
    public static function scrub(array $params): array
    {
        $clean = [];

        foreach ($params as $key => $value) {
            if (! is_string($key) || ! in_array($key, self::PARAM_KEYS, true)) {
                continue;
            }

            if (is_bool($value)) {
                $clean[$key] = $value;

                continue;
            }

            if (is_int($value) || is_float($value)) {
                // Long digit runs are phone numbers / ids, not measurements.
                if (abs($value) < 1_000_000) {
                    $clean[$key] = $value;
                }

                continue;
            }

            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($value === '' || mb_strlen($value) > self::MAX_VALUE_LENGTH || self::looksLikePii($value)) {
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    public static function looksLikePii(string $value): bool
    {
        return (bool) preg_match(
            '/@'                                                              // e-mail
            .'|(?:\+|00)?\d(?:[\s().\-\/]*\d){6,}'                            // phone / long digit run (7+ digits)
            .'|(?<![A-Za-z0-9])(?:B|[A-Za-z]{2})[\s\-]?\d{2,3}[\s\-]?[A-Za-z]{3}(?![A-Za-z0-9])' // RO plate
            .'|(?<![A-Za-z0-9])(?=[A-HJ-NPR-Za-hj-npr-z0-9]*\d)[A-HJ-NPR-Za-hj-npr-z0-9]{17}(?![A-Za-z0-9])' // VIN
            .'/u',
            $value,
        );
    }
}
