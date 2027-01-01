---
title: Lokalita plnenia AW v Shopify
summary: Na čo slúži lokalita aiku- a prepravný profil AW Connect shipping vo vašom obchode Shopify, aké ceny dopravy vidia vaši zákazníci pri našich produktoch a čo robiť, keď sa produkty zobrazujú ako vypredané alebo objednávky k nám nedorazia.
date: 2026-11-02
source_date: 2026-11-02
tags: shopify, lokalita plnenia, prepravný profil, ceny dopravy, trhy, zásoby, vypredané, vrátenie, smerovanie objednávok
category: sales-channels
series: shopify
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Keď nainštalujete našu aplikáciu, pridáme do vášho obchodu Shopify lokalitu plnenia s názvom <b>aiku-</b> a nastavíme dopravu pre naše produkty. Obchod, ktorý ešte používa prepravné profily, si ponechá vaše vlastné ceny dopravy. Obchod s dopravou podľa trhov dostane prepravný profil <b>AW Connect shipping</b> s našimi cenami dopravy: pri pokladni vaši zákazníci pri našich produktoch uvidia dopravu <b>AW Standard</b>. Zvyčajne nemusíte robiť nič.
</aside>

## Na čo lokalita slúži

Shopify vedie zásoby podľa lokality. Naše produkty sa odosielajú z nášho skladu, preto náš sklad pridáme do vášho obchodu ako lokalitu plnenia.

- Jej názov je <b>aiku-</b>, potom kód nášho webu a v zátvorke kód vášho kanála. Napríklad <b>aiku-awd (sho-ab12cd-3e)</b>.
- Zásoby každého produktu, ktorý pripojíte, sú vedené v tejto lokalite. Aktualizujeme ich za vás.
- Keď zákazník kúpi niektorý z týchto produktov, Shopify nám z tejto lokality pošle žiadosť o plnenie. Takto objednávka k nám dorazí.

Túto lokalitu nemažte a naše produkty neprenášajte do inej lokality. Ak to urobíte, zásoby sa prestanú aktualizovať a objednávky k nám prestanú prichádzať.

## Doprava nastavená za vás

Ak váš obchod ešte používa prepravné profily, pridáme lokalitu <b>aiku-</b> do vášho predvoleného prepravného profilu a vaši zákazníci platia za naše produkty vaše vlastné ceny. Keď Shopify presunie váš obchod na dopravu podľa trhov, pridáme namiesto toho vlastný prepravný profil. Jeho názov je <b>AW Connect shipping</b> a v zátvorke kód vášho kanála, napríklad <b>AW Connect shipping (sho-ab12cd-3e)</b>. Obchod, ktorý už tento profil má, si ho ponechá.

- Odosiela len z lokality <b>aiku-</b>.
- Obsahuje každý produkt, ktorý od nás pripojíte. Nové produkty pridávame a odstránené vyraďujeme za vás, zvyčajne do desiatich minút.
- Jeho ceny sú naše ceny dopravy podľa krajiny a hmotnosti balíka v mene vášho obchodu. Pri pokladni sa zobrazujú ako <b>AW Standard</b>. Keď zmeníme naše ceny, profil ich do jedného dňa nasleduje.
- Tam, kde dopravu oceňujeme ručne (veľmi ťažké balíky, krajiny mimo našich zón), profil nemá žiadnu cenu, takže pokladňa tam pri našich produktoch neponúkne dopravu, kým nepridáte vlastnú cenu (pozrite nižšie). Tam, kde niektoré PSČ v krajine stoja viac (napríklad Severné Írsko alebo škótska vysočina), pokladňa zobrazí cenu, ktorú platí väčšina krajiny. Za objednávky na tieto PSČ vám stále účtujeme vyššiu cenu, takže za dopravu platíte viac, než zaplatil váš zákazník pri pokladni.
- Shopify vám tieto ceny upraviť nedovolí. Môžete ich vypnúť, ale potom vaši zákazníci pri našich produktoch neuvidia žiadnu dopravu, pokiaľ niektorá z vašich vlastných cien neodosiela z lokality <b>aiku-</b>.

Vaše ostatné produkty si ponechajú vaše vlastné nastavenia a ceny dopravy. Nemeníme ich.

## Obchody s dopravou podľa trhov

Shopify presúva každý obchod z prepravných profilov na dopravu podľa trhov. Takýto obchod zobrazuje <b>Shipping has moved to Markets</b> v <b>Nastavenia</b>, <b>Shipping and delivery</b>. Náš profil sa v každom trhu zobrazuje ako služba našej aplikácie vedľa vašich vlastných cien.

Vaša vlastná cena trhu, ktorá odosiela z lokality <b>aiku-</b>, platí aj pre naše produkty a vaši zákazníci ju uvidia popri <b>AW Standard</b>.

Pridajte ju tam, kde náš profil nemá žiadnu cenu, aby si vaši zákazníci mohli naše produkty aj tak kúpiť: krajina mimo našich zón alebo balíky ťažšie než najťažšia hmotnosť, ktorú pre krajinu oceňujeme. Cenu, ktorú platia vaši zákazníci, určujete vy. Dopravu týchto objednávok stále oceňujeme ručne, takže vaša cena nemení to, čo účtujeme vám.

1. V administrácii Shopify otvorte <b>Markets</b> a otvorte trh danej krajiny.
2. V <b>Shipping</b> pridajte cenu. V <b>Ships from</b> vyberte lokalitu <b>aiku-</b>.
3. Ak oceňujeme krajinu, ale nie jej ťažké balíky, pridajte podmienku hmotnosti, aby sa vaša cena zobrazovala až nad našou najťažšou hmotnosťou. Uložte.

