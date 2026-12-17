<?php

namespace Database\Seeders\Content;

use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Content pages and the legal documents.
 *
 * Legal pages are complete Romanian documents built from the confirmed company identity. They are published with
 * `is_legal` and keep `needs_legal_review = true` as an internal badge: they were drafted without a lawyer.
 */
class PagesContentSeeder extends Seeder
{
    /** Date shown as "Ultima actualizare" on the seeded legal documents. */
    public const LEGAL_UPDATED = '17.12.2026';

    public function run(): void
    {
        foreach (ContentSource::load('pages') as $row) {
            Page::query()->firstOrCreate(['slug' => $row['slug']], [
                'title' => $row['title'],
                'template' => $row['template'] ?? 'default',
                'excerpt' => $row['excerpt'] ?? null,
                'body' => $row['body'] ?? null,
                'blocks' => $row['blocks'] ?? [],
                'is_published' => true,
                'published_at' => now(),
                'is_legal' => false,
                'needs_legal_review' => false,
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
            ]);
        }

        $tokens = self::legalTokens();

        foreach (ContentSource::load('legal') as $row) {
            Page::query()->firstOrCreate(['slug' => $row['slug']], [
                'title' => $row['title'],
                'template' => 'legal',
                'excerpt' => $row['excerpt'] ?? null,
                'body' => strtr($row['body'], $tokens),
                'blocks' => [],
                'is_published' => true,
                'published_at' => now(),
                'is_legal' => true,
                'needs_legal_review' => true,
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public static function legalTokens(): array
    {
        $company = CompanySettingsSeeder::COMPANY;
        $value = static fn (string $key): string => (string) (settings($key) ?: $company[$key] ?? '');

        $address = implode(', ', array_filter([
            $value('company.address'),
            $value('company.city'),
            $value('company.county') !== '' ? 'județul '.$value('company.county') : '',
            'România',
        ]));

        $site = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'plasticandglass.ro');
        $site = in_array($site, ['localhost', '127.0.0.1'], true) ? 'plasticandglass.ro' : preg_replace('/^www\./', '', $site);

        return array_map(static fn (string $text): string => e($text), [
            '{{legal_name}}' => $value('company.legal_name'),
            '{{brand}}' => (string) (settings('company.name') ?: 'Plastic and Glass'),
            '{{cui}}' => $value('company.cui'),
            '{{reg_com}}' => $value('company.reg_com'),
            '{{euid}}' => $value('company.euid'),
            '{{address}}' => $address,
            '{{email}}' => $value('company.email'),
            '{{phone}}' => $value('company.phone'),
            '{{site}}' => (string) $site,
            '{{session_cookie}}' => (string) config('session.cookie'),
            '{{updated}}' => self::LEGAL_UPDATED,
        ]);
    }
}
