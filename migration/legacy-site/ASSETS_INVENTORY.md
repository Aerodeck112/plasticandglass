# ASSETS_INVENTORY – plasticandglass.ro

Generat la 2026-12-17. Manifest complet (inclusiv sha256 întreg, variante referite): `assets/manifest.json` și `data/images.json`.

## Sumar

- **74 fișiere** descărcate în `assets/uploads/` (structura `an/lună/` din WordPress păstrată), total **50.3 MB**.
- Toate sunt la **rezoluția originală** încărcată (fără sufix `-300x200`); variantele redimensionate nu au fost descărcate.
- Formate: PNG × 47, JPEG × 27. **Nu există niciun SVG, PDF sau alt document** legat din site.
- După origine: terț (stock, cu logo suprapus): 23, autentic: 21, terț (temă demo): 8, proprietar: 7, terț (stock): 5, terț (Canva/stock): 5, probabil autentic: 2, proprietar (grafică cu afirmație): 1, mixt/incert: 1, terț: 1.
- Imagini rupte pe site (404, nedescărcabile): `wp-content/uploads/2022/05/pic-24.jpg` și `wp-content/uploads/2022/05/pic-5.jpg` (fundalurile casetelor de pe `/despre-noi/`).
- CSS salvat doar pentru analiză (nu pentru reutilizare) în `raw/css/` (27 fișiere: CSS-ul Elementor per pagină, tema, fonturile).

## ⚠️ Fișiere NEDESCĂRCATE intenționat (date personale)

Biblioteca media WordPress conține **113 fișiere care nu aparțin editorului site-ului** (108 încărcate anonim – `author=0` – între 23.02.2026 și 29.11.2026, plus 5 încărcate de utilizatori interni autentificați). Datele, numele de fișiere (`inbound…`, `WhatsApp-Image…`, `IMG_…`, `Itp…`) și faptul că apar după lansarea formularelor arată că sunt **pozele și taloanele încărcate de clienți prin cele două formulare**. Ele sunt:

- listate public prin `GET /wp-json/wp/v2/media` (fără autentificare) și accesibile direct prin URL;
- **nu** sunt folosite în nicio pagină.

Nu au fost descărcate și nu au fost deschise. În `raw/api/media-p*.json` intrările respective au fost **redactate** (rămân doar id, dată, autor). Aceasta este o problemă GDPR a site-ului actual (taloane = nume, adresă, serie șasiu) – vezi `MIGRATION_REPORT.md`. Dacă proprietarul dorește migrarea lor, se face printr-un export privat din WordPress, direct pe discul `private` al noii aplicații.

## Cum am judecat originea / licența

| Verdict | Criterii folosite |
|---|---|
| **proprietar** | Logo-ul firmei și grafice simple cu logo. |
| **autentic** | Nume de fișier în formatul de export Facebook (`NNN_NNN_NNN_n.jpg`, adică fotografii luate de pe pagina de Facebook a firmei) sau WhatsApp; conținut: mașini avariate/în lucru într-un atelier real, aceeași hală în mai multe cadre, watermark cu logo. |
| **probabil autentic** | Arată a fotografii de telefon din curtea atelierului, dar au trecut prin Canva (nume `Untitled-design-…`). De confirmat cu proprietarul. |
| **terț (stock, cu logo suprapus)** | Aspect de fotografie de studio/stock (iluminare, modele cu echipament impecabil, mașini sport), export Canva `Untitled-design-NN.png` cu logo adăugat. Canva nu transferă automat dreptul de utilizare în afara platformei pentru toate elementele – **licența trebuie confirmată** sau imaginea înlocuită. |
| **terț (temă demo)** | Fișiere `pic-NN` încărcate în 05.2022 odată cu șablonul „Royal Elementor Kit – carwash”. Nu se reutilizează. |
| **terț (stock) – insigne** | „100% Best Quality”, „100% Money Back Guarantee”, emoji „like”: stock + afirmații nepermise de regulile proiectului. Se elimină. |

Judecata este vizuală (planșe de contact generate local) + după numele fișierelor; nu am făcut căutare inversă de imagini. Tot ce nu este „proprietar”/„autentic” trebuie tratat ca **neconfirmat**.

