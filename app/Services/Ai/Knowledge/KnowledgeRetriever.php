<?php

namespace App\Services\Ai\Knowledge;

use App\Models\AiKnowledgeEntry;
use App\Models\Faq;
use App\Models\Service;
use Throwable;

/**
 * Dependency-free BM25 keyword retrieval over what the assistant is allowed to answer from:
 * published knowledge entries + published services and FAQs of the site.
 *
 * Returns the top-K chunks that fit a token budget. No embeddings, no external service.
 */
class KnowledgeRetriever
{
    public const K1 = 1.5;

    public const B = 0.75;

    public const CHUNK_CHARS = 900;

    public const TITLE_WEIGHT = 3;

    public const KEYWORD_WEIGHT = 2;

    public function __construct(protected TextNormalizer $normalizer) {}

    /**
     * @return array<int, array{id: string, title: string, category: ?string, text: string, score: float, source: string}>
     */
    public function search(string $query, ?int $topK = null, ?int $tokenBudget = null): array
    {
        $topK ??= max(1, (int) settings('ai.knowledge_top_k', 5));
        $tokenBudget ??= max(200, (int) settings('ai.knowledge_token_budget', 1800));

        return $this->rank($query, $this->documents(), $topK, $tokenBudget);
    }

    /**
     * Rank arbitrary documents (exposed for unit tests).
     *
     * @param  array<int, array{id: string, title: string, category?: ?string, text: string, keywords?: ?string, source?: string}>  $documents
     * @return array<int, array{id: string, title: string, category: ?string, text: string, score: float, source: string}>
     */
    public function rank(string $query, array $documents, int $topK = 5, int $tokenBudget = 1800): array
    {
        $queryTerms = array_values(array_unique($this->normalizer->terms($query)));

        if ($queryTerms === [] || $documents === []) {
            return [];
        }

        // Index: one entry per chunk.
        $chunks = [];
        $documentFrequency = [];
        $totalLength = 0;

        foreach ($documents as $document) {
            $titleTerms = $this->normalizer->terms($document['title']);
            $keywordTerms = $this->normalizer->terms((string) ($document['keywords'] ?? ''));

            foreach ($this->chunk($document['text']) as $index => $text) {
                $terms = $this->normalizer->terms($text);

                // Title / keyword matches count more by repeating their terms.
                $weighted = array_merge(
                    $terms,
                    ...array_fill(0, self::TITLE_WEIGHT, $titleTerms),
                    ...array_fill(0, self::KEYWORD_WEIGHT, $keywordTerms),
                );

                if ($weighted === []) {
                    continue;
                }

                $frequencies = array_count_values($weighted);

                foreach (array_keys($frequencies) as $term) {
                    $documentFrequency[$term] = ($documentFrequency[$term] ?? 0) + 1;
                }

                $totalLength += count($weighted);

                $chunks[] = [
                    'id' => $document['id'].'#'.$index,
                    'title' => $document['title'],
                    'category' => $document['category'] ?? null,
                    'text' => $text,
                    'source' => $document['source'] ?? 'knowledge',
                    'tf' => $frequencies,
                    'length' => count($weighted),
                ];
            }
        }

        $count = count($chunks);

        if ($count === 0) {
            return [];
        }

        $averageLength = $totalLength / $count;
        $scored = [];

        foreach ($chunks as $chunk) {
            $score = 0.0;

            foreach ($queryTerms as $term) {
                $tf = $chunk['tf'][$term] ?? 0;

                if ($tf === 0) {
                    continue;
                }

                $df = $documentFrequency[$term] ?? 0;
                $idf = log(1 + ($count - $df + 0.5) / ($df + 0.5));
                $score += $idf * ($tf * (self::K1 + 1)) / ($tf + self::K1 * (1 - self::B + self::B * $chunk['length'] / $averageLength));
            }

            if ($score > 0) {
                unset($chunk['tf'], $chunk['length']);
                $scored[] = $chunk + ['score' => round($score, 4)];
            }
        }

        usort($scored, fn (array $a, array $b): int => [$b['score'], $a['id']] <=> [$a['score'], $b['id']]);

        // Take the best chunks that fit the token budget.
        $selected = [];
        $used = 0;

        foreach ($scored as $chunk) {
            if (count($selected) >= $topK) {
                break;
            }

            $tokens = $this->normalizer->estimateTokens($chunk['title'].$chunk['text']);

            if ($used + $tokens > $tokenBudget) {
                continue;
            }

            $used += $tokens;
            $selected[] = $chunk;
        }

        return $selected;
    }

    /**
     * Everything the assistant may answer from, as plain-text documents.
     *
     * @return array<int, array{id: string, title: string, category: ?string, text: string, keywords: ?string, source: string}>
     */
    public function documents(): array
    {
        $documents = [];
        $siteKeys = [];

        try {
            foreach (AiKnowledgeEntry::query()->published()->ordered()->get() as $entry) {
                if ($entry->source_key) {
                    $siteKeys[$entry->source_key] = true;
                }

                $documents[] = [
                    'id' => 'kb:'.$entry->getKey(),
                    'title' => (string) $entry->title,
                    'category' => $entry->category,
                    'text' => $this->normalizer->plain($entry->content),
                    'keywords' => $entry->keywords,
                    'source' => 'knowledge',
                ];
            }

            // Published site content is always allowed, even before it was imported into the knowledge base.
            // Imported copies (matching source_key, published or not) take precedence so admins can curate them.
            $curated = AiKnowledgeEntry::query()->whereNotNull('source_key')->pluck('source_key')->flip()->all() + $siteKeys;

            foreach (Service::query()->published()->ordered()->get() as $service) {
                if (isset($curated['service:'.$service->getKey()])) {
                    continue;
                }

                $documents[] = SiteContentImporter::serviceDocument($service, $this->normalizer) + ['source' => 'service'];
            }

            foreach (Faq::query()->published()->ordered()->get() as $faq) {
                if (isset($curated['faq:'.$faq->getKey()])) {
                    continue;
                }

                $documents[] = SiteContentImporter::faqDocument($faq, $this->normalizer) + ['source' => 'faq'];
            }
        } catch (Throwable $e) {
            report($e);
        }

        return array_values(array_filter($documents, fn (array $d): bool => trim($d['text']) !== ''));
    }

    /**
     * Split text into paragraph-aligned chunks of roughly CHUNK_CHARS characters.
     *
     * @return array<int, string>
     */
    public function chunk(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        if (mb_strlen($text) <= self::CHUNK_CHARS) {
            return [$text];
        }

        $chunks = [];
        $current = '';

        foreach (preg_split('/\n{2,}|(?<=[.!?])\s+/u', $text) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            while (mb_strlen($part) > self::CHUNK_CHARS) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }

                $chunks[] = mb_substr($part, 0, self::CHUNK_CHARS);
                $part = mb_substr($part, self::CHUNK_CHARS);
            }

            if ($current !== '' && mb_strlen($current) + mb_strlen($part) + 1 > self::CHUNK_CHARS) {
                $chunks[] = $current;
                $current = $part;
            } else {
                $current = $current === '' ? $part : $current.' '.$part;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
