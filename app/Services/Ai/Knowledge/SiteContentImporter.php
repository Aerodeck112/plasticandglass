<?php

namespace App\Services\Ai\Knowledge;

use App\Models\AiKnowledgeEntry;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Service;

/**
 * Builds / refreshes knowledge entries from content that is already public on the site:
 * published services, FAQs, (non-legal) pages and the company data from settings.
 *
 * Generated entries carry source = "site" and a source_key ("service:12", "faq:3", "page:5", "company") so that a refresh
 * updates them in place. Entries edited by hand afterwards (updated_by set) are never overwritten.
 */
class SiteContentImporter
{
    public const SOURCE = 'site';

    public const CATEGORY_LABELS = [
        'service' => 'servicii',
        'faq' => 'intrebari-frecvente',
        'page' => 'pagini',
        'company' => 'companie',
    ];

    /** Company settings that may be shared with visitors (public contact data only). */
    public const COMPANY_FIELDS = [
        'name' => 'Denumire',
        'phone' => 'Telefon',
        'phone_alt' => 'Telefon alternativ',
        'whatsapp' => 'WhatsApp',
        'email' => 'E-mail',
        'address' => 'Adresă',
        'city' => 'Localitate',
        'county' => 'Județ',
        'postal_code' => 'Cod poștal',
        'schedule' => 'Program',
        'website' => 'Website',
        'maps_url' => 'Hartă',
    ];

    public function __construct(protected TextNormalizer $normalizer) {}

    /**
     * @return array{created: int, updated: int, kept: int, unpublished: int}
     */
    public function import(?int $userId = null): array
    {
        $stats = ['created' => 0, 'updated' => 0, 'kept' => 0, 'unpublished' => 0];
        $seen = [];

        $documents = [];

        foreach (Service::query()->published()->ordered()->get() as $service) {
            $documents[] = self::serviceDocument($service, $this->normalizer) + ['key' => 'service:'.$service->getKey(), 'category' => self::CATEGORY_LABELS['service']];
        }

        foreach (Faq::query()->published()->ordered()->get() as $faq) {
            $documents[] = self::faqDocument($faq, $this->normalizer) + ['key' => 'faq:'.$faq->getKey(), 'category' => self::CATEGORY_LABELS['faq']];
        }

        foreach (Page::query()->published()->where('is_legal', false)->get() as $page) {
            $text = trim($this->normalizer->plain($page->excerpt)."\n\n".$this->normalizer->plain($page->body)."\n\n".self::flatten($page->blocks, $this->normalizer));

            $documents[] = [
                'key' => 'page:'.$page->getKey(),
                'title' => (string) $page->title,
                'category' => self::CATEGORY_LABELS['page'],
                'text' => $text,
                'keywords' => null,
            ];
        }

        $company = self::companyText();

        if ($company !== '') {
            $documents[] = [
                'key' => 'company',
                'title' => 'Date de contact și program',
                'category' => self::CATEGORY_LABELS['company'],
                'text' => $company,
                'keywords' => 'contact telefon adresa program orar email',
            ];
        }

        foreach ($documents as $order => $document) {
            if (trim($document['text']) === '') {
                continue;
            }

            $seen[] = $document['key'];
            $entry = AiKnowledgeEntry::query()->where('source_key', $document['key'])->first();

            if ($entry === null) {
                AiKnowledgeEntry::query()->create([
                    'title' => mb_substr($document['title'], 0, 255),
                    'category' => $document['category'],
                    'content' => $document['text'],
                    'keywords' => $document['keywords'] ? mb_substr($document['keywords'], 0, 500) : null,
                    'is_published' => true,
                    'needs_review' => false,
                    'sort_order' => 100 + $order,
                    'source' => self::SOURCE,
                    'source_key' => $document['key'],
                ]);
                $stats['created']++;

                continue;
            }

            // Hand-edited entries stay untouched.
            if ($entry->updated_by !== null) {
                $stats['kept']++;

                continue;
            }

            if ($entry->content !== $document['text'] || $entry->title !== $document['title']) {
                $entry->update(['title' => mb_substr($document['title'], 0, 255), 'content' => $document['text']]);
                $stats['updated']++;
            } else {
                $stats['kept']++;
            }
        }

        // Source content no longer public → the generated copy must not be used any more.
        $stale = AiKnowledgeEntry::query()
            ->where('source', self::SOURCE)
            ->whereNotNull('source_key')
            ->whereNotIn('source_key', $seen)
            ->where('is_published', true)
            ->get();

        foreach ($stale as $entry) {
            $entry->update(['is_published' => false, 'needs_review' => true]);
            $stats['unpublished']++;
        }

        audit('ai_knowledge.imported_from_site', null, $stats + ['user_id' => $userId]);

        return $stats;
    }