## Manifest

| # | Fișier local (`assets/uploads/…`) | Dimensiuni | Octeți | sha256 (12) | Categorie | Origine | Încredere | Folosit pe | Reutilizare |
|---|---|---|---|---|---|---|---|---|---|
| 1 | `2022/05/Untitled-design-66.png` | 220×130 | 27,456 | `4c005ed1d0dd` | logo | proprietar | sigur | /, /bare-de-protectie/, /constatare/, /contact/, /crm/, /despre-noi/, /dosare-de-dauna/, /galerie/, /galerie/page/2/, /g | DA |
| 2 | `2022/05/Untitled-design-67.png` | 440×260 | 68,628 | `f761b8375c2d` | logo | proprietar | sigur | /, /bare-de-protectie/, /constatare/, /contact/, /crm/, /despre-noi/, /dosare-de-dauna/, /galerie/, /galerie/page/2/, /g | DA |
| 3 | `2022/05/pic-15.png` | 1920×381 | 225 | `40a16309947e` | șablon | terț (temă demo) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 4 | `2022/05/pic-16-e1652254414184.jpg` | 1800×261 | 68,381 | `20a969051d23` | șablon | terț (temă demo) | ridicat – NU se reutilizează | /, /bare-de-protectie/, /constatare/, /contact/, /crm/, /despre-noi/, /dosare-de-dauna/, /galerie/, /galerie/page/2/, /g | NU / după confirmare |
| 5 | `2022/05/pic-26.jpg` | 700×350 | 12,393 | `117827d27df1` | șablon | terț (temă demo) | ridicat – NU se reutilizează | doar CSS | NU / după confirmare |
| 6 | `2022/05/pic-29.jpg` | 500×495 | 36,965 | `30ac32999e34` | șablon | terț (temă demo) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 7 | `2022/05/pic-31.png` | 720×464 | 1,737 | `80eebf4ff4c3` | șablon | terț (temă demo) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 8 | `2022/05/pic-32.png` | 720×464 | 2,314 | `b345b956e176` | șablon | terț (temă demo) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 9 | `2022/05/pic-33.png` | 720×464 | 2,436 | `a5303d9d8181` | șablon | terț (temă demo) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 10 | `2022/05/pic-34.jpg` | 1800×662 | 139,973 | `a0ca6825fc3b` | șablon | terț (temă demo) | ridicat – NU se reutilizează | doar CSS | NU / după confirmare |
| 11 | `2024/04/20.png` | 500×500 | 15,914 | `2ae718f860a6` | grafică | proprietar (grafică cu afirmație) | mediu | / | NU / după confirmare |
| 12 | `2024/04/302230143_5837512849593533_6217425321647983674_n.jpg` | 2048×2048 | 1,229,674 | `2474ec71cc7a` | foto-atelier | autentic | ridicat | /, /dosare-de-dauna/, /galerie/, /galerie/page/2/, /galerie/page/3/, /galerie/page/4/, /tinichigerie/ | DA |
| 13 | `2024/04/303075417_567164145085941_7993386516788343095_n.jpg` | 1004×1004 | 44,785 | `6577f03bb516` | logo | proprietar | sigur | nefolosit în pagini | DA |
| 14 | `2024/04/308615072_583019726833716_8103322882158622969_n.jpg` | 2048×2048 | 864,683 | `aa9881399ddd` | foto-atelier | autentic | ridicat | /, /galerie/ | DA |
| 15 | `2024/04/310296441_592347519234270_6017315854492595216_n.jpg` | 2048×2048 | 1,111,189 | `a9674813da39` | foto-atelier | autentic | ridicat | /galerie/ | DA |
| 16 | `2024/04/311247901_600756871726668_3668995976048531133_n.jpg` | 2048×2048 | 876,492 | `52d6deeb0933` | foto-atelier | autentic | ridicat | /, /galerie/ | DA |
| 17 | `2024/04/315389880_628388822296806_1197206838841160074_n.jpg` | 1638×2048 | 706,187 | `2ef658e79b73` | foto-atelier | autentic | ridicat | /galerie/, /parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/ | DA |
| 18 | `2024/04/316286101_634277935041228_3326119946543583537_n-1.jpg` | 1080×1080 | 266,281 | `1fe94aa65ae2` | foto-atelier | autentic | ridicat | /, /galerie/ | DA |
| 19 | `2024/04/322958433_907991816914130_4923150123748368222_n.jpg` | 865×1080 | 142,038 | `c39dc62afe4d` | foto-atelier | autentic | ridicat | /galerie/ | DA |
| 20 | `2024/04/329263206_1697636174028958_4339229844339354378_n.jpg` | 865×1080 | 127,057 | `56ad7a529eb6` | foto-atelier | autentic | ridicat | /galerie/ | DA |
| 21 | `2024/04/334469287_621786649761771_1833321446640867382_n.jpg` | 865×1080 | 113,644 | `347b86f00998` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 22 | `2024/04/337518175_244734607933795_8598607944742866700_n.jpg` | 1368×1710 | 441,585 | `a470e488787a` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 23 | `2024/04/340837013_1666215607148624_7384051474338356339_n.jpg` | 1024×1024 | 273,110 | `26141e2d0fce` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 24 | `2024/04/342802257_2069080970090614_706853377027266938_n.jpg` | 2048×2048 | 954,798 | `7bf4c12ffea8` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 25 | `2024/04/361605923_799323801869973_9007916093534111005_n.jpg` | 2048×2048 | 1,257,522 | `b2dea1b0ecb0` | foto-atelier | autentic | ridicat | /bare-de-protectie/, /galerie/page/2/ | DA |
| 26 | `2024/04/362694160_808281960974157_8650264106634199363_n.jpg` | 2048×2048 | 1,411,889 | `fdef157e8a1d` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 27 | `2024/04/363769526_804956171306736_7173503420135144211_n.jpg` | 2048×2048 | 787,144 | `d43fc7d4efe5` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 28 | `2024/04/366747384_812334507235569_527392709801150015_n.jpg` | 2048×2048 | 1,075,152 | `05f57a35dfba` | foto-atelier | autentic | ridicat | /galerie/page/2/ | DA |
| 29 | `2024/04/368250276_816476606821359_5627341692296781517_n.jpg` | 2048×2048 | 1,122,798 | `950be2c53dc1` | foto-atelier | autentic | ridicat | /dosare-de-dauna/, /galerie/page/3/ | DA |
| 30 | `2024/04/371771521_823250232810663_4650833210858590061_n.jpg` | 1024×1024 | 301,837 | `3d794ca859f7` | foto-atelier | autentic | ridicat | /despre-noi/, /galerie/page/3/ | DA |
| 31 | `2024/04/371783018_823249849477368_681000155290829_n.jpg` | 1024×1024 | 242,891 | `b988efa6bf91` | foto-atelier | autentic | ridicat | /galerie/page/3/ | DA |
| 32 | `2024/04/371878343_823249679477385_4654432977442324968_n.jpg` | 1024×1024 | 293,363 | `c33a268718d9` | foto-atelier | autentic | ridicat | /galerie/page/3/ | DA |
| 33 | `2024/04/Untitled-design-100.png` | 300×300 | 23,000 | `3dae65b0c738` | insignă | terț (stock) | ridicat – NU se reutilizează | nefolosit în pagini | NU / după confirmare |
| 34 | `2024/04/Untitled-design-2024-03-04T101004.630.png` | 940×788 | 1,107,383 | `da551221d4f4` | colaj | mixt/incert | scăzut – DE VERIFICAT MANUAL | nefolosit în pagini | NU / după confirmare |
| 35 | `2024/04/Untitled-design-2024-04-26T110309.336.png` | 300×300 | 25,772 | `daab1a55de51` | insignă | terț (stock) | ridicat – NU se reutilizează | / | NU / după confirmare |
| 36 | `2024/04/Untitled-design-2024-04-26T110419.926.png` | 300×300 | 31,244 | `fe4a41dfd0dd` | insignă | terț (stock) | ridicat – NU se reutilizează | / | NU / după confirmare |
| 37 | `2024/04/Untitled-design-61.png` | 1700×957 | 1,982,277 | `7a408a8953ba` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | / | NU / după confirmare |
| 38 | `2024/04/Untitled-design-62.png` | 1700×957 | 2,861,868 | `9fcaa67fb765` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | / | NU / după confirmare |
| 39 | `2024/04/Untitled-design-63.png` | 1700×957 | 2,453,993 | `ba668fc393f2` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | / | NU / după confirmare |
| 40 | `2024/04/Untitled-design-64.png` | 1700×957 | 2,478,623 | `72babf8a01d6` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | / | NU / după confirmare |
| 41 | `2024/04/Untitled-design-68.png` | 1920×626 | 755,825 | `af407dd104c3` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | nefolosit în pagini | NU / după confirmare |
| 42 | `2024/04/Untitled-design-69.png` | 300×300 | 27,639 | `bae4ae3b626f` | iconiță | terț (Canva/stock) | ridicat – necesită licență sau înlocuire | / | NU / după confirmare |
| 43 | `2024/04/Untitled-design-70.png` | 300×300 | 26,112 | `dd89b56022ec` | iconiță | terț (Canva/stock) | ridicat – necesită licență sau înlocuire | / | NU / după confirmare |
| 44 | `2024/04/Untitled-design-71-1.png` | 1920×626 | 96,499 | `83c4ead0fdfe` | banner-logo | proprietar | ridicat | nefolosit în pagini | DA |
| 45 | `2024/04/Untitled-design-71.png` | 1920×626 | 96,499 | `83c4ead0fdfe` | banner-logo | proprietar | ridicat | nefolosit în pagini | DA |
| 46 | `2024/04/Untitled-design-72.png` | 1920×626 | 799,912 | `1cd94f41d5e2` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 47 | `2024/04/Untitled-design-73.png` | 1920×626 | 664,514 | `d1878388b742` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 48 | `2024/04/Untitled-design-74.png` | 300×300 | 11,276 | `855f6e949353` | iconiță | terț (Canva/stock) | ridicat – necesită licență sau înlocuire | / | NU / după confirmare |
| 49 | `2024/04/Untitled-design-76.png` | 300×300 | 7,960 | `0da108e80354` | iconiță | terț (Canva/stock) | ridicat – necesită licență sau înlocuire | / | NU / după confirmare |
| 50 | `2024/04/Untitled-design-77.png` | 300×300 | 9,680 | `ad16cd3a4b9f` | iconiță | terț (Canva/stock) | ridicat – necesită licență sau înlocuire | / | NU / după confirmare |
| 51 | `2024/04/Untitled-design-78.png` | 1800×436 | 384,674 | `d0bcd5aa7975` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | nefolosit în pagini | NU / după confirmare |
| 52 | `2024/04/Untitled-design-79.png` | 574×358 | 207,583 | `dc0056f919c4` | ilustrație | terț | mediu – DE VERIFICAT MANUAL | / | NU / după confirmare |
| 53 | `2024/04/Untitled-design-80.png` | 1800×641 | 837,545 | `24279fe9a3ab` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | nefolosit în pagini | NU / după confirmare |
| 54 | `2024/04/Untitled-design-81.png` | 1800×641 | 1,245,916 | `f77cabbf2699` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 55 | `2024/04/Untitled-design-83.png` | 1800×436 | 333,447 | `839ef9e6771a` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 56 | `2024/04/Untitled-design-84.png` | 800×533 | 544,334 | `290840635ba7` | before-after | probabil autentic | mediu – DE VERIFICAT MANUAL | / | DA |
| 57 | `2024/04/Untitled-design-85.png` | 800×533 | 707,798 | `ce5dad9d9451` | before-after | probabil autentic | mediu – DE VERIFICAT MANUAL | / | DA |
| 58 | `2024/04/Untitled-design-86.png` | 500×496 | 120,328 | `cd6ac963b0b3` | ilustrație | terț (stock) | ridicat – necesită licență sau înlocuire | /parbrize-vopsitorie-tinichigerie/ | NU / după confirmare |
| 59 | `2024/04/Untitled-design-87.png` | 1024×1024 | 1,595,569 | `ad2d01fe5822` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | /bare-de-protectie/ | NU / după confirmare |
| 60 | `2024/04/Untitled-design-88.png` | 1024×1024 | 1,139,596 | `146f31c9b6d5` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | /constatare/ | NU / după confirmare |
| 61 | `2024/04/Untitled-design-89.png` | 1024×1024 | 1,350,119 | `362c41e1a306` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | /constatare/ | NU / după confirmare |
| 62 | `2024/04/Untitled-design-90.png` | 1024×1024 | 1,331,946 | `7feb30e87297` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | /tinichigerie/ | NU / după confirmare |
| 63 | `2024/04/Untitled-design-91.png` | 1800×641 | 1,374,822 | `e0a98a00922a` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 64 | `2024/04/Untitled-design-92.png` | 1800×641 | 993,931 | `e8ec6bde31e0` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 65 | `2024/04/Untitled-design-93.png` | 1800×641 | 1,772,487 | `935b31e01aa5` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 66 | `2024/04/Untitled-design-94.png` | 1800×641 | 1,353,876 | `9db335e81623` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 67 | `2024/04/Untitled-design-95.png` | 1800×641 | 1,337,132 | `210feee866eb` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 68 | `2024/04/Untitled-design-96.png` | 1800×641 | 1,572,427 | `e4e4db0c89aa` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 69 | `2024/04/Untitled-design-97.png` | 1800×641 | 2,646,577 | `f75a0681e3ce` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | doar CSS | NU / după confirmare |
| 70 | `2024/04/Untitled-design-98.png` | 1024×1024 | 1,726,931 | `206d5b8af848` | foto-stock | terț (stock, cu logo suprapus) | ridicat – necesită confirmarea licenței | /parbrize-targu-mures-montaj-si-reparatii-auto-plastic-and-glass/ | NU / după confirmare |
| 71 | `2024/04/Untitled-design-99.png` | 300×300 | 58,604 | `77d73b6159ba` | insignă | terț (stock) | ridicat – NU se reutilizează | / | NU / după confirmare |
| 72 | `2024/04/WhatsApp-Image-2024-03-04-at-10.09.04.jpeg` | 1200×1600 | 203,282 | `3ebac30d2133` | foto-atelier | autentic | ridicat | / | DA |
| 73 | `2024/04/cropped-303075417_567164145085941_7993386516788343095_n.jpg` | 512×512 | 23,538 | `79a361ff27e5` | logo | proprietar | sigur | /, /bare-de-protectie/, /constatare/, /contact/, /crm/, /despre-noi/, /dosare-de-dauna/, /galerie/, /galerie/page/2/, /g | DA |
| 74 | `2024/04/images.png` | 225×225 | 5,426 | `f62d2fc1fe71` | logo | proprietar | sigur | /, /bare-de-protectie/ | DA |

