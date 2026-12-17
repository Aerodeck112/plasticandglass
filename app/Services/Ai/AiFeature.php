<?php

namespace App\Services\Ai;

/**
 * Catalogue of AI features (used for feature flags, budgets and usage accounting).
 *
 * Any module may pass its own feature string to AiManager::generate(); it is mapped onto one of these
 * flags by {@see self::flagFor()} (unknown features are governed by the master switch only).
 */
final class AiFeature
{
    public const PUBLIC_ASSISTANT = 'public_assistant';

    public const ADMIN_ASSISTANT = 'admin_assistant';

    public const PHOTO_ANALYSIS = 'photo_analysis';

    public const DOCUMENT_EXTRACTION = 'document_extraction';

    public const B2B_DRAFTS = 'b2b_drafts';

    public const EMAIL_DRAFTS = 'email_drafts';

    public const BLOG_DRAFTS = 'blog_drafts';

    public const CONNECTION_TEST = 'connection_test';

    /** Feature => settings key of its on/off flag. */
    public const FLAGS = [
        self::PUBLIC_ASSISTANT => 'ai.public_assistant_enabled',
        self::ADMIN_ASSISTANT => 'ai.admin_assistant_enabled',
        self::PHOTO_ANALYSIS => 'ai.photo_analysis_enabled',
        self::DOCUMENT_EXTRACTION => 'ai.document_extraction_enabled',
        self::B2B_DRAFTS => 'ai.b2b_drafts_enabled',
        self::EMAIL_DRAFTS => 'ai.email_drafts_enabled',
        self::BLOG_DRAFTS => 'ai.blog_drafts_enabled',
    ];

    /** Features served on the public channel (public model, no admin user). */
    public const PUBLIC_FEATURES = [self::PUBLIC_ASSISTANT, self::PHOTO_ANALYSIS];

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return array_keys(self::FLAGS);
    }

    public static function label(string $feature): string
    {
        $key = 'ai.features.'.$feature;
        $label = __($key);

        return $label === $key ? $feature : $label;
    }

    /**
     * Map a free-form feature string (as passed by other modules) to the flag that governs it.
     */
    public static function flagFor(string $feature): ?string
    {
        $feature = strtolower($feature);

        if (isset(self::FLAGS[$feature])) {
            return $feature;
        }

        $prefixes = [
            'public' => self::PUBLIC_ASSISTANT,
            'photo' => self::PHOTO_ANALYSIS,
            'document' => self::DOCUMENT_EXTRACTION,
            'extraction' => self::DOCUMENT_EXTRACTION,
            'b2b' => self::B2B_DRAFTS,
            'prospect' => self::B2B_DRAFTS,
            'proposal' => self::B2B_DRAFTS,
            'email' => self::EMAIL_DRAFTS,
            'campaign' => self::EMAIL_DRAFTS,
            'newsletter' => self::EMAIL_DRAFTS,
            'blog' => self::BLOG_DRAFTS,
            'post' => self::BLOG_DRAFTS,
            'article' => self::BLOG_DRAFTS,
            'admin' => self::ADMIN_ASSISTANT,
            'crm' => self::ADMIN_ASSISTANT,
            'lead' => self::ADMIN_ASSISTANT,
            'quote' => self::ADMIN_ASSISTANT,
            'report' => self::ADMIN_ASSISTANT,
            'seo' => self::ADMIN_ASSISTANT,
        ];

        foreach ($prefixes as $prefix => $flag) {
            if (str_starts_with($feature, $prefix)) {
                return $flag;
            }
        }

        return null;
    }
}