Vaša cena, ktorá odosiela z <b>aiku-</b> v krajine, ktorú už oceňujeme, sa zobrazí vedľa našej, napríklad preto, že ste ju pridali ručne, ako uvádzala staršia verzia tohto návodu. Ak chcete, aby sa tam zobrazovala iba naša, stlačte <b>...</b> pri tejto cene, vyberte <b>Upraviť</b>, odstráňte lokalitu <b>aiku-</b> v <b>Ships from</b> a uložte.

Naše produkty sa predávajú len do krajín, ktoré vaše trhy zahŕňajú. Zákazník v krajine, ktorú nepokrýva žiadny z vašich trhov, ich vidí ako vypredané.

## Použitie vlastných cien dopravy

Vaši zákazníci môžu za naše produkty platiť vašu vlastnú dopravu namiesto <b>AW Standard</b>, napríklad aby ste ponúkli dopravu zadarmo nad určitú hodnotu objednávky.

1. V administrácii Shopify otvorte <b>Markets</b>, potom každý trh, na ktorom predávate, a potom <b>Shipping</b>. Upravte každú zo svojich cien a uistite sa, že <b>Ships from</b> zahŕňa lokalitu <b>aiku-</b>. Bez nej vaši zákazníci pri našich produktoch neuvidia žiadnu dopravu.
2. V <b>Nastavenia</b> vášho kanála zapnite v časti <b>Doprava</b> možnosť <b>Použiť moje vlastné sadzby dopravy</b>. Do niekoľkých minút vypneme každú cenu <b>AW Standard</b> v profile <b>AW Connect shipping</b> a pri zmene našich cien ich ponecháme vypnuté.
3. Zadajte testovaciu objednávku s jedným z našich produktov, aby ste pri pokladni videli iba svoje ceny.

To, čo vám účtujeme za každú objednávku, sa nemení: stále účtujeme našu vlastnú dopravu. Ak chcete znova zobraziť <b>AW Standard</b>, nastavenie vypnite.

## Vaše vlastné zásoby našich produktov

Produkty v našom prepravnom profile sa odosielajú len z lokality <b>aiku-</b>, takže ich Shopify neposiela z vašich vlastných lokalít. Ak niektoré naše produkty držíte sami, napríklad nepoužitú položku, ktorú vám zákazník vrátil, uveďte ich vo svojom obchode ako samostatný produkt a tieto objednávky odosielajte sami.

## Skontrolujte to sami

Urobte to, ak sa naše produkty vo vašom obchode zobrazujú ako vypredané alebo pokladňa pre ne nezobrazuje žiadnu cenu dopravy.

1. V administrácii Shopify otvorte <b>Nastavenia</b>.
2. Otvorte <b>Shipping and delivery</b>.
3. Nájdite <b>AW Connect shipping</b> pod našou aplikáciou. Musí odosielať z lokality <b>aiku-</b> a uvádzať naše produkty.
4. Ak chýba alebo v ňom nie je niektorý produkt, počkajte jeden deň: každý obchod kontrolujeme každú noc. Ak sa nevráti, kontaktujte nás.

<!-- screenshot: Shopify Shipping and delivery, the AW Connect shipping profile under the app, with the aiku-awd location -->

Shopify čas od času mení svoje menu, takže názvy sa vo vašej administrácii môžu mierne líšiť.

## Keď sa niečo pokazí

**Naše produkty sa v Shopify zobrazujú ako vypredané.** Skontrolujte profil <b>AW Connect shipping</b> podľa vyššie uvedeného a či je krajina zákazníka v niektorom z vašich trhov. Skontrolujte aj, či je produkt pripojený: v <b>Moje produkty</b> musí zobrazovať zelený stisk ruky. Pozrite [Správa produktov v Shopify](/docs/managing-products-on-shopify).

**Chyba nahrávania "No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** Lokalita <b>aiku-</b> chýba. Otvorte kanál. Ak vidíte <b>Kliknite sem pre inštaláciu</b>, stlačte to a nainštalujte aplikáciu v Shopify. Ak kanál zobrazuje <b>Obnoviť kanál</b>, použite to na opätovné vytvorenie lokality.

**Správa v zázname "The specified inventory item is not stocked at the location".** Produkt v Shopify nie je uskladnený v lokalite <b>aiku-</b>, napríklad preto, že bol v Shopify presunutý do inej lokality. Prepojte produkt znova cez <b>Prepojiť s iným produktom</b> v <b>Moje produkty</b>.

**Objednávky k nám nedorazia.** Shopify nám posiela len objednávky na položky uskladnené v lokalite <b>aiku-</b>. Ak bol produkt uskladnený vo vašej vlastnej lokalite, Shopify očakáva, že ho odošlete vy. Pozrite [Vaše objednávky zo Shopify a ich stav](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Kde kliknúť</strong>
<ul>
<li><b>Skontrolujte náš prepravný profil:</b> administrácia Shopify → <b>Nastavenia</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Doprava podľa trhov:</b> administrácia Shopify → <b>Markets</b> → váš trh → <b>Shipping</b>.</li>
<li><b>Skontrolujte kanál:</b> <b>Kanály</b> → váš obchod Shopify → tri ikony vedľa jeho názvu.</li>
</ul>
</aside>