## URL sursă și text alt

Textul alt original este, la aproape toate imaginile, același șir de cuvinte-cheie (marcat „KW” mai jos). Texte alt reale:

| Fișier | URL sursă | Alt |
|---|---|---|
| `Untitled-design-66.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/Untitled-design-66.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-67.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/Untitled-design-67.png | — (gol) |
| `pic-15.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-15.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-16-e1652254414184.jpg` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-16-e1652254414184.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-26.jpg` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-26.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-29.jpg` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-29.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-31.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-31.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-32.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-32.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-33.png` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-33.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `pic-34.jpg` | https://plasticandglass.ro/wp-content/uploads/2022/05/pic-34.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `20.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/20.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `302230143_5837512849593533_6217425321647983674_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/302230143_5837512849593533_6217425321647983674_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `303075417_567164145085941_7993386516788343095_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/303075417_567164145085941_7993386516788343095_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `308615072_583019726833716_8103322882158622969_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/308615072_583019726833716_8103322882158622969_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `310296441_592347519234270_6017315854492595216_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/310296441_592347519234270_6017315854492595216_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `311247901_600756871726668_3668995976048531133_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/311247901_600756871726668_3668995976048531133_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `315389880_628388822296806_1197206838841160074_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/315389880_628388822296806_1197206838841160074_n.jpg | Montaj parbrize auto Targu Mures in atelier profesional |
| `316286101_634277935041228_3326119946543583537_n-1.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/316286101_634277935041228_3326119946543583537_n-1.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `322958433_907991816914130_4923150123748368222_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/322958433_907991816914130_4923150123748368222_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `329263206_1697636174028958_4339229844339354378_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/329263206_1697636174028958_4339229844339354378_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `334469287_621786649761771_1833321446640867382_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/334469287_621786649761771_1833321446640867382_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `337518175_244734607933795_8598607944742866700_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/337518175_244734607933795_8598607944742866700_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `340837013_1666215607148624_7384051474338356339_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/340837013_1666215607148624_7384051474338356339_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `342802257_2069080970090614_706853377027266938_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/342802257_2069080970090614_706853377027266938_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `361605923_799323801869973_9007916093534111005_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/361605923_799323801869973_9007916093534111005_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `362694160_808281960974157_8650264106634199363_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/362694160_808281960974157_8650264106634199363_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `363769526_804956171306736_7173503420135144211_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/363769526_804956171306736_7173503420135144211_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `366747384_812334507235569_527392709801150015_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/366747384_812334507235569_527392709801150015_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `368250276_816476606821359_5627341692296781517_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/368250276_816476606821359_5627341692296781517_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `371771521_823250232810663_4650833210858590061_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/371771521_823250232810663_4650833210858590061_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `371783018_823249849477368_681000155290829_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/371783018_823249849477368_681000155290829_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `371878343_823249679477385_4654432977442324968_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/371878343_823249679477385_4654432977442324968_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-100.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-100.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-2024-03-04T101004.630.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-2024-03-04T101004.630.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-2024-04-26T110309.336.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-2024-04-26T110309.336.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-2024-04-26T110419.926.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-2024-04-26T110419.926.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-61.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-61.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-62.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-62.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-63.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-63.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-64.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-64.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-68.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-68.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-69.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-69.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-70.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-70.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-71-1.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-71-1.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-71.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-71.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-72.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-72.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-73.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-73.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-74.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-74.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-76.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-76.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-77.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-77.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-78.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-78.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-79.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-79.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-80.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-80.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-81.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-81.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-83.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-83.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-84.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-84.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-85.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-85.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-86.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-86.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-87.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-87.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-88.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-88.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-89.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-89.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-90.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-90.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-91.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-91.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-92.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-92.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-93.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-93.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-94.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-94.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-95.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-95.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-96.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-96.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-97.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-97.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `Untitled-design-98.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-98.png | Parbrize auto Targu Mures montaj profesional |
| `Untitled-design-99.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/Untitled-design-99.png | KW (umplut cu cuvinte-cheie – nu se preia) |
| `WhatsApp-Image-2024-03-04-at-10.09.04.jpeg` | https://plasticandglass.ro/wp-content/uploads/2024/04/WhatsApp-Image-2024-03-04-at-10.09.04.jpeg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `cropped-303075417_567164145085941_7993386516788343095_n.jpg` | https://plasticandglass.ro/wp-content/uploads/2024/04/cropped-303075417_567164145085941_7993386516788343095_n.jpg | KW (umplut cu cuvinte-cheie – nu se preia) |
| `images.png` | https://plasticandglass.ro/wp-content/uploads/2024/04/images.png | Plastic and Glass service auto Targu Mures |

## Logo și favicon

| Fișier | Dimensiuni | Fundal | Rol pe site |
|---|---|---|---|
| `assets/uploads/2022/05/Untitled-design-66.png` | 220×130 | transparent (siluetă albă + benzi roșii – vizibil doar pe fundal închis) | logo header 1x |
| `assets/uploads/2022/05/Untitled-design-67.png` | 440×260 | transparent | logo header 2x (retina) – **cea mai bună versiune transparentă** |
| `assets/uploads/2024/04/303075417_567164145085941_7993386516788343095_n.jpg` | 1004×1004 | negru | logo pătrat (Yoast Organization.logo); **cea mai mare rezoluție** |
| `assets/uploads/2024/04/cropped-303075417_…_n.jpg` | 512×512 | negru | favicon / site icon WordPress (variante 32/180/192/270 generate) |
| `assets/uploads/2024/04/images.png` | 225×225 | negru | logo mic în conținut, og:image home |

`/favicon.ico` răspunde 404 (favicon-ul este servit doar prin `<link rel="icon">`). **Nu există logo vectorial (SVG/AI/PDF)** – DE VERIFICAT MANUAL: de cerut proprietarului fișierul sursă.

