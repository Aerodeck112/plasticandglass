<?php

namespace Database\Seeders\Dev;

use App\Enums\PostStatus;
use App\Models\BeforeAfter;
use App\Models\Faq;
use App\Models\GalleryAlbum;
use App\Models\GalleryItem;
use App\Models\HomeSection;
use App\Models\Media;
use App\Models\Page;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Service;
use App\Models\Slide;
use App\Services\Media\MediaManager;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * DEV ONLY – minimal content so every public template renders while the site is being built / screenshotted.
 * Never part of DatabaseSeeder; run explicitly:  php artisan db:seed --class="Database\Seeders\Dev\SiteDemoSeeder"
 *
 * Uses only the authentic workshop photos from the legacy audit (licence verdict "autentic" / "probabil autentic").
 * Texts are neutral descriptions of the services – no prices, no reviews, no insurer names. Contact settings are NOT set here.
 */
class SiteDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('SiteDemoSeeder is a development seeder and must not run in production.');
        }

        $photos = $this->photos();

        $services = [];
        foreach ([
            ['inlocuire-parbrize', 'Parbrize: reparație și înlocuire', 'Parbrize', 'windshield', 'Reparăm cioburile mici și înlocuim parbrizele fisurate, cu montaj în atelier sau la sediul clientului.'],
            ['reparatii-bare-protectie', 'Reparații bare de protecție', 'Bare de protecție', 'bumper', 'Sudură de plastic, refacerea formei și vopsire pentru bare fisurate, zgâriate sau deformate.'],
            ['tinichigerie-auto', 'Tinichigerie auto', 'Tinichigerie', 'bodywork', 'Îndreptăm sau înlocuim elementele de caroserie lovite: aripi, uși, capote, praguri.'],
            ['vopsitorie-auto', 'Vopsitorie auto', 'Vopsitorie', 'bodywork', 'Pregătirea suprafeței, vopsire în cabină și finisaj lucios sau mat, pe element sau integral.'],
            ['diagnoza-auto', 'Diagnoză computerizată', 'Diagnoză', 'diagnostic', 'Citim codurile de eroare și valorile în timp real înainte de a stabili reparația.'],
            ['constatare-auto', 'Constatare auto', 'Constatare', null, 'Evaluăm avariile și întocmim devizul de reparație pentru dosarul de daună.'],
        ] as $i => [$slug, $title, $short, $animation, $excerpt]) {
            $services[$slug] = Service::query()->updateOrCreate(['slug' => $slug], [
                'title' => $title,
                'short_title' => $short,
                'excerpt' => $excerpt,
                'animation' => $animation,
                'body' => '<p>'.$excerpt.'</p><h2>Cum decurge</h2><p>Începem cu o evaluare a mașinii, pe baza fotografiilor trimise sau direct în atelier. Îți comunicăm ce lucrări sunt necesare și stabilim împreună o programare.</p><ul><li>Evaluare înainte de începerea lucrării</li><li>Deviz comunicat înainte de programare</li><li>Verificare la predare</li></ul>',
                'process_steps' => [
                    ['title' => 'Evaluare', 'description' => 'Analizăm fotografiile sau mașina în atelier.'],
                    ['title' => 'Deviz', 'description' => 'Primești lista lucrărilor necesare.'],
                    ['title' => 'Programare', 'description' => 'Stabilim data intrării în atelier.'],
                    ['title' => 'Execuție', 'description' => 'Lucrarea este executată conform devizului.'],
                    ['title' => 'Predare', 'description' => 'Verifici lucrarea împreună cu noi.'],
                ],
                'benefits' => [
                    ['title' => 'Evaluare pe bază de fotografii', 'description' => 'Știi la ce să te aștepți înainte de a veni la atelier.'],
                    ['title' => 'Garanție pentru lucrările executate', 'description' => 'Condițiile sunt menționate în documentele lucrării.'],
                    ['title' => 'Materiale certificate', 'description' => 'Folosim materiale potrivite fiecărui tip de lucrare.'],
                ],
                'faqs' => [
                    ['question' => 'Cât durează lucrarea?', 'answer' => 'Durata depinde de amploarea avariei și de disponibilitatea pieselor. O estimare primești odată cu devizul.'],
                    ['question' => 'Pot trimite fotografii înainte?', 'answer' => 'Da. Fotografiile ne ajută să facem o primă evaluare înainte de programare.'],
                ],
                'show_on_home' => true,
                'sort_order' => $i,
                'is_published' => true,
            ]);
        }

        foreach ([
            ['inlocuire-parbrize', 'Parbriz lovit? Îl evaluăm înainte să se întindă fisura', 'Reparăm cioburile mici și înlocuim parbrizele care nu mai pot fi reparate.', 'Solicită evaluarea parbrizului'],
            ['tinichigerie-auto', 'Caroserie readusă la formă', 'Îndreptăm sau înlocuim elementele lovite și refacem vopseaua.', 'Vezi tinichigeria'],
            ['reparatii-bare-protectie', 'Bara fisurată se poate repara', 'Sudură de plastic, refacerea formei și vopsire în culoarea mașinii.', 'Vezi reparațiile de bare'],
            ['diagnoza-auto', 'Aflăm cauza înainte de a demonta', 'Diagnoză computerizată pentru modulele electronice ale mașinii.', 'Programează o diagnoză'],
        ] as $i => [$slug, $title, $subtitle, $cta]) {
            Slide::query()->updateOrCreate(['title' => $title], [
                'subtitle' => $subtitle,
                'cta_label' => $cta,
                'cta_url' => '/servicii/'.$slug,
                'secondary_cta_label' => 'Cere ofertă',
                'secondary_cta_url' => '/cerere-oferta',
                'service_id' => $services[$slug]->id,
                'sort_order' => $i,
                'is_active' => true,
            ]);
        }

        $sections = [
            'services' => ['Ce reparăm', 'De la un ciob în parbriz până la refacerea completă a unui element de caroserie.', []],
            'insurance' => [null, null, [
                'text' => 'Te ajutăm cu evaluarea avariilor și cu devizul de reparație pentru dosarul tău.',
                'items' => [
                    ['title' => 'Fotografii și documente', 'text' => 'Le încarci online, de pe telefon.', 'icon' => 'camera'],
                    ['title' => 'Evaluare și deviz', 'text' => 'Îți spunem ce se repară și ce se înlocuiește.', 'icon' => 'claim'],
                    ['title' => 'Programare', 'text' => 'Stabilim data intrării în atelier.', 'icon' => 'calendar'],
                ],
            ]],
            'interactive' => ['Vezi cum decurge o reparație', 'Patru intervenții explicate pas cu pas. Derulează, trage de cursor sau alege o etapă.', []],
            'before_after' => ['Înainte și după', 'Trage de cursor pentru a compara.', []],
            'workshop' => ['Atelierul nostru', null, [
                'text' => 'Fotografii făcute în atelier, în timpul lucrărilor.',
                'media_ids' => array_slice(array_map(fn (Media $m) => $m->id, $photos), 0, 5),
                'items' => [
                    ['title' => 'Cabină de vopsit', 'text' => 'Vopsirea și uscarea se fac în mediu controlat.', 'icon' => 'paint'],
                    ['title' => 'Lucrări de caroserie', 'text' => 'Îndreptare, înlocuire de elemente, pregătire pentru vopsit.', 'icon' => 'bodywork'],
                ],
            ]],
            'process' => ['Cum lucrăm', null, ['items' => [
                ['title' => 'Ne scrii', 'text' => 'Descrii problema și atașezi fotografii.'],
                ['title' => 'Evaluăm', 'text' => 'Revenim cu lucrările necesare.'],
                ['title' => 'Programăm', 'text' => 'Alegem împreună data.'],
                ['title' => 'Reparăm', 'text' => 'Executăm lucrarea în atelier.'],
                ['title' => 'Predăm mașina', 'text' => 'Verifici rezultatul la predare.'],
            ]]],
            'advantages' => ['De ce să lucrezi cu noi', null, ['items' => [
                ['title' => 'Consultanță gratuită', 'text' => 'Prima evaluare, pe bază de fotografii, nu te costă nimic.', 'icon' => 'handshake'],
                ['title' => 'Garanție pentru lucrări', 'text' => 'Lucrările executate au garanție, în condițiile din documentele reparației.', 'icon' => 'shield'],
                ['title' => 'Materiale certificate', 'text' => 'Vopsele, grunduri și adezivi potriviți fiecărei lucrări.', 'icon' => 'layers'],
                ['title' => 'Montaj parbriz la sediul tău', 'text' => 'Pentru înlocuirea parbrizului ne putem deplasa la client.', 'icon' => 'van'],
                ['title' => 'Decontare directă', 'text' => 'Cu asigurătorul, în condițiile aplicabile fiecărui dosar de daună.', 'icon' => 'claim'],
                ['title' => 'Tot traseul într-un loc', 'text' => 'Constatare, tinichigerie, vopsitorie și geamuri.', 'icon' => 'tools'],
            ]]],
            'portfolio' => ['Lucrări recente', null, []],
            'fleets' => ['Pentru companii și flote auto', null, [
                'text' => 'Preluăm reparațiile de caroserie și geamuri pentru vehiculele firmei tale.',
                'items' => [
                    ['title' => 'Programări grupate', 'text' => 'Cât mai puține vehicule oprite simultan.', 'icon' => 'calendar'],
                    ['title' => 'Un singur punct de contact', 'text' => 'Devize și stadiul lucrărilor, către aceeași persoană.', 'icon' => 'user'],
                ],
            ]],
            'reviews' => ['Ce spun clienții', null, []],
            'faq' => ['Întrebări frecvente', null, []],
            'quick_quote' => ['Cere o ofertă rapidă', 'Durează două minute.', [
                'items' => [
                    ['title' => 'Atașezi fotografii', 'text' => 'Direct de pe telefon.', 'icon' => 'camera'],
                    ['title' => 'Primești o evaluare', 'text' => 'Te contactăm cu pașii următori.', 'icon' => 'check'],
                ],
            ]],
            'contact_map' => ['Unde ne găsești', null, []],
        ];
        $order = 0;
        foreach ($sections as $key => [$title, $subtitle, $content]) {
            HomeSection::query()->updateOrCreate(['key' => $key], [
                'title' => $title, 'subtitle' => $subtitle, 'content' => $content, 'is_visible' => true, 'sort_order' => $order++,
            ]);
        }

        foreach ([
            ['despre-noi', 'Despre noi', 'Un atelier de tinichigerie, vopsitorie și geamuri auto.', false],
            ['reparatii-prin-asigurare', 'Reparații prin asigurare', 'Cum decurge o reparație atunci când ai o daună acoperită de o poliță.', false],
            ['dosare-de-dauna', 'Dosare de daună', 'Ce presupune un dosar de daună și cum te putem ajuta.', false],
            ['solutii-pentru-companii', 'Soluții pentru companii', 'Reparații de caroserie și geamuri pentru vehiculele firmei.', false],
            ['flote-auto', 'Flote auto', 'Întreținerea caroseriei pentru flote, cu programări grupate.', false],
            ['politica-de-confidentialitate', 'Politica de confidențialitate', 'Cum prelucrăm datele cu caracter personal.', true],
            ['termeni-si-conditii', 'Termeni și condiții', 'Condițiile de utilizare a site-ului.', true],
        ] as [$slug, $title, $excerpt, $legal]) {
            Page::query()->updateOrCreate(['slug' => $slug], [
                'title' => $title,
                'excerpt' => $excerpt,
                'body' => '<h2>'.$title.'</h2><p>'.$excerpt.' Textul acestei pagini se editează din administrare.</p><p>Pentru detalii care țin de situația ta, scrie-ne prin pagina de contact.</p><h3>Informații suplimentare</h3><ul><li>Conținut demonstrativ pentru mediul de dezvoltare.</li><li>Va fi înlocuit de conținutul final.</li></ul>',
                'template' => $legal ? 'legal' : 'default',
                'is_legal' => $legal,
                'needs_legal_review' => $legal,
                'is_published' => true,
            ]);
        }

        foreach ([
            ['Pot trimite fotografii pentru o evaluare?', 'Da. Fotografiile clare, făcute din mai multe unghiuri, ne ajută să facem o primă evaluare.', null],
            ['Cât durează o reparație?', 'Depinde de amploarea avariei și de disponibilitatea pieselor. Primești o estimare odată cu devizul.', null],
            ['Trebuie să fac programare?', 'Da, lucrăm pe bază de programare, ca să putem rezerva timpul necesar lucrării.', null],
            ['Ce documente îmi trebuie pentru un dosar de daună?', 'De regulă: talonul, polița, documentul de constatare și actul de identitate. Lista exactă o stabilește asigurătorul.', 'Asigurare'],
            ['Se poate deconta reparația direct cu asigurătorul?', 'Da, în condițiile aplicabile fiecărui dosar de daună. Îți confirmăm după ce vedem documentele.', 'Asigurare'],
            ['Orice ciob de parbriz poate fi reparat?', 'Nu. Depinde de mărimea, tipul și poziția loviturii. Unele parbrize trebuie înlocuite.', 'Parbrize'],
        ] as $i => [$question, $answer, $category]) {
            Faq::query()->updateOrCreate(['question' => $question], [
                'answer' => $answer, 'category' => $category, 'sort_order' => $i, 'is_published' => true,
            ]);
        }

        if (count($photos) >= 8) {
            $album = GalleryAlbum::query()->updateOrCreate(['slug' => 'atelier'], [
                'title' => 'Din atelier', 'description' => 'Fotografii făcute în timpul lucrărilor.', 'is_published' => true,
                'cover_media_id' => $photos[0]->id,
            ]);
            foreach ($photos as $i => $photo) {
                GalleryItem::query()->updateOrCreate(['album_id' => $album->id, 'media_id' => $photo->id], ['sort_order' => $i]);
            }

            foreach ([
                ['reparatie-caroserie-1', 'Reparație de caroserie', 'tinichigerie-auto', 5],
                ['vopsire-element-1', 'Vopsire de element', 'vopsitorie-auto', 6],
                ['reparatie-bara-1', 'Reparație de bară', 'reparatii-bare-protectie', 7],
                ['lucrare-atelier-4', 'Lucrare în atelier', 'tinichigerie-auto', 8],
            ] as [$slug, $title, $service, $index]) {
                $cover = $photos[$index % count($photos)];
                PortfolioItem::query()->updateOrCreate(['slug' => $slug], [
                    'title' => $title,
                    'summary' => 'Fotografie din atelier. Descrierea lucrării se completează din administrare.',
                    'body' => '<p>Descrierea lucrării se completează din administrare.</p>',
                    'service_id' => $services[$service]->id,
                    'cover_media_id' => $cover->id,
                    'gallery' => array_map(fn (Media $m) => $m->id, array_slice($photos, 9, 5)),
                    'is_published' => true,
                ]);
            }
        }

        $pair = $this->beforeAfterPair();
        if ($pair) {
            BeforeAfter::query()->updateOrCreate(['title' => 'Element de caroserie refăcut'], [
                'description' => 'Fotografii din arhiva atelierului.',
                'service_id' => $services['tinichigerie-auto']->id,
                'before_media_id' => $pair[0]->id,
                'after_media_id' => $pair[1]->id,
                'is_illustrative' => false,
                'is_published' => true,
            ]);
        }

        $category = PostCategory::query()->updateOrCreate(['slug' => 'sfaturi'], ['name' => 'Sfaturi']);
        foreach ([
            ['ce-faci-cand-ai-un-ciob-in-parbriz', 'Ce faci când ai un ciob în parbriz'],
            ['cum-pregatesti-fotografiile-pentru-evaluare', 'Cum pregătești fotografiile pentru o evaluare'],
            ['pasii-unui-dosar-de-dauna', 'Pașii unui dosar de daună, pe scurt'],
        ] as $i => [$slug, $title]) {
            Post::query()->updateOrCreate(['slug' => $slug], [
                'title' => $title,
                'excerpt' => 'Articol demonstrativ pentru mediul de dezvoltare.',
                'body' => '<p>Articol demonstrativ pentru mediul de dezvoltare. Conținutul final se scrie din administrare.</p><h2>Ce urmează</h2><p>Textul de aici arată cum sunt formatate titlurile, paragrafele și listele într-un articol.</p><ul><li>Primul punct</li><li>Al doilea punct</li></ul>',
                'category_id' => $category->id,
                'cover_media_id' => $photos[($i + 2) % max(1, count($photos))]->id ?? null,
                'status' => PostStatus::Published,
                'published_at' => now()->subDays(3 + $i),
            ]);
        }
    }

    /**
     * Authentic workshop photos from the legacy audit → Media (with responsive variants). Idempotent by folder + filename.
     *
     * @return list<Media>
     */
    private function photos(): array
    {
        $images = json_decode((string) @file_get_contents(base_path('migration/legacy-site/data/images.json')), true) ?: [];
        $manager = app(MediaManager::class);
        $out = [];

        foreach ($images as $image) {
            if (($image['category'] ?? '') !== 'foto-atelier' || ($image['origin'] ?? '') !== 'autentic') {
                continue;
            }
            $out[] = $this->import($manager, base_path('migration/legacy-site/'.$image['local_path']), 'dev-site');
        }

        return array_values(array_filter($out));
    }

    /**
     * @return array{0: Media, 1: Media}|null
     */
    private function beforeAfterPair(): ?array
    {
        $manager = app(MediaManager::class);
        $before = $this->import($manager, base_path('migration/legacy-site/assets/uploads/2024/04/Untitled-design-84.png'), 'dev-site');
        $after = $this->import($manager, base_path('migration/legacy-site/assets/uploads/2024/04/Untitled-design-85.png'), 'dev-site');

        return $before && $after ? [$before, $after] : null;
    }

    private function import(MediaManager $manager, string $path, string $folder): ?Media
    {
        if (! is_file($path)) {
            return null;
        }
        $name = basename($path);
        $existing = Media::query()->where('folder', $folder)->where('title', $name)->first();
        if ($existing) {
            return $existing;
        }

        return $manager->storeFromPath($path, $name, $folder, null, ['title' => $name, 'alt' => 'Fotografie din atelier']);
    }
}