    /**
     * @return array{id: string, title: string, category: ?string, text: string, keywords: ?string}
     */
    public static function serviceDocument(Service $service, TextNormalizer $normalizer): array
    {
        $parts = array_filter([
            $normalizer->plain($service->excerpt),
            $normalizer->plain($service->body),
            self::labelled('Etape', $service->process_steps, $normalizer),
            self::labelled('Beneficii', $service->benefits, $normalizer),
            self::labelled('Întrebări frecvente', $service->faqs, $normalizer),
        ]);

        return [
            'id' => 'service:'.$service->getKey(),
            'title' => (string) $service->title,
            'category' => self::CATEGORY_LABELS['service'],
            'text' => trim(implode("\n\n", $parts)),
            'keywords' => trim(($service->short_title ?? '').' '.($service->category ?? '')) ?: null,
        ];
    }

    /**
     * @return array{id: string, title: string, category: ?string, text: string, keywords: ?string}
     */
    public static function faqDocument(Faq $faq, TextNormalizer $normalizer): array
    {
        return [
            'id' => 'faq:'.$faq->getKey(),
            'title' => $normalizer->plain($faq->question),
            'category' => self::CATEGORY_LABELS['faq'],
            'text' => $normalizer->plain($faq->answer),
            'keywords' => $faq->category,
        ];
    }

    /**
     * Public company data from settings, one "Label: value" line per non-empty field.
     */
    public static function companyText(): string
    {
        $lines = [];

        foreach (self::COMPANY_FIELDS as $key => $label) {
            $value = settings('company.'.$key);

            if (is_array($value)) {
                $value = self::flatten($value, new TextNormalizer);
            }

            $value = trim((string) $value);

            if ($value !== '') {
                $lines[] = $label.': '.$value;
            }
        }

        return implode("\n", $lines);
    }

    protected static function labelled(string $label, mixed $value, TextNormalizer $normalizer): string
    {
        $text = self::flatten($value, $normalizer);

        return $text === '' ? '' : $label.":\n".$text;
    }

    /**
     * Flatten JSON content (steps, benefits, blocks …) into text lines, ignoring keys that are not prose.
     */
    public static function flatten(mixed $value, TextNormalizer $normalizer): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_scalar($value)) {
            return is_string($value) ? $normalizer->plain($value) : (string) $value;
        }

        $lines = [];

        foreach ((array) $value as $key => $item) {
            if (is_string($key) && preg_match('/(^|_)(id|icon|image|media|url|href|slug|type|variant|class|color|layout|key)$/i', $key)) {
                continue;
            }

            if (is_array($item)) {
                $nested = self::flatten($item, $normalizer);

                if ($nested !== '') {
                    $lines[] = array_is_list((array) $value) ? '- '.str_replace("\n", ' ', $nested) : $nested;
                }
            } elseif (is_string($item) && trim($item) !== '') {
                $lines[] = (array_is_list((array) $value) ? '- ' : '').$normalizer->plain($item);
            }
        }

        return trim(implode("\n", $lines));
    }
}
