<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Knowledge\KnowledgeRetriever;
use App\Services\Ai\Knowledge\TextNormalizer;
use PHPUnit\Framework\TestCase;

class KnowledgeRetrieverTest extends TestCase
{
    protected function retriever(): KnowledgeRetriever
    {
        return new KnowledgeRetriever(new TextNormalizer);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function documents(): array
    {
        return [
            ['id' => 'a', 'title' => 'Înlocuire parbriz', 'text' => 'Parbrizul fisurat se înlocuiește atunci când fisura este în câmpul vizual al șoferului.'],
            ['id' => 'b', 'title' => 'Vopsitorie auto', 'text' => 'Vopsim elemente de caroserie în cabină, după pregătirea suprafeței și potrivirea culorii.'],
            ['id' => 'c', 'title' => 'Dosar de daună', 'text' => 'Pentru un dosar de daună aveți nevoie de documentele mașinii și de constatarea asigurătorului.', 'keywords' => 'casco rca asigurare'],
            ['id' => 'd', 'title' => 'Program', 'text' => 'Programările se fac telefonic sau din formularul de pe site.'],
        ];
    }

    public function test_folding_is_diacritics_insensitive_and_drops_stop_words(): void
    {
        $normalizer = new TextNormalizer;

        $this->assertSame($normalizer->fold('ÎNLOCUIRE Parbriz șoferului'), $normalizer->fold('inlocuire parbriz soferului'));
        $this->assertSame($normalizer->terms('înlocuire parbriz'), $normalizer->terms('inlocuire PARBRIZ'));

        $terms = $normalizer->terms('Care este prețul pentru și de la parbriz?');
        foreach (['care', 'este', 'pentru', 'si', 'de', 'la'] as $stopWord) {
            $this->assertNotContains($stopWord, $terms);
        }
        $this->assertNotEmpty($terms);
    }

    public function test_ranks_the_matching_document_first_without_diacritics_in_the_query(): void
    {
        $results = $this->retriever()->rank('am o fisura in parbriz', $this->documents());

        $this->assertNotEmpty($results);
        $this->assertSame('Înlocuire parbriz', $results[0]['title']);
        $this->assertGreaterThan(0, $results[0]['score']);
    }

    public function test_keywords_and_inflected_forms_match(): void
    {
        $results = $this->retriever()->rank('cum fac cu asigurarea CASCO?', $this->documents());
        $this->assertSame('Dosar de daună', $results[0]['title']);

        $results = $this->retriever()->rank('vreau să vopsesc o aripă, faceți vopsitorie?', $this->documents());
        $this->assertSame('Vopsitorie auto', $results[0]['title']);
    }

    public function test_no_match_and_stop_word_only_queries_return_nothing(): void
    {
        $this->assertSame([], $this->retriever()->rank('și de la pentru', $this->documents()));
        $this->assertSame([], $this->retriever()->rank('elicopter submarin', $this->documents()));
        $this->assertSame([], $this->retriever()->rank('parbriz', []));
    }

    public function test_top_k_and_token_budget_are_respected(): void
    {
        $documents = [];
        for ($i = 0; $i < 12; $i++) {
            $documents[] = ['id' => 'doc'.$i, 'title' => 'Parbriz '.$i, 'text' => str_repeat('Informații generale despre parbriz și geamuri auto. ', 10)];
        }

        $retriever = $this->retriever();

        $this->assertCount(3, $retriever->rank('parbriz', $documents, 3, 100000));

        $normalizer = new TextNormalizer;
        $perChunk = $normalizer->estimateTokens($documents[0]['title'].$retriever->chunk($documents[0]['text'])[0]);
        $limited = $retriever->rank('parbriz', $documents, 10, $perChunk * 2 + 1);

        $this->assertCount(2, $limited);
    }

    public function test_long_texts_are_chunked(): void
    {
        $chunks = $this->retriever()->chunk(str_repeat('Propoziție de test despre caroserie. ', 120));

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(950, mb_strlen($chunk));
        }
    }
}
