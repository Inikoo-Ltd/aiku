---
title: Pripojenie vášho obchodu WooCommerce
summary: Prepojte svoj obchod WooCommerce so svojím dropshippingovým účtom, opravte správy, ktoré sa môžu zobraziť pri pripájaní, a znova pripojte obchod, ktorý prestal odpovedať.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, wordpress, predajný kanál, pripojiť, kľúče api
category: sales-channels
series: woocommerce
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/04e74bbae1750bef3e60a615e44bc096.mp4
---

<aside class="tldr">
Prejdite do <b>Kanály</b>, stlačte <b>Pridať predajný kanál</b> a potom <b>Pripojiť</b> na karte Woocommerce. Zadajte názov svojho obchodu a stlačte <b>Ďalej</b>. Zadajte adresu svojho obchodu, stlačte <b>Autorizovať obchod</b>, schváľte našu aplikáciu vo WooCommerce, vráťte sa a stlačte <b>Ďalej</b>. Ak váš hosting automatické kľúče blokuje, môžete kľúče vytvoriť vo WooCommerce a vložiť ich sami.
</aside>

## Skôr než začnete

Najprv skontrolujte tieto veci na svojom webe WordPress. Väčšina neúspešných pripojení pochádza z jednej z nich.

- WooCommerce je nainštalovaný a aktívny.
- Adresa vášho obchodu začína na <b>https://</b>. K obchodom bez platného certifikátu SSL sa nepripájame.
- Vo WordPress v <b>Nastavenia</b>, <b>Permalinks</b> nie je nastavené <b>Plain</b>. Pri trvalých odkazoch Plain sa rozhranie WooCommerce API nedá nájsť.
- Váš bezpečnostný doplnok, firewall alebo Cloudflare neblokuje požiadavky na <b>/wp-json/</b>. S vaším obchodom komunikujeme cez túto adresu.
- Môžete sa prihlásiť do administrácie WordPress ako správca. Potrebujete to na schválenie pripojenia.
- Voliteľné, ale užitočné: pred pripojením nastavte vo WooCommerce požadovanú jednotku hmotnosti (<b>Nastavenia</b>, <b>Produkty</b>). Prečítame ju pri pripojení a hmotnosti produktov posielame v tejto jednotke.

WooCommerce je dostupný na všetkých našich dropshippingových webových stránkach. Pripojte ho z webovej stránky, na ktorej máte svoj dropshippingový účet.

## Pripojenie obchodu

1. V menu otvorte <b>Kanály</b>. Stránka <b>Predajné kanály</b> zobrazuje kanály, ktoré už máte.
2. Stlačte <b>Pridať predajný kanál</b>.
3. Nájdite kartu <b>Woocommerce</b> a stlačte <b>Pripojiť</b>. Otvorí sa okno.
4. Do <b>Názov účtu Woocommerce</b> zadajte názov svojho obchodu, napríklad názov svojej predajne. Názov je povinný a je to názov, ktorý uvidíte v zozname kanálov. Stlačte <b>Ďalej</b>.
5. V časti <b>Nastavenia overovania</b> zadajte úplnú adresu svojho obchodu, napríklad <b>https://mystore.com</b>. Stlačte <b>Autorizovať obchod</b>.
6. Najprv skontrolujeme, či váš obchod odpovedá. Ak odpovedá, na vašom webe WordPress sa otvorí nová karta. Ak sa WordPress opýta, prihláste sa.
7. WooCommerce zobrazí, že <b>AW Connect</b> žiada o prístup <b>Read/Write</b>. Skontrolujte, či ste prihlásení do správneho obchodu, a stlačte <b>Schváliť</b>.
8. Karta zobrazí krátku správu a zatvorí sa sama. Vráťte sa do okna vo svojom dropshippingovom účte a stlačte <b>Ďalej</b>.
9. Zobrazí sa <b>Pripojené!</b> Stlačte <b>V poriadku</b>.

<!-- screenshot: the Woocommerce connect window, Authentication Settings step with the store address box and the Auth Store button -->

<!-- screenshot: the WooCommerce approval page with AW Connect asking for Read/Write access and the Approve button -->

Dokončite všetky kroky do jednej hodiny. Potom zabudneme názov a kľúče, s ktorými ste začali, a musíte začať odznova od <b>Pripojiť</b>.

