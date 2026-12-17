<?php

namespace Database\Seeders;

use App\Models\AiKnowledgeEntry;
use Illuminate\Database\Seeder;

/**
 * Generic, company-neutral process knowledge for the AI assistant.
 *
 * Contains NO prices, durations, guarantees, insurer names or company facts. Every entry is created unpublished and
 * flagged "needs review": the company must read, adapt and publish it before the assistant may use it.
 * Idempotent (keyed by source_key); never overwrites an existing entry.
 */
class AiKnowledgeSeeder extends Seeder
{
    public const SOURCE = 'seed';

    public const ENTRIES = [
        [
            'key' => 'seed:quote-request',
            'title' => 'Cum funcționează o cerere de ofertă',
            'category' => 'proces',
            'keywords' => 'oferta deviz cerere pret estimare cost',
            'content' => "O cerere de ofertă se trimite prin formularul de pe site sau prin datele de contact afișate pe site.\n\n"
                ."Pași generali:\n"
                ."1. Clientul descrie lucrarea dorită și datele de bază ale autovehiculului (marcă, model, an).\n"
                ."2. Dacă este cazul, atașează fotografii clare ale zonei afectate.\n"
                ."3. Un consultant analizează solicitarea și, dacă lipsesc informații, cere detalii suplimentare.\n"
                ."4. Clientul primește o ofertă. Oferta se stabilește doar după evaluarea solicitării de către un consultant.\n\n"
                .'Asistentul virtual nu poate comunica prețuri sau termene; acestea sunt stabilite exclusiv de un consultant, în ofertă.',
        ],
        [
            'key' => 'seed:claim-file-steps',
            'title' => 'Pașii generali ai unui dosar de daună la un service',
            'category' => 'daune',
            'keywords' => 'dauna dosar asigurare casco rca constatare reparatie',
            'content' => "În general, repararea unui autovehicul pe baza unui dosar de daună parcurge următorii pași:\n\n"
                ."1. Deschiderea dosarului de daună la asigurător (avizarea daunei) și constatarea pagubelor.\n"
                ."2. Prezentarea autovehiculului la service împreună cu documentele dosarului.\n"
                ."3. Evaluarea reparației de către service și, dacă apar elemente suplimentare, solicitarea unei reconstatări.\n"
                ."4. Efectuarea reparației după acceptul necesar.\n"
                ."5. Recepția autovehiculului și închiderea dosarului.\n\n"
                .'Documentele necesare și condițiile concrete diferă de la caz la caz și sunt stabilite de asigurător și de polița fiecărui client. '
                .'Asistentul virtual nu poate confirma dacă o daună este acoperită și nu poate interpreta condițiile unei polițe; pentru detalii, un consultant preia solicitarea.',
        ],
        [
            'key' => 'seed:useful-photos',
            'title' => 'Ce fotografii ajută la o evaluare orientativă',
            'category' => 'proces',
            'keywords' => 'poze fotografii imagini evaluare foto',
            'content' => "Pentru o evaluare orientativă sunt utile:\n\n"
                ."- o fotografie de ansamblu a autovehiculului, din care se vede zona afectată;\n"
                ."- una sau două fotografii apropiate ale zonei afectate, din unghiuri diferite;\n"
                ."- o fotografie cu un obiect de referință pentru dimensiune (de exemplu o monedă), în cazul loviturilor mici în parbriz;\n"
                ."- fotografii făcute la lumină naturală, fără reflexii puternice și fără blitz, cu suprafața curată.\n\n"
                .'Fotografiile permit doar o apreciere orientativă. Evaluarea finală se face întotdeauna de un specialist, la fața locului.',
        ],
        [
            'key' => 'seed:windshield-repair-vs-replace',
            'title' => 'Parbriz: reparare sau înlocuire – criterii generale',
            'category' => 'parbrize',
            'keywords' => 'parbriz ciobitura fisura crapatura reparare inlocuire geam',
            'content' => "Dacă un parbriz poate fi reparat sau trebuie înlocuit depinde, în general, de:\n\n"
                ."- tipul deteriorării (ciobitură / impact punctiform sau fisură);\n"
                ."- dimensiunea deteriorării;\n"
                ."- poziția ei (în câmpul vizual al șoferului, aproape de marginea parbrizului, în zona senzorilor sau a camerelor);\n"
                ."- adâncimea deteriorării și starea generală a parbrizului.\n\n"
                .'Aceste criterii sunt orientative. Decizia între reparare și înlocuire o ia un specialist, după ce examinează parbrizul. '
                .'Asistentul virtual nu poate stabili din descriere sau din fotografii dacă un parbriz se poate repara și nu se poate pronunța asupra siguranței în circulație.',
        ],
    ];

    public function run(): void
    {
        foreach (self::ENTRIES as $order => $entry) {
            if (AiKnowledgeEntry::query()->where('source_key', $entry['key'])->exists()) {
                continue;
            }

            AiKnowledgeEntry::query()->create([
                'title' => $entry['title'],
                'category' => $entry['category'],
                'content' => $entry['content'],
                'keywords' => $entry['keywords'],
                'is_published' => false,
                'needs_review' => true,
                'sort_order' => 10 + $order,
                'source' => self::SOURCE,
                'source_key' => $entry['key'],
            ]);
        }
    }
}
