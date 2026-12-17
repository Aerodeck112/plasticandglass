<?php

/**
 * Initial service pages (Romanian). Source: legacy site texts (rewritten), general trade knowledge about the repair
 * processes and the facts confirmed by the company owner (activity since 2002, warranty for the work performed,
 * certified materials, windshield fitting at the customer's location, direct settlement where the claim allows it).
 * No prices, durations, insurer names or guaranteed outcomes.
 *
 * `hero` = file name (without extension) from resources/content/media, or null.
 */
return [
    [
        'slug' => 'tinichigerie-auto',
        'title' => 'Tinichigerie auto în Târgu Mureș',
        'short_title' => 'Tinichigerie auto',
        'category' => 'Caroserie și vopsitorie',
        'icon' => 'bodywork',
        'animation' => 'bodywork',
        'hero' => 'autoturism-stand-redresare-caroserie',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Tinichigerie auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Tinichigerie auto în Târgu Mureș: îndreptare tablă, reparare și înlocuire elemente de caroserie, pregătire pentru vopsit. Solicită o evaluare.',
        'excerpt' => 'Îndreptăm și refacem elementele din tablă ale caroseriei – uși, aripi, capote, praguri – astfel încât forma și îmbinările să revină la linia inițială.',
        'body' => <<<'HTML'
<p>Tinichigeria este meseria prin care tabla deformată a unei mașini își recapătă forma. La Plastic and Glass lucrăm din 2002 cu elemente de caroserie lovite, îndoite sau corodate: uși, aripi, capote, hayoane, praguri și panouri laterale. Scopul este simplu de spus și migălos de obținut: suprafețe drepte, rosturi egale între elemente și o bază corectă pentru vopsit.</p>
<h2>Ce lucrări de tinichigerie facem</h2>
<ul>
<li>îndreptarea loviturilor și a deformărilor de pe elementele din tablă;</li>
<li>repararea zonelor fisurate sau perforate, prin sudură și refacerea profilului;</li>
<li>înlocuirea elementelor care nu mai pot fi recuperate și reglarea lor pe caroserie;</li>
<li>demontarea și remontarea ornamentelor, farurilor, barelor și a altor piese care împiedică accesul;</li>
<li>pregătirea suprafeței pentru etapa de <a href="/servicii/vopsitorie-auto">vopsitorie auto</a>.</li>
</ul>
<h2>Reparăm sau înlocuim elementul?</h2>
<p>Decizia se ia după evaluarea piesei. O lovitură pe o suprafață accesibilă, fără tablă ruptă, se îndreaptă de obicei cu rezultate bune. Un element cu nervuri strivite, cu tabla întinsă sau cu coroziune avansată poate fi mai sigur și mai eficient de înlocuit. Îți explicăm ambele variante și diferențele dintre ele înainte de a începe lucrul, ca să poți decide în cunoștință de cauză.</p>
<h2>Când ai nevoie de altceva decât tinichigerie</h2>
<p>Dacă mașina a fost implicată într-un accident și sunt afectate mai multe zone sau elemente de rezistență, lucrarea intră la <a href="/servicii/reparatii-caroserie">reparații de caroserie după accident</a>. Pentru bare și alte piese din plastic vezi <a href="/servicii/reparatii-bare-protectie">reparațiile de bare de protecție</a>.</p>
<p>Pentru o primă estimare este suficient să ne trimiți câteva fotografii clare ale zonei lovite prin <a href="/cerere-oferta">formularul de ofertă</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Evaluarea loviturii', 'text' => 'Verificăm elementul afectat, zonele din jur și punctele de prindere, în atelier sau, orientativ, din fotografii.'],
            ['title' => 'Demontarea pieselor', 'text' => 'Scoatem ornamentele, farurile sau elementele care împiedică accesul la zona deformată.'],
            ['title' => 'Îndreptarea sau înlocuirea', 'text' => 'Readucem tabla la formă cu scule de tinichigerie sau montăm un element nou, acolo unde reparația nu se justifică.'],
            ['title' => 'Finisarea suprafeței', 'text' => 'Corectăm micile denivelări și pregătim suprafața pentru grund și vopsea.'],
            ['title' => 'Montarea și reglajele', 'text' => 'Remontăm piesele, reglăm rosturile și verificăm închiderea ușilor, a capotei și a hayonului.'],
        ],
        'benefits' => [
            ['title' => 'Experiență din 2002', 'text' => 'Atelierul lucrează în Târgu Mureș din 2002, pe mașini de toate tipurile.', 'icon' => 'tools'],
            ['title' => 'Explicații înainte de lucrare', 'text' => 'Afli ce se repară, ce se înlocuiește și de ce, înainte să aprobi lucrarea.', 'icon' => 'document'],
            ['title' => 'Tinichigerie și vopsitorie în același loc', 'text' => 'Mașina nu trebuie mutată între ateliere pentru etapa de vopsit.', 'icon' => 'paint'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile de garanție îți sunt comunicate pentru fiecare lucrare în parte.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Pot primi o estimare doar pe baza fotografiilor?', 'answer' => 'Da, fotografiile clare ne ajută să facem o estimare orientativă. Oferta fermă se stabilește după ce vedem mașina în atelier, pentru că unele deformări nu se observă din exterior.'],
            ['question' => 'Cum decideți dacă un element se repară sau se înlocuiește?', 'answer' => 'Ținem cont de cât de întinsă este deformarea, de starea tablei și de rolul elementului. Îți prezentăm ambele variante, cu avantajele fiecăreia, iar decizia finală îți aparține.'],
            ['question' => 'După tinichigerie mașina trebuie vopsită?', 'answer' => 'De cele mai multe ori, da: zona reparată se grunduiește și se vopsește. Etapa de vopsitorie se face tot în atelierul nostru.'],
            ['question' => 'Lucrați și pe dosar de daună?', 'answer' => 'Da. Reparăm și mașini cu dosar de daună deschis la asigurător. Pașii sunt explicați pe pagina „Reparații prin asigurare”.'],
            ['question' => 'Oferiți garanție pentru lucrare?', 'answer' => 'Da, oferim garanție pentru lucrările efectuate. Condițiile concrete îți sunt comunicate la predarea mașinii, în funcție de lucrare.'],
        ],
    ],
    [
        'slug' => 'vopsitorie-auto',
        'title' => 'Vopsitorie auto în Târgu Mureș',
        'short_title' => 'Vopsitorie auto',
        'category' => 'Caroserie și vopsitorie',
        'icon' => 'paint',
        'animation' => 'bodywork',
        'hero' => 'raft-vopsele-auto',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Vopsitorie auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Vopsitorie auto în Târgu Mureș: vopsit elemente de caroserie, retușuri, potrivirea nuanței și lăcuire, cu pregătire atentă a suprafeței.',
        'excerpt' => 'Vopsim elemente de caroserie și bare, de la un singur panou până la lucrări ample, cu pregătire atentă a suprafeței și potrivirea nuanței.',
        'body' => <<<'HTML'
<p>O vopsea care arată bine și rezistă în timp începe cu mult înainte de pistolul de vopsit. În atelierul Plastic and Glass, cea mai mare parte a muncii este pregătirea: curățare, șlefuire, corectarea defectelor, grunduire și mascarea zonelor care nu se vopsesc. Abia apoi urmează straturile de culoare și lacul.</p>
<h2>Ce vopsim</h2>
<ul>
<li>elemente reparate sau înlocuite după o lovitură: uși, aripi, capote, hayoane;</li>
<li>bare de protecție și alte piese din plastic, după reparație;</li>
<li>zone cu zgârieturi adânci, vopsea exfoliată sau lac degradat;</li>
<li>mai multe elemente sau caroserii întregi, în funcție de starea mașinii.</li>
</ul>
<h2>Potrivirea culorii</h2>
<p>Culoarea unei mașini se schimbă ușor în timp, sub acțiunea soarelui și a spălărilor. De aceea, nuanța se prepară pornind de la codul de culoare al mașinii și se verifică pe probă înainte de aplicare. Acolo unde este nevoie, vopsirea se face cu pierdere în elementele alăturate, pentru ca trecerea dintre vechi și nou să nu fie vizibilă.</p>
<h2>Materiale și finisaj</h2>
<p>Folosim materiale certificate – grunduri, vopsele și lacuri – aplicate în straturile recomandate de producător. Finisajul poate fi lucios sau mat, în funcție de specificația mașinii. La final, suprafața este verificată la lumină pentru incluziuni, scurgeri sau diferențe de nuanță.</p>
<p>Dacă elementul este și deformat, lucrarea începe cu <a href="/servicii/tinichigerie-auto">tinichigeria</a>. Pentru o estimare, trimite-ne fotografii ale zonei prin <a href="/cerere-oferta">formularul de ofertă</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Evaluarea suprafeței', 'text' => 'Stabilim ce elemente se vopsesc și dacă este nevoie de reparații înainte.'],
            ['title' => 'Pregătirea', 'text' => 'Curățăm, șlefuim, corectăm defectele și aplicăm grundul potrivit materialului.'],
            ['title' => 'Mascarea', 'text' => 'Protejăm geamurile, ornamentele și elementele care nu se vopsesc.'],
            ['title' => 'Aplicarea vopselei și a lacului', 'text' => 'Aplicăm straturile de culoare și lacul, respectând timpii de uscare dintre ele.'],
            ['title' => 'Verificarea finală', 'text' => 'Controlăm nuanța și aspectul la lumină și remontăm piesele demontate.'],
        ],
        'benefits' => [
            ['title' => 'Pregătire atentă', 'text' => 'Rezultatul depinde de ce este sub vopsea; acordăm timp fiecărei etape de pregătire.', 'icon' => 'check'],
            ['title' => 'Materiale certificate', 'text' => 'Grunduri, vopsele și lacuri folosite conform recomandărilor producătorului.', 'icon' => 'shield'],
            ['title' => 'Nuanță verificată pe probă', 'text' => 'Culoarea este comparată cu cea a mașinii înainte de aplicare.', 'icon' => 'paint'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate pentru fiecare lucrare.', 'icon' => 'document'],
        ],
        'faqs' => [
            ['question' => 'Se va vedea diferența dintre elementul vopsit și restul mașinii?', 'answer' => 'Obiectivul este ca trecerea să nu fie vizibilă. Nuanța se prepară după codul de culoare și se verifică pe probă, iar acolo unde este necesar vopsim cu pierdere în elementele vecine.'],
            ['question' => 'Vopsiți și un singur element?', 'answer' => 'Da. Vopsim de la un singur panou sau o bară până la lucrări care cuprind mai multe elemente.'],
            ['question' => 'Puteți repara zgârieturile fără să vopsiți tot elementul?', 'answer' => 'Depinde de adâncimea și de poziția zgârieturii. Unele defecte superficiale se corectează local, altele cer vopsirea întregului element pentru un aspect uniform. Îți spunem ce variantă se potrivește după ce vedem zona.'],
            ['question' => 'Cum îngrijesc mașina după vopsire?', 'answer' => 'La predare primești recomandări concrete pentru lucrarea ta. În general, vopseaua proaspătă trebuie ferită o perioadă de spălări agresive și de produse abrazive.'],
            ['question' => 'Vopsiți și piese din plastic?', 'answer' => 'Da, barele și alte piese din plastic se vopsesc după reparație, cu produse potrivite pentru suprafețe flexibile.'],
        ],
    ],
    [
        'slug' => 'reparatii-caroserie',
        'title' => 'Reparații caroserie după accident',
        'short_title' => 'Reparații caroserie',
        'category' => 'Caroserie și vopsitorie',
        'icon' => 'bodywork',
        'animation' => 'bodywork',
        'hero' => 'autoturism-alb-avarie-frontala',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Reparații caroserie după accident | Plastic and Glass',
        'meta_description' => 'Reparații de caroserie după accident în Târgu Mureș: evaluarea daunei, redresare, înlocuire elemente și vopsit, inclusiv pe dosar de daună.',
        'excerpt' => 'Refacem caroseria după un accident: de la evaluarea completă a daunei și redresarea structurii până la vopsit și reasamblare, inclusiv pe dosar de daună.',
        'body' => <<<'HTML'
<p>După un accident, ceea ce se vede din exterior este rareori întreaga poveste. În spatele unei bare rupte pot fi afectate suporturi, traverse, radiatoare sau elemente de rezistență ale caroseriei. Reparația de caroserie după accident înseamnă să identifici tot ce a fost afectat și să refaci mașina ca întreg, nu doar zona vizibilă.</p>
<h2>Ce cuprinde o reparație după accident</h2>
<ul>
<li>demontarea zonei lovite și constatarea completă a pieselor afectate;</li>
<li>redresarea caroseriei pe stand, acolo unde structura a fost deformată;</li>
<li>înlocuirea elementelor care nu pot fi reparate și repararea celor recuperabile;</li>
<li>lucrări de <a href="/servicii/tinichigerie-auto">tinichigerie</a> și <a href="/servicii/vopsitorie-auto">vopsitorie</a> pentru elementele exterioare;</li>
<li>reasamblarea, reglajele și verificarea finală a mașinii.</li>
</ul>
<h2>Reparații pe dosar de daună</h2>
<p>Dacă ai un dosar de daună deschis pe RCA sau CASCO, putem repara mașina pe baza acestuia. Îți explicăm ce documente sunt de obicei necesare și ținem legătura cu asigurătorul pentru constatările suplimentare, atunci când la demontare apar piese afectate care nu se vedeau inițial. Decontarea directă cu asigurătorul este posibilă în condițiile aplicabile fiecărui dosar de daună, în funcție de asigurător și de tipul poliței. Detalii găsești pe pagina <a href="/reparatii-prin-asigurare">Reparații prin asigurare</a>.</p>
<h2>Reparații pe cont propriu</h2>
<p>Dacă preferi să suporți tu costul reparației, primești o ofertă detaliată, pe elemente și operațiuni, înainte de începerea lucrării. Orice situație nouă apărută pe parcurs îți este comunicată înainte de a merge mai departe.</p>
<p>Primul pas: <a href="/cerere-oferta">trimite fotografiile avariei</a> sau sună-ne pentru o evaluare în atelier.</p>
HTML,
        'process_steps' => [
            ['title' => 'Preluarea și evaluarea', 'text' => 'Notăm cum s-a produs dauna, fotografiem mașina și stabilim ce trebuie demontat pentru constatare.'],
            ['title' => 'Constatarea completă', 'text' => 'După demontare, întocmim lista pieselor și a operațiunilor; pe dosar de daună, o transmitem asigurătorului.'],
            ['title' => 'Redresare și tinichigerie', 'text' => 'Readucem structura și elementele la cotele și forma corectă sau înlocuim piesele nereparabile.'],
            ['title' => 'Vopsitorie', 'text' => 'Elementele reparate sau noi sunt pregătite și vopsite în nuanța mașinii.'],
            ['title' => 'Reasamblare și verificare', 'text' => 'Montăm piesele, facem reglajele și verificăm funcționarea înainte de predare.'],
        ],
        'benefits' => [
            ['title' => 'Reparație completă într-un singur atelier', 'text' => 'Redresare, tinichigerie, vopsitorie, parbrize și mecanică, fără drumuri între service-uri.', 'icon' => 'tools'],
            ['title' => 'Sprijin pentru dosarul de daună', 'text' => 'Îți explicăm pașii și ținem legătura cu asigurătorul pentru constatările suplimentare.', 'icon' => 'claim'],
            ['title' => 'Ofertă detaliată', 'text' => 'Știi ce piese și ce operațiuni cuprinde reparația înainte să o aprobi.', 'icon' => 'document'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate la predarea mașinii.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Mașina mai poate fi condusă până la reparație?', 'answer' => 'Depinde de avarie. Dacă sunt afectate luminile, direcția, roțile sau dacă există scurgeri de lichide, nu recomandăm deplasarea. Sună-ne și descrie situația; îți spunem ce este prudent să faci.'],
            ['question' => 'Ce se întâmplă dacă la demontare apar și alte piese afectate?', 'answer' => 'Te anunțăm înainte de a continua. Pe dosar de daună, solicităm asigurătorului o constatare suplimentară; pe cont propriu, actualizăm oferta și așteptăm acordul tău.'],
            ['question' => 'Lucrați direct cu asigurătorul?', 'answer' => 'Putem ține legătura cu asigurătorul pe parcursul reparației. Decontarea directă este posibilă în condițiile aplicabile fiecărui dosar, în funcție de asigurător și de tipul poliței; aprobarea despăgubirii aparține întotdeauna asigurătorului.'],
            ['question' => 'Cât durează o reparație după accident?', 'answer' => 'Durata depinde de amploarea daunei, de disponibilitatea pieselor și, pe dosar de daună, de aprobările asigurătorului. Primești o estimare după constatarea completă.'],
            ['question' => 'Prin ce diferă de tinichigerie?', 'answer' => 'Tinichigeria se ocupă de îndreptarea sau înlocuirea unui element. Reparația după accident este lucrarea completă: constatare, redresare, tinichigerie, vopsit, reasamblare și, la nevoie, lucrări de mecanică.'],
        ],
    ],
    [
        'slug' => 'reparatii-bare-protectie',
        'title' => 'Reparații bare de protecție',
        'short_title' => 'Bare de protecție',
        'category' => 'Caroserie și vopsitorie',
        'icon' => 'bumper',
        'animation' => 'bumper',
        'hero' => 'autoturism-rosu-bara-spate-demontata',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Reparații bare de protecție auto | Plastic and Glass',
        'meta_description' => 'Reparăm bare de protecție fisurate, zgâriate sau deformate în Târgu Mureș: sudură plastic, refacerea prinderilor, vopsit în culoarea mașinii.',
        'excerpt' => 'Reparăm bare față și spate fisurate, zgâriate sau deformate: refacem materialul, prinderile și vopseaua, iar acolo unde reparația nu se justifică, înlocuim bara.',
        'body' => <<<'HTML'
<p>Bara de protecție este prima piesă care preia o atingere în parcare sau o lovitură ușoară. De multe ori, o bară fisurată, zgâriată sau cu urechile de prindere rupte poate fi reparată, fără a fi înlocuită. La Plastic and Glass, repararea pieselor din plastic este una dintre specializările atelierului.</p>
<h2>Ce defecte reparăm</h2>
<ul>
<li>fisuri și crăpături în materialul barei;</li>
<li>zgârieturi adânci și zone cu vopsea sărită;</li>
<li>deformări apărute în urma unui impact ușor;</li>
<li>prinderi și suporturi rupte, care fac bara să stea strâmb sau să vibreze;</li>
<li>decupaje și locașuri deteriorate pentru senzori, grile sau proiectoare.</li>
</ul>
<h2>Cum se repară o bară</h2>
<p>Bara se demontează, se curață și se verifică pe ambele fețe. Fisurile se refac prin sudură de plastic, cu material compatibil, iar zona se consolidează pe interior. Urmează refacerea formei, șlefuirea, aplicarea unui grund pentru plastic și <a href="/servicii/vopsitorie-auto">vopsirea</a> în culoarea mașinii. La montaj verificăm alinierea cu aripile și capota și funcționarea senzorilor de parcare.</p>
<h2>Când recomandăm înlocuirea</h2>
<p>Dacă materialul este rupt în mai multe locuri, lipsesc bucăți mari sau sunt afectate zonele de prindere esențiale, o bară nouă poate fi soluția mai sigură. Îți prezentăm ambele variante, ca să poți alege. Lovitura a ajuns și la elementele din spatele barei? Atunci lucrarea ține de <a href="/servicii/reparatii-caroserie">reparațiile de caroserie</a>.</p>
<p>Pentru alte piese din plastic – carcase de oglinzi, grile, praguri, suporturi – vezi <a href="/servicii/reparatii-componente-plastic">reparațiile de componente din plastic</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Evaluare', 'text' => 'Verificăm bara, prinderile și elementele din spatele ei și stabilim dacă se repară sau se înlocuiește.'],
            ['title' => 'Demontare și curățare', 'text' => 'Bara este demontată și curățată pentru a lucra corect pe ambele fețe.'],
            ['title' => 'Repararea materialului', 'text' => 'Sudăm fisurile, refacem prinderile și readucem bara la forma inițială.'],
            ['title' => 'Pregătire și vopsit', 'text' => 'Șlefuim, aplicăm grund pentru plastic și vopsim în nuanța mașinii.'],
            ['title' => 'Montaj și verificare', 'text' => 'Montăm bara, verificăm alinierea și funcționarea senzorilor.'],
        ],
        'benefits' => [
            ['title' => 'Reparație în loc de înlocuire, când se poate', 'text' => 'Multe bare pot fi recuperate, cu păstrarea piesei originale.', 'icon' => 'bumper'],
            ['title' => 'Prinderi refăcute', 'text' => 'Bara revine fix pe poziție, fără joc și fără rosturi inegale.', 'icon' => 'check'],
            ['title' => 'Vopsit în același atelier', 'text' => 'Reparația și vopsirea se fac în același loc.', 'icon' => 'paint'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate pentru fiecare lucrare.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Orice bară fisurată poate fi reparată?', 'answer' => 'Nu orice bară. Fisurile și rupturile localizate se repară de obicei bine; dacă lipsesc bucăți mari de material sau bara este ruptă în multe locuri, înlocuirea poate fi mai potrivită. Îți spunem după ce vedem piesa.'],
            ['question' => 'Se va vedea locul reparației?', 'answer' => 'După refacerea materialului, bara este șlefuită, grunduită și vopsită, astfel încât zona reparată să nu se distingă de restul suprafeței.'],
            ['question' => 'Ce se întâmplă cu senzorii de parcare?', 'answer' => 'Senzorii și cablajul se demontează înainte de reparație și se remontează la final, când le verificăm funcționarea. Dacă un senzor a fost avariat de impact, te anunțăm.'],
            ['question' => 'Pot trimite fotografii pentru o estimare?', 'answer' => 'Da. Câteva fotografii din față, din lateral și un detaliu al fisurii sunt de obicei suficiente pentru o estimare orientativă.'],
        ],
    ],
    [
        'slug' => 'reparatii-componente-plastic',
        'title' => 'Reparații componente din plastic',
        'short_title' => 'Componente din plastic',
        'category' => 'Caroserie și vopsitorie',
        'icon' => 'bumper',
        'animation' => 'bumper',
        'hero' => 'autoturism-capota-grund-bara-demontata',
        'show_on_home' => false,
        'is_published' => true,
        'meta_title' => 'Reparații componente plastic auto | Plastic and Glass',
        'meta_description' => 'Reparăm piese auto din plastic în Târgu Mureș: carcase de oglinzi, grile, suporturi de far, praguri și ornamente. Sudură plastic și vopsit.',
        'excerpt' => 'Carcase de oglinzi, grile, suporturi de far, praguri, ornamente: multe piese din plastic se pot repara prin sudură și refacerea prinderilor, în loc să fie înlocuite.',
        'body' => <<<'HTML'
<p>O mașină modernă are zeci de piese din plastic, în afara barelor de protecție. Unele sunt decorative, altele țin în poziție faruri, radiatoare sau panouri. Când se rup, înlocuirea nu este singura soluție: multe pot fi reparate corect, mai ales atunci când piesa nouă este greu de găsit.</p>
<h2>Piese pe care le reparăm frecvent</h2>
<ul>
<li>carcase și suporturi de oglinzi;</li>
<li>grile, măști și ornamente exterioare;</li>
<li>urechi și suporturi de prindere pentru faruri și stopuri;</li>
<li>praguri, bandouri și extensii de aripă din plastic;</li>
<li>scuturi, apărători de noroi și carenaje;</li>
<li>suporturi și elemente de fixare din zona frontală.</li>
</ul>
<h2>Cum lucrăm</h2>
<p>Mai întâi identificăm tipul de material, pentru că nu toate materialele plastice se sudează la fel. Rupturile se refac prin sudură cu material compatibil și, unde este cazul, se armează pe partea nevăzută. Prinderile rupte se reconstruiesc astfel încât piesa să se fixeze din nou ferm. Piesele vizibile se finisează și se <a href="/servicii/vopsitorie-auto">vopsesc</a> sau își păstrează textura originală, în funcție de model.</p>
<h2>Ce nu se repară</h2>
<p>Piesele cu rol de siguranță care au fost deformate, cele din materiale care nu permit sudura sau cele din care lipsesc porțiuni mari se înlocuiesc. Îți spunem deschis când reparația nu este o soluție bună.</p>
<p>Pentru bara față sau spate avem o pagină separată: <a href="/servicii/reparatii-bare-protectie">reparații bare de protecție</a>. Dacă nu ești sigur în ce categorie intră piesa ta, <a href="/cerere-oferta">trimite-ne o fotografie</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Identificarea piesei și a materialului', 'text' => 'Stabilim din ce plastic este făcută piesa și dacă se pretează la reparație.'],
            ['title' => 'Refacerea rupturilor', 'text' => 'Sudăm și consolidăm zonele rupte, cu material compatibil.'],
            ['title' => 'Reconstrucția prinderilor', 'text' => 'Refacem urechile și clemele, pentru o fixare fermă.'],
            ['title' => 'Finisare', 'text' => 'Șlefuim și vopsim piesele vizibile sau păstrăm textura originală.'],
            ['title' => 'Montaj', 'text' => 'Montăm piesa și verificăm că stă corect pe poziție.'],
        ],
        'benefits' => [
            ['title' => 'Soluție pentru piese greu de găsit', 'text' => 'Reparația poate fi o variantă atunci când piesa nouă nu este disponibilă.', 'icon' => 'tools'],
            ['title' => 'Piesa originală rămâne pe mașină', 'text' => 'Se păstrează potrivirea cu elementele din jur.', 'icon' => 'check'],
            ['title' => 'Evaluare sinceră', 'text' => 'Îți spunem când reparația nu merită sau nu este sigură.', 'icon' => 'document'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate pentru fiecare lucrare.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Ce fel de piese din plastic pot fi reparate?', 'answer' => 'Cele mai multe piese exterioare din materiale termoplastice: carcase de oglinzi, grile, suporturi, praguri, ornamente. Confirmăm după ce vedem piesa și tipul de material.'],
            ['question' => 'O prindere reparată rezistă?', 'answer' => 'Prinderile se reconstruiesc prin sudură și se consolidează. Rezistența depinde de material și de poziția rupturii; dacă nu putem obține o fixare sigură, recomandăm înlocuirea piesei.'],
            ['question' => 'Reparați și suporturile de far?', 'answer' => 'În multe cazuri, da – urechile de prindere ale farurilor se pot reface. Dacă este afectată carcasa farului sau etanșeitatea lui, discutăm varianta înlocuirii.'],
            ['question' => 'Trebuie să aduc mașina sau doar piesa?', 'answer' => 'Depinde de piesă. Pentru o primă părere, trimite o fotografie prin formularul de ofertă; îți spunem dacă este nevoie de mașină pentru demontare și probă.'],
        ],
    ],
    [
        'slug' => 'reparatii-parbrize',
        'title' => 'Reparații parbrize: ciobituri și fisuri',
        'short_title' => 'Reparații parbrize',
        'category' => 'Parbrize',
        'icon' => 'windshield',
        'animation' => 'windshield',
        'hero' => 'parbriz-autoturism-in-lucru',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Reparații parbrize Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Reparăm ciobituri și fisuri mici de parbriz în Târgu Mureș. Evaluăm dacă parbrizul poate fi reparat sau trebuie înlocuit. Trimite o fotografie.',
        'excerpt' => 'O ciobitură mică reparată la timp poate evita înlocuirea parbrizului. Evaluăm defectul și îți spunem cinstit dacă reparația este o soluție.',
        'body' => <<<'HTML'
<p>O pietricică sărită de sub roata unei alte mașini poate lăsa în parbriz o ciobitură de câțiva milimetri. Netratată, ea se poate extinde de la vibrații, denivelări sau diferențe de temperatură și poate deveni o fisură care impune schimbarea parbrizului. Reparația făcută la timp oprește, de regulă, această evoluție.</p>
<h2>Ce defecte se pot repara</h2>
<p>În general, se pretează la reparație ciobiturile de dimensiuni mici – de tip „stea”, „ochi de bou” sau combinate – și fisurile scurte, aflate în afara câmpului vizual direct al șoferului și la distanță de marginea parbrizului. Fiecare caz se evaluează separat: contează dimensiunea, poziția, adâncimea și cât de curată a rămas zona.</p>
<h2>Cum se face reparația</h2>
<p>Zona se curăță, iar aerul din ciobitură este extras cu un dispozitiv special. În locul lui se injectează o rășină transparentă, care se întărește sub lumină ultravioletă. La final, suprafața se finisează. Reparația reface rezistența zonei și reduce mult vizibilitatea defectului; în funcție de tipul loviturii, poate rămâne o urmă fină, lucru despre care te informăm dinainte.</p>
<h2>Când nu recomandăm reparația</h2>
<ul>
<li>fisuri lungi sau care pornesc din marginea parbrizului;</li>
<li>defecte aflate în câmpul vizual direct al șoferului;</li>
<li>lovituri care au pătruns în ambele straturi de sticlă;</li>
<li>zone aflate în dreptul camerelor sau al senzorilor.</li>
</ul>
<p>În aceste situații, soluția sigură este <a href="/servicii/inlocuire-parbrize">înlocuirea parbrizului</a>. Până ajungi la noi, ferește parbrizul de șocuri termice și nu spăla zona cu jet sub presiune. Trimite-ne o fotografie a defectului prin <a href="/cerere-oferta">formularul de ofertă</a> și îți spunem ce variantă se potrivește.</p>
HTML,
        'process_steps' => [
            ['title' => 'Evaluarea defectului', 'text' => 'Verificăm tipul, dimensiunea și poziția ciobiturii sau a fisurii.'],
            ['title' => 'Curățarea zonei', 'text' => 'Îndepărtăm impuritățile și umezeala din punctul de impact.'],
            ['title' => 'Injectarea rășinii', 'text' => 'Extragem aerul și umplem defectul cu rășină transparentă.'],
            ['title' => 'Întărirea', 'text' => 'Rășina se întărește sub lumină ultravioletă.'],
            ['title' => 'Finisarea și verificarea', 'text' => 'Finisăm suprafața și verificăm rezultatul împreună cu tine.'],
        ],
        'benefits' => [
            ['title' => 'Parbrizul original rămâne pe mașină', 'text' => 'Se păstrează montajul și etanșarea din fabrică.', 'icon' => 'windshield'],
            ['title' => 'Evaluare cinstită', 'text' => 'Dacă reparația nu este sigură, îți recomandăm înlocuirea.', 'icon' => 'check'],
            ['title' => 'Consultanță înainte de lucrare', 'text' => 'Îți explicăm la ce rezultat te poți aștepta, în funcție de tipul loviturii.', 'icon' => 'document'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate pentru fiecare lucrare.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'După reparație, ciobitura mai este vizibilă?', 'answer' => 'Reparația reduce mult vizibilitatea defectului, dar nu putem promite că dispare complet. În funcție de tipul și vechimea loviturii, poate rămâne o urmă fină. Îți spunem la ce să te aștepți înainte de lucrare.'],
            ['question' => 'Cât de repede ar trebui reparată o ciobitură?', 'answer' => 'Cât mai curând. Cu timpul, în defect intră apă și praf, iar vibrațiile și diferențele de temperatură îl pot transforma într-o fisură care nu mai poate fi reparată.'],
            ['question' => 'Pot circula cu parbrizul ciobit până la reparație?', 'answer' => 'De regulă da, dacă defectul este mic și nu îți afectează vizibilitatea, dar evită șocurile termice și drumurile cu denivelări mari. Dacă fisura se extinde, programează cât mai repede o evaluare.'],
            ['question' => 'Reparația trece la inspecția tehnică periodică?', 'answer' => 'Evaluarea la inspecția tehnică aparține stației ITP. În general, defectele din câmpul vizual al șoferului sunt cele problematice, motiv pentru care în acele zone recomandăm înlocuirea.'],
            ['question' => 'Asigurarea acoperă reparația parbrizului?', 'answer' => 'Depinde de polița ta și de condițiile asigurătorului. Unele polițe CASCO includ acoperire pentru geamuri; verifică în contract sau întreabă asigurătorul. Îți putem pune la dispoziție documentele lucrării.'],
        ],
    ],
    [
        'slug' => 'inlocuire-parbrize',
        'title' => 'Înlocuire parbrize și geamuri auto',
        'short_title' => 'Înlocuire parbrize',
        'category' => 'Parbrize',
        'icon' => 'windshield',
        'animation' => 'windshield',
        'hero' => null,
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Înlocuire parbrize Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Înlocuire parbrize și geamuri auto în Târgu Mureș, în atelier sau la locația ta. Montaj corect, materiale certificate. Solicită o ofertă.',
        'excerpt' => 'Montăm parbrize, lunete și geamuri laterale pentru autoturisme și autoutilitare, în atelier sau la locația ta, cu materiale certificate.',
        'body' => <<<'HTML'
<p>Parbrizul nu este doar un geam. Este lipit de caroserie și contribuie la rigiditatea acesteia, susține funcționarea corectă a airbagului pasagerului și, la mașinile recente, poartă camere și senzori. De aceea, montajul contează la fel de mult ca parbrizul în sine.</p>
<h2>Când trebuie înlocuit parbrizul</h2>
<ul>
<li>fisuri lungi sau care pornesc din margine;</li>
<li>defecte aflate în câmpul vizual direct al șoferului;</li>
<li>lovituri care nu mai pot fi reparate în siguranță;</li>
<li>sticlă mătuită sau zgâriată, care deranjează noaptea ori pe ploaie;</li>
<li>parbriz desprins sau montat necorespunzător anterior.</li>
</ul>
<p>Dacă ai doar o ciobitură mică, verifică mai întâi pagina de <a href="/servicii/reparatii-parbrize">reparații parbrize</a> – este posibil să nu fie nevoie de înlocuire.</p>
<h2>Cum decurge montajul</h2>
<p>Parbrizul vechi se decupează, iar rama se curăță și se pregătește. Parbrizul nou se lipește cu adeziv dedicat, se centrează și se remontează ornamentele, ștergătoarele, oglinda și senzorii. După montaj, adezivul are nevoie de un timp de întărire înainte ca mașina să poată fi condusă; îți comunicăm exact cât, la predare. La mașinile cu sisteme de asistență care folosesc o cameră montată pe parbriz, îți spunem dacă este necesară recalibrarea acesteia după înlocuire.</p>
<h2>Montaj la locația ta</h2>
<p>Pentru confortul clienților, oferim și montaj de parbrize la domiciliu sau la sediul firmei, în Târgu Mureș. Condițiile – spațiu, vreme, tipul mașinii – se stabilesc la programare, pentru că lipirea parbrizului are nevoie de un mediu potrivit.</p>
<h2>Lunete și geamuri laterale</h2>
<p>Înlocuim și lunete sau geamuri laterale sparte, inclusiv curățarea cioburilor din ușă și din habitaclu. Pentru ofertă avem nevoie de marca, modelul și anul mașinii; seria de șasiu ne ajută să identificăm exact varianta de parbriz (senzor de ploaie, încălzire, cameră). <a href="/cerere-oferta">Solicită o ofertă</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Identificarea parbrizului', 'text' => 'Stabilim varianta potrivită mașinii: senzori, încălzire, cameră, nuanță.'],
            ['title' => 'Demontarea', 'text' => 'Scoatem ornamentele și decupăm parbrizul vechi fără a afecta rama.'],
            ['title' => 'Pregătirea ramei', 'text' => 'Curățăm și pregătim suprafața de lipire.'],
            ['title' => 'Lipirea parbrizului nou', 'text' => 'Aplicăm adezivul, poziționăm parbrizul și remontăm accesoriile.'],
            ['title' => 'Predarea', 'text' => 'Îți comunicăm timpul de așteptare până la plecare și recomandările pentru primele zile.'],
        ],
        'benefits' => [
            ['title' => 'Montaj în atelier sau la locația ta', 'text' => 'Montaj la domiciliu sau la sediul firmei, în Târgu Mureș, în condițiile stabilite la programare.', 'icon' => 'pin'],
            ['title' => 'Materiale certificate', 'text' => 'Parbrize și adezivi folosiți conform recomandărilor producătorului.', 'icon' => 'shield'],
            ['title' => 'Varianta corectă de parbriz', 'text' => 'Identificăm echiparea mașinii înainte de comandă.', 'icon' => 'check'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate la predare.', 'icon' => 'document'],
        ],
        'faqs' => [
            ['question' => 'Pot pleca imediat după montaj?', 'answer' => 'Adezivul are nevoie de un timp de întărire, care depinde de produs și de temperatură. La predare îți comunicăm exact după cât timp poți conduce și ce să eviți în primele zile.'],
            ['question' => 'Veniți să montați parbrizul la mine acasă?', 'answer' => 'Da, oferim montaj de parbrize la domiciliu sau la sediul firmei, în Târgu Mureș. Stabilim la programare dacă locul și condițiile permit un montaj corect.'],
            ['question' => 'Ce informații sunt necesare pentru o ofertă?', 'answer' => 'Marca, modelul, anul de fabricație și, ideal, seria de șasiu. Parbrizele diferă în funcție de echipare: senzor de ploaie, încălzire, cameră.'],
            ['question' => 'Camera de pe parbriz trebuie recalibrată?', 'answer' => 'La multe mașini cu sisteme de asistență, producătorul prevede recalibrarea camerei după înlocuirea parbrizului. Îți spunem dacă este cazul pentru mașina ta și cum se poate face.'],
            ['question' => 'Pot înlocui parbrizul prin asigurare?', 'answer' => 'Dacă polița ta acoperă geamurile sau există un dosar de daună, se poate. Condițiile țin de poliță și de asigurător; vezi pagina „Reparații prin asigurare”.'],
            ['question' => 'Înlocuiți și geamuri laterale sau lunete?', 'answer' => 'Da, montăm și lunete și geamuri laterale, inclusiv curățarea cioburilor rămase în ușă și în habitaclu.'],
        ],
    ],
    [
        'slug' => 'mecanica-auto',
        'title' => 'Mecanică auto și întreținere',
        'short_title' => 'Mecanică auto',
        'category' => 'Mecanică și diagnoză',
        'icon' => 'tools',
        'animation' => 'diagnostic',
        'hero' => 'autoturism-gri-pe-elevator',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Mecanică auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Mecanică auto în Târgu Mureș: revizii, frâne, suspensie, direcție și remedierea defecțiunilor, pe baza unei constatări clare. Programează-te.',
        'excerpt' => 'Revizii, frâne, suspensie, direcție și remedierea defecțiunilor mecanice, pe baza unei constatări explicate înainte de lucrare.',
        'body' => <<<'HTML'
<p>Pe lângă caroserie și parbrize, atelierul Plastic and Glass se ocupă și de partea mecanică a mașinii: întreținere periodică, înlocuirea pieselor uzate și remedierea defecțiunilor. Este util mai ales după un accident, când reparația de caroserie și cea mecanică se pot face în același loc.</p>
<h2>Lucrări de mecanică</h2>
<ul>
<li>revizii periodice: schimb de ulei și filtre, verificări de nivel și de stare;</li>
<li>sistem de frânare: plăcuțe, discuri, lichid de frână;</li>
<li>suspensie și direcție: amortizoare, brațe, bucșe, bielete, rulmenți;</li>
<li>remedierea defecțiunilor apărute în exploatare;</li>
<li>lucrări mecanice asociate reparațiilor după accident: radiatoare, suporturi, elemente de punte.</li>
</ul>
<h2>Constatare înainte de reparație</h2>
<p>Orice lucrare începe cu o verificare. Ascultăm ce ai observat – zgomote, vibrații, martori aprinși în bord – apoi verificăm mașina pe elevator și, când este cazul, prin <a href="/servicii/diagnosticare-auto">diagnosticare computerizată</a>. Primești lista lucrărilor recomandate, cu explicații despre ce este urgent și ce mai poate aștepta.</p>
<h2>Piese și manoperă</h2>
<p>Înainte de a începe, stabilim împreună ce piese se montează. Lucrările suplimentare descoperite pe parcurs nu se execută fără acordul tău.</p>
<p>Ai o flotă de mașini de întreținut? Vezi pagina <a href="/flote-auto">Flote auto</a>. Pentru o programare, folosește <a href="/programari">formularul de programare</a> sau sună-ne.</p>
HTML,
        'process_steps' => [
            ['title' => 'Discuția inițială', 'text' => 'Notăm simptomele observate și istoricul de întreținere al mașinii.'],
            ['title' => 'Verificarea', 'text' => 'Inspectăm mașina pe elevator și, dacă este cazul, o testăm sau o diagnosticăm.'],
            ['title' => 'Lista lucrărilor', 'text' => 'Primești lucrările recomandate, explicate și ordonate după urgență.'],
            ['title' => 'Reparația', 'text' => 'Executăm lucrările aprobate, cu piesele stabilite împreună.'],
            ['title' => 'Verificarea finală', 'text' => 'Probăm mașina și îți predăm documentele lucrării.'],
        ],
        'benefits' => [
            ['title' => 'Mecanică și caroserie în același atelier', 'text' => 'Util mai ales pentru reparațiile după accident.', 'icon' => 'tools'],
            ['title' => 'Explicații pe înțeles', 'text' => 'Afli ce este urgent și ce mai poate aștepta.', 'icon' => 'document'],
            ['title' => 'Fără lucrări neaprobate', 'text' => 'Orice lucrare suplimentară se face doar cu acordul tău.', 'icon' => 'check'],
            ['title' => 'Garanție pentru lucrările efectuate', 'text' => 'Condițiile îți sunt comunicate la predare.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Pot veni cu piesele mele?', 'answer' => 'Discutăm fiecare situație în parte la programare. Pentru piesele aduse de client, răspunderea atelierului privește manopera, nu calitatea piesei.'],
            ['question' => 'Faceți și revizii periodice?', 'answer' => 'Da: schimb de ulei și filtre, verificarea frânelor, a suspensiei și a nivelurilor, conform recomandărilor producătorului mașinii.'],
            ['question' => 'Aflu costul înainte de reparație?', 'answer' => 'Da. După constatare primești lista lucrărilor și oferta. Dacă pe parcurs apare ceva neprevăzut, te contactăm înainte de a continua.'],
            ['question' => 'Reparați orice marcă?', 'answer' => 'Lucrăm pe majoritatea mărcilor uzuale de autoturisme și autoutilitare. Pentru lucrări speciale, spune-ne modelul la programare și confirmăm dacă le putem prelua.'],
        ],
    ],
    [
        'slug' => 'diagnosticare-auto',
        'title' => 'Diagnosticare auto computerizată',
        'short_title' => 'Diagnosticare auto',
        'category' => 'Mecanică și diagnoză',
        'icon' => 'diagnostic',
        'animation' => 'diagnostic',
        'hero' => 'autoturism-albastru-capota-ridicata',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Diagnosticare auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Diagnosticare auto computerizată în Târgu Mureș: citirea și interpretarea codurilor de eroare, verificări după accident și înainte de reparație.',
        'excerpt' => 'Citim și interpretăm erorile memorate de calculatoarele mașinii, ca să aflăm cauza reală a unui martor aprins sau a unei funcționări neregulate.',
        'body' => <<<'HTML'
<p>Mașinile actuale își supraveghează singure funcționarea, prin zeci de senzori și mai multe unități electronice. Când ceva nu este în parametri, sistemul memorează un cod de eroare și, uneori, aprinde un martor în bord. Diagnosticarea computerizată înseamnă citirea acestor informații cu un tester conectat la mașină și, mai ales, interpretarea lor corectă.</p>
<h2>Când este utilă diagnosticarea</h2>
<ul>
<li>s-a aprins un martor în bord: motor, ABS, airbag, ESP;</li>
<li>mașina merge neregulat, consumă mai mult sau pornește greu;</li>
<li>după un accident, pentru a verifica sistemele electronice și airbagurile;</li>
<li>înainte de o reparație, pentru a confirma cauza și a evita schimbarea de piese „la ghici”;</li>
<li>înainte de cumpărarea unei mașini rulate, ca verificare suplimentară.</li>
</ul>
<h2>Ce primești</h2>
<p>Un cod de eroare indică zona problemei, nu neapărat piesa defectă. De aceea, citirea codurilor este urmată de verificări: valori măsurate în timp real, starea conectorilor și a cablajului, teste ale componentelor. La final îți explicăm ce am găsit, ce recomandăm și ce se poate întâmpla dacă problema este amânată.</p>
<h2>Limitele unei diagnosticări</h2>
<p>Testerul nu „vede” uzura mecanică, de exemplu la suspensie sau la frâne; pentru acestea este nevoie de verificarea pe elevator. Iar ștergerea erorilor fără remedierea cauzei doar amână problema. Dacă diagnosticarea arată că este nevoie de o reparație, o putem prelua în cadrul serviciului de <a href="/servicii/mecanica-auto">mecanică auto</a>.</p>
<p>Pentru programare, folosește <a href="/programari">formularul de programare</a> și descrie pe scurt ce ai observat.</p>
HTML,
        'process_steps' => [
            ['title' => 'Descrierea simptomelor', 'text' => 'Ne spui ce ai observat și în ce condiții apare problema.'],
            ['title' => 'Citirea erorilor', 'text' => 'Conectăm testerul și citim codurile memorate de unitățile electronice.'],
            ['title' => 'Verificări suplimentare', 'text' => 'Analizăm valorile măsurate și verificăm componentele indicate.'],
            ['title' => 'Explicarea rezultatului', 'text' => 'Îți prezentăm cauza probabilă și lucrările recomandate.'],
        ],
        'benefits' => [
            ['title' => 'Cauza, nu doar codul', 'text' => 'Interpretăm erorile și verificăm, în loc să schimbăm piese la întâmplare.', 'icon' => 'diagnostic'],
            ['title' => 'Verificare după accident', 'text' => 'Controlăm sistemele electronice afectate de impact.', 'icon' => 'check'],
            ['title' => 'Rezultat explicat', 'text' => 'Pleci cu o imagine clară a stării mașinii.', 'icon' => 'document'],
            ['title' => 'Reparația, în același atelier', 'text' => 'Lucrările recomandate pot fi făcute tot la noi.', 'icon' => 'tools'],
        ],
        'faqs' => [
            ['question' => 'Diagnosticarea arată exact piesa defectă?', 'answer' => 'Nu întotdeauna. Codul de eroare arată circuitul sau sistemul cu probleme; pentru a confirma piesa defectă sunt necesare verificări suplimentare, pe care le facem înainte de a recomanda o înlocuire.'],
            ['question' => 'Mi s-a aprins martorul de motor. Mai pot circula?', 'answer' => 'Depinde de cauză. Dacă martorul clipește sau mașina merge vizibil neregulat, oprește și cere sfatul unui service. Dacă stă aprins continuu și mașina merge normal, programează o diagnosticare cât mai curând.'],
            ['question' => 'Puteți doar să ștergeți erorile?', 'answer' => 'Putem, dar ștergerea fără remedierea cauzei nu rezolvă problema: eroarea revine. Recomandăm întâi identificarea cauzei.'],
            ['question' => 'Este necesară diagnosticarea după un accident?', 'answer' => 'Este recomandată, mai ales dacă s-au declanșat airbagurile sau au fost afectate zona frontală, senzorii ori cablajul. Unele defecte electronice nu se observă din exterior.'],
        ],
    ],
    [
        'slug' => 'constatare-auto',
        'title' => 'Constatare auto și evaluarea daunei',
        'short_title' => 'Constatare auto',
        'category' => 'Daune și asigurări',
        'icon' => 'claim',
        'animation' => 'bodywork',
        'hero' => 'autoturism-alb-avarie-spate',
        'show_on_home' => true,
        'is_published' => true,
        'meta_title' => 'Constatare auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Constatare auto în Târgu Mureș: evaluăm avariile, întocmim lista de reparații și te ajutăm cu pașii dosarului de daună. Trimite fotografiile.',
        'excerpt' => 'Evaluăm avariile mașinii, stabilim lucrările necesare și îți explicăm pașii următori – pe cont propriu sau pe dosar de daună.',
        'body' => <<<'HTML'
<p>Înainte de orice reparație trebuie să știi exact ce este de făcut. Constatarea este etapa în care mașina este examinată, avariile sunt notate și fotografiate, iar lucrările necesare sunt trecute într-o listă clară. Pe baza ei se întocmește oferta de reparație sau, în cazul unei daune asigurate, se discută cu asigurătorul.</p>
<h2>Cum decurge constatarea în atelier</h2>
<ol>
<li><strong>Primirea mașinii.</strong> Stabilim o programare, preluăm mașina și completăm documentele de primire.</li>
<li><strong>Discuția cu proprietarul.</strong> Aflăm cum s-a produs dauna, ce simptome au apărut și ce așteptări ai.</li>
<li><strong>Inspecția vizuală.</strong> Examinăm exteriorul și interiorul, notăm și fotografiem avariile vizibile.</li>
<li><strong>Verificări funcționale.</strong> Unde este cazul, testăm sistemele afectate și facem o <a href="/servicii/diagnosticare-auto">diagnosticare computerizată</a>.</li>
<li><strong>Inspecția detaliată.</strong> Ridicăm mașina pe elevator și demontăm ce este necesar pentru a vedea piesele din spatele zonei lovite.</li>
<li><strong>Lista de reparații.</strong> Trecem piesele de înlocuit și operațiunile necesare.</li>
<li><strong>Discutarea rezultatului.</strong> Îți explicăm constatările și variantele de reparație.</li>
<li><strong>Aprobarea lucrărilor.</strong> Reparația se programează doar după acordul tău sau, pe dosar de daună, și după acceptul asigurătorului.</li>
</ol>
<h2>Constatare pentru dosarul de daună</h2>
<p>La daunele asigurate, constatarea oficială și stabilirea despăgubirii aparțin asigurătorului. Rolul atelierului este să evalueze tehnic mașina, să semnaleze avariile descoperite la demontare și să solicite, dacă este cazul, o constatare suplimentară. Pașii unui dosar sunt descriși pe pagina <a href="/dosare-de-dauna">Dosare de daună</a>, iar diferențele dintre RCA și CASCO pe pagina <a href="/reparatii-prin-asigurare">Reparații prin asigurare</a>.</p>
<h2>Evaluare preliminară din fotografii</h2>
<p>Pentru o primă părere nu trebuie să vii la atelier: <a href="/cerere-oferta">trimite fotografiile avariei</a> și descrie pe scurt ce s-a întâmplat. Evaluarea din fotografii este orientativă; cea completă se face cu mașina în atelier.</p>
HTML,
        'process_steps' => [
            ['title' => 'Programare și primire', 'text' => 'Stabilim data, preluăm mașina și documentele necesare.'],
            ['title' => 'Inspecție și fotografii', 'text' => 'Notăm și fotografiem avariile vizibile.'],
            ['title' => 'Verificări detaliate', 'text' => 'Verificăm pe elevator, demontăm unde este necesar, diagnosticăm sistemele afectate.'],
            ['title' => 'Lista de reparații', 'text' => 'Întocmim lista pieselor și a operațiunilor.'],
            ['title' => 'Pașii următori', 'text' => 'Îți explicăm variantele: reparație pe cont propriu sau pe dosar de daună.'],
        ],
        'benefits' => [
            ['title' => 'Imagine completă a avariei', 'text' => 'Afli și ce nu se vede din exterior.', 'icon' => 'camera'],
            ['title' => 'Listă clară de lucrări', 'text' => 'Piese și operațiuni trecute explicit.', 'icon' => 'document'],
            ['title' => 'Îndrumare pentru dosarul de daună', 'text' => 'Îți explicăm ce ai de făcut în relația cu asigurătorul.', 'icon' => 'claim'],
            ['title' => 'Evaluare preliminară din fotografii', 'text' => 'Poți începe fără drum la atelier.', 'icon' => 'phone'],
        ],
        'faqs' => [
            ['question' => 'Constatarea voastră înlocuiește constatarea asigurătorului?', 'answer' => 'Nu. La daunele asigurate, constatarea oficială și valoarea despăgubirii sunt stabilite de asigurător. Evaluarea noastră este tehnică și servește reparației și, la nevoie, solicitării unei constatări suplimentare.'],
            ['question' => 'Ce documente să am la mine?', 'answer' => 'Actul de identitate, certificatul de înmatriculare (talonul) și, dacă există, documentele accidentului: constatarea amiabilă sau documentele de la poliție și datele dosarului de daună. Lista exactă poate diferi în funcție de asigurător.'],
            ['question' => 'Pot cere o evaluare fără să repar mașina la voi?', 'answer' => 'Da. După constatare primești lista de lucrări și oferta, iar decizia de a repara îți aparține.'],
            ['question' => 'Cât de precisă este evaluarea din fotografii?', 'answer' => 'Este orientativă. Fotografiile arată avariile exterioare, dar nu și piesele afectate din spatele lor. Evaluarea fermă se face în atelier.'],
        ],
    ],
    [
        'slug' => 'climatizare-auto',
        'title' => 'Climatizare auto',
        'short_title' => 'Climatizare auto',
        'category' => 'Mecanică și diagnoză',
        'icon' => 'tools',
        'animation' => 'diagnostic',
        'hero' => null,
        'show_on_home' => false,
        'is_published' => false,
        'meta_title' => 'Climatizare auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Verificarea și întreținerea instalației de aer condiționat auto în Târgu Mureș: diagnosticare, încărcare cu agent frigorific și igienizare.',
        'excerpt' => 'Verificarea, încărcarea și igienizarea instalației de aer condiționat, plus remedierea defecțiunilor care fac ca aerul să nu mai răcească.',
        'body' => <<<'HTML'
<p>Instalația de aer condiționat are nevoie de întreținere periodică pentru a răci eficient și pentru a nu deveni o sursă de mirosuri neplăcute. Serviciul de climatizare cuprinde verificarea instalației, identificarea defecțiunilor, încărcarea cu agent frigorific și igienizarea sistemului.</p>
<h2>Semne că instalația are nevoie de verificare</h2>
<ul>
<li>aerul nu mai răcește ca înainte;</li>
<li>apar mirosuri neplăcute la pornirea ventilației;</li>
<li>geamurile se dezaburesc greu;</li>
<li>se aud zgomote neobișnuite la cuplarea compresorului.</li>
</ul>
<h2>Ce cuprinde lucrarea</h2>
<p>Verificăm presiunile și etanșeitatea instalației, căutăm eventualele pierderi și completăm agentul frigorific. Igienizarea presupune curățarea traseelor de aer și, de regulă, înlocuirea filtrului de habitaclu. După un accident frontal verificăm și condensatorul, aflat în spatele barei.</p>
<p>Pentru defecțiuni electronice ale climatizării folosim <a href="/servicii/diagnosticare-auto">diagnosticarea computerizată</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Verificarea instalației', 'text' => 'Controlăm presiunile, etanșeitatea și funcționarea compresorului.'],
            ['title' => 'Remedierea pierderilor', 'text' => 'Identificăm și reparăm eventualele neetanșeități.'],
            ['title' => 'Încărcarea', 'text' => 'Completăm agentul frigorific la cantitatea prevăzută de producător.'],
            ['title' => 'Igienizarea', 'text' => 'Curățăm traseele de aer și înlocuim filtrul de habitaclu.'],
        ],
        'benefits' => [
            ['title' => 'Verificare înainte de încărcare', 'text' => 'Căutăm cauza pierderii, nu doar completăm agentul.', 'icon' => 'check'],
            ['title' => 'Aer mai curat în habitaclu', 'text' => 'Igienizarea reduce mirosurile neplăcute.', 'icon' => 'shield'],
        ],
        'faqs' => [
            ['question' => 'Cât de des trebuie verificată instalația de climatizare?', 'answer' => 'Urmează recomandările producătorului mașinii. Ca regulă generală, o verificare periodică și schimbarea filtrului de habitaclu ajută la funcționarea corectă a instalației.'],
            ['question' => 'De ce nu mai răcește aerul condiționat?', 'answer' => 'Cele mai frecvente cauze sunt pierderea de agent frigorific, un condensator deteriorat sau o defecțiune a compresorului. Cauza exactă se stabilește la verificare.'],
            ['question' => 'Igienizarea elimină mirosul?', 'answer' => 'În cele mai multe cazuri îl reduce semnificativ, mai ales împreună cu înlocuirea filtrului de habitaclu. Dacă mirosul persistă, este nevoie de verificări suplimentare.'],
            ['question' => 'Verificați climatizarea după un accident?', 'answer' => 'Da. La impacturile frontale, condensatorul și conductele pot fi avariate, chiar dacă instalația pare să funcționeze.'],
        ],
    ],
    [
        'slug' => 'electrica-auto',
        'title' => 'Electrică auto',
        'short_title' => 'Electrică auto',
        'category' => 'Mecanică și diagnoză',
        'icon' => 'diagnostic',
        'animation' => 'diagnostic',
        'hero' => null,
        'show_on_home' => false,
        'is_published' => false,
        'meta_title' => 'Electrică auto Târgu Mureș | Plastic and Glass',
        'meta_description' => 'Electrică auto în Târgu Mureș: verificarea bateriei și a sistemului de încărcare, lumini, cablaje și remedierea defecțiunilor electrice.',
        'excerpt' => 'Verificarea și remedierea defecțiunilor electrice: baterie și încărcare, lumini, cablaje, consumatori care nu mai funcționează.',
        'body' => <<<'HTML'
<p>O defecțiune electrică poate însemna un bec care nu se aprinde sau o mașină care nu mai pornește. Serviciul de electrică auto acoperă verificarea și remedierea problemelor din instalația electrică a mașinii, de la baterie și alternator până la cablaje și consumatori.</p>
<h2>Situații frecvente</h2>
<ul>
<li>mașina pornește greu sau bateria se descarcă;</li>
<li>lumini, geamuri electrice sau închidere centralizată care nu mai funcționează;</li>
<li>siguranțe care se ard în mod repetat;</li>
<li>cablaje și conectori deteriorați în urma unui accident.</li>
</ul>
<h2>Cum lucrăm</h2>
<p>Începem cu măsurători: starea bateriei, tensiunea de încărcare, consumul în repaus. Căutăm apoi cauza pe circuitul afectat, cu ajutorul schemelor electrice și al <a href="/servicii/diagnosticare-auto">diagnosticării computerizate</a>. După un accident, refacem cablajele și conectorii afectați în cadrul <a href="/servicii/reparatii-caroserie">reparației de caroserie</a>.</p>
HTML,
        'process_steps' => [
            ['title' => 'Măsurători inițiale', 'text' => 'Verificăm bateria, încărcarea și consumul în repaus.'],
            ['title' => 'Localizarea defectului', 'text' => 'Urmărim circuitul afectat și verificăm conectorii și siguranțele.'],
            ['title' => 'Remedierea', 'text' => 'Reparăm cablajul sau înlocuim componenta defectă.'],
            ['title' => 'Verificarea finală', 'text' => 'Testăm funcționarea consumatorilor și ștergem erorile memorate.'],
        ],
        'benefits' => [
            ['title' => 'Căutăm cauza', 'text' => 'Nu înlocuim piese înainte de a confirma defectul.', 'icon' => 'diagnostic'],
            ['title' => 'Cablaje refăcute după accident', 'text' => 'În cadrul aceleiași reparații de caroserie.', 'icon' => 'tools'],
        ],
        'faqs' => [
            ['question' => 'De ce se descarcă bateria peste noapte?', 'answer' => 'Cauzele obișnuite sunt o baterie uzată, un consumator care rămâne alimentat sau o problemă de încărcare. Măsurătorile arată care dintre ele este cea reală.'],
            ['question' => 'Puteți verifica bateria fără să o schimbați?', 'answer' => 'Da. Testăm bateria și sistemul de încărcare și îți spunem dacă este nevoie de înlocuire.'],
            ['question' => 'Reparați cablaje deteriorate?', 'answer' => 'În multe cazuri, da. Dacă un cablaj este afectat pe o porțiune mare sau într-o zonă cu rol de siguranță, recomandăm înlocuirea lui.'],
            ['question' => 'O siguranță arsă repetat este o problemă?', 'answer' => 'Da, indică un scurtcircuit sau un consumator defect pe acel circuit. Nu monta o siguranță de valoare mai mare; cauza trebuie găsită.'],
        ],
    ],
];