Ak váš prehliadač novú kartu zablokuje, schvaľovacia stránka sa otvorí namiesto toho na tej istej karte a opustíte okno pripojenia. Povoľte vyskakovacie okná pre našu webovú stránku a začnite odznova od <b>Pripojiť</b>.

## Ak nám váš obchod nedokázal odoslať kľúče

Keď schválite, WooCommerce odošle nové kľúče z vášho hostingu na naše servery. Niektoré hostingové spoločnosti to blokujú. Potom uvidíte <b>Váš obchod schválil pripojenie, ale nedokázal nám odoslať kľúče</b> a <b>Ďalej</b> vám oznámi <b>Zatiaľ nie ste pripojení</b>.

Stále sa môžete pripojiť tak, že kľúče vložíte sami:

1. Vo WordPress prejdite do <b>WooCommerce</b>, <b>Nastavenia</b>, <b>Rozšírené</b>, <b>REST API</b>.
2. Pridajte kľúč. Zadajte ľubovoľný popis, vyberte svojho používateľa správcu a nastavte <b>Oprávnenia</b> na <b>Read/Write</b>. Vygenerujte kľúč.
3. Skopírujte <b>Consumer key</b> (začína na ck_) a <b>Consumer secret</b> (začína na cs_). WooCommerce zobrazí tajný kľúč iba raz.
4. V okne Woocommerce vo svojom dropshippingovom účte sa uistite, že adresa vášho obchodu je stále v poli adresy.
5. Stlačte <b>Môj obchod nedokázal odoslať kľúče, chcem ich vložiť ručne</b>.
6. Vložte kľúč a tajný kľúč a stlačte <b>Použiť tieto kľúče</b>.

<!-- screenshot: the Authentication Settings step with the manual keys section open, showing the ck_ and cs_ boxes and the Use these keys button -->

## Po pripojení

Váš obchod sa teraz zobrazuje na stránke <b>Predajné kanály</b>. Kliknutím na jeho názov otvoríte dashboard kanála. Uvidíte tam <b>Objednávky</b>, <b>Klienti</b> a <b>Produkty</b>. Stlačením <b>Zobraziť všetko</b> pod <b>Produkty</b> pridáte produkty. Pozrite si [Správa produktov na WooCommerce](managing-products-on-woocommerce).

Pri pripojení do vášho obchodu pridáme aj dva webhooky: jeden pre nové objednávky a jeden pre odstránené produkty. Neodstraňujte ich vo WooCommerce, <b>Nastavenia</b>, <b>Rozšírené</b>, <b>Webhooks</b>. Bez nich nové objednávky k nám nepríchádzajú okamžite.

Importujeme objednávky, ktoré sú zaplatené, majú vo WooCommerce stav <b>Spracovanie</b> a majú krajinu doručenia. Ak nejaká objednávka chýba, stlačte <b>Načítať objednávky</b> na dashboarde kanála. Skontroluje váš obchod na objednávky z posledných 14 dní, ktoré k nám ešte nedorazili.

Cez <b>Spravovať predajný kanál</b> môžete zmeniť názov obchodu, svoje nastavenia zásob a cenové pravidlo pre nové produkty.

## Opätovné pripojenie toho istého obchodu

Ak svoj kanál WooCommerce odstránite a neskôr znova pripojíte tú istú adresu obchodu, vrátime rovnaký kanál s jeho produktmi a objednávkami. Nezačínate od nuly.

## Keď váš obchod prestane odpovedať

Váš pripojený obchod pravidelne kontrolujeme. Ak váš obchod prestane odpovedať alebo kľúče prestanú fungovať, kanál zobrazí <b>Váš kanál ešte nie je pripojený k platforme</b>. Nad tým môžete vidieť chybovú správu, ktorú nám váš obchod poslal. Kým sa to zobrazuje, váš zoznam produktov je skrytý a nemôžete nahrávať produkty do svojho obchodu.

Oprava:

1. Uistite sa, že váš web je online a môžete ho otvoriť v prehliadači.
2. Na stránke kanála stlačte <b>Skúste sa znova pripojiť</b>. Otvorí sa váš web WordPress. Prihláste sa ako správca a znova stlačte <b>Schváliť</b>. Tým sa vytvoria nové kľúče.
3. Ak to stále nefunguje, stlačte <b>Otestovať pripojenie</b> a skontrolujte pripojenie znova.
4. Ako posledný krok stlačte <b>Odstrániť</b> a obchod pripojte znova. Vaše produkty a objednávky sa vrátia, ak použijete tú istú adresu obchodu.

Ak sa váš obchod presunul na novú webovú adresu, zadajte novú adresu do poľa pod <b>Skúste sa znova pripojiť</b>, skôr než ho stlačíte. Schváľte v obchode na jeho novej adrese. Váš kanál si ponechá produkty a objednávky a odteraz používame novú adresu. Neodstraňujte kanál a nepripájajte novú adresu ako nový obchod: tým by ste začali prázdny kanál.

Ak váš obchod dlho zlyháva, prestaneme ho kontrolovať. Znova začne fungovať, keď ho znova pripojíte.

<!-- screenshot: the not connected warning on a WooCommerce channel with the Try to reconnect, Test Connection and Delete buttons -->

## Keď sa niečo pokazí

Toto sú správy, ktoré sa môžu zobraziť po stlačení <b>Autorizovať obchod</b>, a čo robiť.

- <b>Nepodarilo sa nám zistiť doménu vášho obchodu</b>: adresa je napísaná nesprávne alebo doména nie je aktívna. Skopírujte adresu z prehliadača, keď je váš obchod otvorený.
- <b>Certifikát SSL vášho obchodu sa nepodarilo overiť</b>: váš certifikát vypršal, je svojpodpísaný alebo neúplný. Požiadajte svoju hostingovú spoločnosť, aby ho obnovila alebo opravila.
- <b>Váš obchod odmietol naše pripojenie</b> alebo <b>Váš obchod neodpovedal do 2 minút</b>: váš hosting alebo firewall blokuje naše servery. Správa uvádza naše adresy IP. Pošlite ich svojej hostingovej spoločnosti a požiadajte ju, aby ich povolila.
- <b>Váš obchod presmerúva na ...</b>: váš obchod sa nachádza na inej adrese, napríklad s www alebo bez www. Zadajte adresu uvedenú v správe.
- <b>Adresa vášho obchodu sa presmerúva v slučke</b>: zadajte konečnú adresu svojho obchodu, tú, ktorú vidíte v prehliadači po načítaní stránky.
- <b>Na tomto obchode sa nám nepodarilo nájsť WooCommerce API</b>: WooCommerce nie je aktívny, jeho REST API je vypnuté alebo sú vaše trvalé odkazy nastavené na <b>Plain</b>. Zmeňte trvalé odkazy vo WordPress, <b>Nastavenia</b>, <b>Permalinks</b>.
- <b>Váš obchod odpovedal kódom 401</b> alebo <b>403</b> <b>a zablokoval našu požiadavku</b>: bezpečnostný doplnok, firewall alebo Cloudflare nás blokuje. V tomto nástroji povoľte požiadavky na <b>/wp-json/</b>.
- <b>Váš obchod WooCommerce vrátil chybu 500</b> (alebo iné číslo začínajúce na 5): váš web má chybu. Skontrolujte chybový záznam svojho hostingu alebo sa obráťte na hostingovú spoločnosť a skúste to znova.
- <b>Váš obchod odpovedal kódom ..., ale nevrátil WooCommerce REST API</b>: adresa nesmeruje na váš web WordPress. Skontrolujte, či ste zadali samotný obchod, nie vstupnú stránku alebo iný web.
- <b>Zatiaľ nie ste pripojení, kliknite na „Autorizovať obchod“ pre pripojenie a postupujte podľa pokynov</b>: stlačili ste <b>Ďalej</b> skôr, než ste schválili vo WooCommerce, schválenie k nám nedorazilo alebo uplynula viac než jedna hodina. Znova stlačte <b>Autorizovať obchod</b> alebo vložte kľúče sami, ako je uvedené vyššie.
- <b>Nemáme prístup k vášmu obchodu, skontrolujte, či ste zadali správnu adresu obchodu</b>: kľúče sme dostali, ale nevedeli sme ich na tejto adrese použiť. Skontrolujte adresu a či majú kľúče oprávnenie <b>Read/Write</b>.

Problémy na vašom vlastnom webe, napríklad že váš obchod nefunguje, je pomalý alebo nás blokuje, môžete vyriešiť iba vy alebo vaša hostingová spoločnosť. Nastavenia na vašom webe zmeniť nemôžeme.
