---
title: Zaznamenávanie postupu objednávky ako agent
summary: Pre agentov — dátumy, ktoré zaznamenávate na každej objednávke dodávateľovi (zaplatená záloha, začatie výroby, dokončená výroba, navrhovaný dátum pripravenosti, odovzdanie tovaru) a vaše vlastné číslo objednávky, kedy a kde ich zaznamenať, čo namiesto toho zaznamenáva nakupujúca spoločnosť, a prečo sa chýbajúci dátum zobrazuje ako meškanie.
date: 2026-12-01
source_date: 2026-12-01
tags: procurement, agents, supply-chain
category: procurement
series: PO journey
order: 2
---

<aside class="tldr">
Pre koordinačných agentov. Nakupujúca spoločnosť sleduje každú objednávku v ôsmich fázach: PO Launch (spustenie objednávky), Agreement (dohoda), Making It Happen (výroba prebieha), Ready to Roll (pripravené na odoslanie), Clean Hand Over (čisté odovzdanie), Homeward Bound (na ceste domov), Counted & Costed (spočítané a naceňené) a Mission Complete (misia splnená). Fázy 1 až 5 sú vaša časť práce. Sama vidí, kedy je tovar expedovaný a kedy dorazí, ale nevidí, čo sa deje u dodávateľa. Túto časť dopĺňate vy: na každej objednávke dodávateľovi zaznamenávate, kedy bola zaplatená záloha, kedy sa začala výroba, kedy bola výroba dokončená, dátum, kedy očakávate, že bude tovar pripravený, a deň, keď tovar odovzdáte prepravnému agentovi. Zaznamenajte každý z nich v ten deň, keď sa to stane. Strana nákupcu je vysvetlená v <a href="/docs/reading-the-po-journey-board-sk">čítaní tabule PO journey</a>.
</aside>

## Prečo záležia vaše dátumy

Každá objednávka, ktorú cez vás nakupujúca spoločnosť zadá, zobrazuje svoje fázy v hornej časti stránky objednávky a znova ako riadok na tabuli <b>PO journey</b>. Každá fáza ukazuje svoj dátum a kto ho zaznamenal. Keď fáza prekročí svoj cieľ, na tabuli sa zmení na červenú a zobrazí, o koľko dní mešká.

Bez vašich dátumov nakupujúca spoločnosť na vašej strane vidí len dve veci: deň, keď vám bola objednávka odoslaná, a deň, keď tovar odišiel. Všetko medzi tým je neviditeľné a meškanie vyzerá rovnako bez ohľadu na to, či nastalo u dodávateľa, pri kontrole kvality alebo pri odovzdaní. S vašimi dátumami fázy presne ukážu, kde sa objednávka nachádza, a meškajúci dodávateľ je viditeľný celé týždne predtým, než mal tovar odísť.

Len čo na objednávke zaznamenáte prvý dátum, ďalšie sa očakávajú. Ak cieľ fázy prejde a vy ju nezaznamenáte, táto fáza sa zobrazí ako meškajúca, aj keď bola práca hotová. Chýbajúci dátum vyzerá presne ako meškanie.

## Dátumy, ktoré zaznamenávate

| Dátum | Kedy ho zaznamenať | Kde |
|---|---|---|
| Deposit paid (zaplatená záloha) | Keď dodávateľ dostane zálohu. | **Pay deposit** v paneli platieb objednávky, so sumou a bankovým výpisom. Prvá zaznamenaná platba je záloha; to, čo sa zaplatí po nej, je doplatok. |
| Production started (začatie výroby) | Keď dodávateľ začne tovar vyrábať. | Tlačidlo **Production started** na fázach v hornej časti objednávky. |
| Production done (dokončená výroba) | Keď je tovar u dodávateľa hotový. Hotový znamená celá objednávka, nie prvá dávka. | Tlačidlo **Production done** na fázach v hornej časti objednávky. |
| Proposed ready date (navrhovaný dátum pripravenosti) | Keď viete, kedy bude tovar pripravený na odovzdanie. Dátum, ktorému veríte. Nákupca ho schvaľuje. | Sekcia **Clean handover** na stránke **Edit** objednávky. |
| Handed over (odovzdané) | Keď tovar dorazí k prepravnému agentovi. Celá objednávka, nie jej prvá časť. Tým sa dokončí fáza 5, Clean Hand Over. | Tlačidlo **Handed over** na fázach v hornej časti objednávky. Len ak odovzdávate tovar prepravnému agentovi: pozri nižšie. |
| Vaše číslo objednávky (your order number) | Keď máte pre objednávku vlastné číslo. | **Agent's order number** na stránke **Edit** objednávky. Zobrazuje sa pod PO submitted. |

## Clean Hand Over, fáza 5

Clean Hand Over je okamih, keď je vaša práca na objednávke hotová. Čo to znamená, sa nastavuje pre každého agenta zvlášť:

- **Ready for the next container** (Čína, Indonézia). Fáza je hotová sama, len čo je každá položka objednávky na zásielke. Tlačidlo **Handed over** neexistuje: tovar zaznamenávate príjemkami a odchádza, keď je odoslaný jeho kontajner.
- **Sent to the shipping agent** (India, Nepál). **Handed over** zaznamenáte v deň, keď tovar dorazí k prepravnému agentovi.

Odoslaná zásielka fázu vždy dokončí. Nakupujúca spoločnosť môže fáze dať aj vlastný názov pre vás, napríklad „Sent to forwarder“: na objednávke sa zobrazí pod týmto názvom.

## Fázy idú v poradí

Fázy idú prísne v poradí, jedna po druhej:

- **Kým je objednávka Submitted (odoslaná)**, dá sa urobiť len fáza 2, Agreement (dohoda): záloha je zaplatená, alebo je objednávka označená ako **No deposit needed** (záloha nie je potrebná). Ktorékoľvek z toho dohodne podmienky a objednávka sa zobrazí ako **Agreed** (dohodnuté). Dovtedy sú všetky ďalšie tlačidlá sivé a po nabehnutí kurzora ukážu, čo treba urobiť najskôr.
- **Od stavu Agreed** fungujú len tlačidlá fázy, v ktorej objednávka je, spolu s tými pred ňou. Neskoršia fáza zostáva sivá, kým nie je hotová tá pred ňou, a po nabehnutí kurzora uvedie, ktorú fázu treba dokončiť najskôr.
- Automatické kroky sa nikdy nezdržiavajú: príjemky tovaru, zoznamy kontajnerov, platby a expedované kontajnery zaznamenávajú, čo sa stalo, v ktorejkoľvek fáze.

Každý dátum zaznamenajte v deň, keď nastane. Dátum starší ako jeden deň alebo vymazanie dátumu si od vás vyžiada dôvod. Dôvod sa uchová v histórii objednávky spolu s vaším menom, aby nákupca videl, prečo.

## Keď sa krok nekoná

Objednávka nikdy neuviazne na kroku, ktorý sa pre ňu nerobí: každá fáza má tlačidlo preskočenia. Preskočenie si vyžiada krátky dôvod, zobrazí sa na fáze ako **Skipped** (preskočené) s tým, kto, kedy a prečo, ide do histórie objednávky a dá sa vrátiť späť.

- **QC skipped** (kontrola kvality preskočená) je vaše: na Ready to Roll, keď sa pre objednávku nerobí žiadna kontrola kvality, aby ste mohli zaznamenať **Handed over** (odovzdané) bez čakania na ňu.
- Ostatné preskočenia patria nakupujúcej spoločnosti: **Sample skipped** (vzorka preskočená), **Shipped direct** (odoslané priamo; tovar nejde cez váš sklad), **Compliance skipped** (compliance preskočené) a **Handed over without checks** (odovzdané bez kontrol).

## Čo zaznamenáva nakupujúca spoločnosť

Niektoré dátumy nemôžete zadať vy — je to zámer:

- **Sample approved (schválená vzorka).** Vzorku schvaľuje nákupca. Len pri nových produktoch; opakované objednávky vzorku nemajú.
- **Schválený dátum pripravenosti (Approved ready date).** Nákupca schváli váš navrhovaný dátum. Odvtedy je uzamknutý a určuje termíny: kontrola kvality má termín v ten deň a <b>Clean handover</b> do siedmich dní od neho.
- **Kontrola kvality (QC passed).** Potvrdzuje ju nákupca, zvyčajne na základe vášho dôkazu o kvalite. Schválenie QC uvoľní doplatok: kým nie je schválené, platba doplatku si vyžiada dôvod. Ak sa kontrola kvality nerobí, namiesto nej označíte **QC skipped** s dôvodom.
- **Kompletný compliance balík.**

Vaše <a href="/docs/your-clean-handover-score-sk">Clean Handover Score</a> sa počíta z týchto dátumov a z dátumu odovzdania, ktorý zaznamenávate. Dátum odovzdania zaznamenávate vy, preto zaznamenajte deň, keď tovar skutočne dorazil k prepravnému agentovi. Nákupca vidí, kto ho zaznamenal a kedy, môže ho porovnať s potvrdením prepravného agenta a môže ho opraviť; oprava sa uchová v histórii objednávky spolu s dôvodom.

## Váš náklad na jednotku na každom riadku

Kým je objednávka odoslaná alebo potvrdená, môžete na každý riadok napísať vlastný **Your unit expense** (náklad na jednotku) na karte **Items** objednávky. Je na jednotku a v mene objednávky. Náklad riadku je váš náklad na jednotku krát objednané množstvo a **Agent expenses** (náklady agenta) na objednávke sú súčtom jej riadkov.

- Riadok, kde nenapíšete nič, použije odhad nakupujúcej spoločnosti pre daný produkt.
- Vyprázdnením poľa sa vrátite k tomuto odhadu.
- Nový riadok tej istej položky na vašej ďalšej objednávke, v rovnakej mene, začína hodnotou, ktorú ste použili naposledy, takže upravíte len to, čo sa zmenilo.
- Nakupujúca spoločnosť vidí vašu hodnotu na riadku, ale nemôže ju zmeniť.

Je to len odhad na plánovanie rozpočtu. Neplatí sa dodávateľovi, nezahŕňa sa do celkovej sumy objednávky a nepoužíva sa na ocenenie zásob.

## Keď dodávateľ zmení cenu

Ak dodávateľ požiada o novú cenu skôr, než objednávku potvrdíte, nepotvrdzujte ju za starú cenu. Otvorte objednávku, nájdite produkt v **Items** a na jeho riadku kliknite na **Supplier changed the price**. Zadajte cenu, ktorú dodávateľ žiada, za kartón tak, ako je zobrazená, prípadne krátku poznámku, ak pomôže, a potom **Ask the organisation**.

Nakupujúca spoločnosť dostane upozornenie a odpovie na riadku: prijme novú cenu, ponechá starú, alebo určí inú cenu. O odpovedi dostanete upozornenie vy. Kým nie je zodpovedaná každá otázka k cene na objednávke, **Confirm** zostane sivé. Ak nakupujúca spoločnosť ponechá starú cenu a dodávateľ za ňu nepredá, zrušte tento riadok pred potvrdením.

## Keď dodávateľ zmení množstvo

Ak dodávateľ nedokáže dodať objednané množstvo alebo predáva iba vo väčších baleniach, opýtajte sa nakupujúcej spoločnosti skôr, než potvrdíte. Otvorte objednávku, nájdite produkt v **Items** a pod jeho množstvom kliknite na **Ask for another quantity**. Zadajte množstvo v úrovni, ktorú zobrazuje karta Items (kartóny, SKO alebo kusy), prípadne krátku poznámku, ak pomôže, a potom **Ask the organisation**.

Nakupujúca spoločnosť dostane upozornenie a odpovie na riadku: prijme nové množstvo, alebo ponechá staré. O odpovedi dostanete upozornenie vy. Kým nie je zodpovedaná každá otázka k množstvu na objednávke, objednávku nemožno potvrdiť.

## Keď dodávateľ nevie vyrobiť produkt

Ak dodávateľ nevie vyrobiť produkt z objednávky, dajte ho inému zo svojich dodávateľov namiesto zrušenia. Otvorte objednávku, nájdite produkt v <b>Items</b> (položky) a kliknite na <b>Move</b> (presunúť) na jeho riadku. Vyberte dodávateľa a koľko kusov presunúť: všetky, alebo len časť a zvyšok zostane u tohto dodávateľa.

Ak tento dodávateľ ešte nepredáva toto SKO, dialóg ukáže kód, názov, jednotkovú cenu a počet kusov v kartóne jeho nového produktu, vyplnené podľa súčasného. Skontrolujte ich, opravte cenu a kliknite na <b>Move</b>: produkt sa vytvorí pre to isté SKO.

Kusy prejdú na objednávku tohto dodávateľa v rovnakom stave, alebo na novú objednávku, ak žiadnu nemá, za cenu, ktorú dohodla nakupujúca spoločnosť. Ak je cena nového dodávateľa iná, nakupujúca spoločnosť dostane otázku na cenu opísanú vyššie a odpovie na ňu na novej objednávke. Nakupujúca spoločnosť dostane o presune upozornenie a oba riadky ukazujú, odkiaľ kusy prišli alebo kam odišli.

Riadok môžete presunúť len dovtedy, kým by ste ho ešte mohli zrušiť: pred začiatkom výroby a skôr, než je na dodávke zásob. Ak na pôvodnej objednávke nič nezostane, zruší sa, pokiaľ na ňu nebola zaplatená záloha: vtedy zostane otvorená, aby sa záloha dala získať späť.

Ak bola objednávka zrušená omylom, alebo ju nakupujúca spoločnosť predsa len chce, otvorte ju a kliknite na **Undo cancel**. Vráti sa do stavu, v akom bola, s jej riadkami, sumami a nákladmi. Uveďte dôvod a potvrďte, že nakupujúca spoločnosť a dodávateľ vedia, že objednávka platí znova. Ak sú rovnaké produkty na objednávke vytvorenej po zrušení, dialóg ju ukáže ako prvú, aby sa neobjednali dvakrát. Objednávku zrušenú preto, že sa jej riadky presunuli k inému dodávateľovi, alebo preto, že zostala prázdna, nemožno vrátiť späť.

## Keď ste zaznamenali nesprávnu platbu alebo súbor

Platba zaznamenaná na nesprávnej objednávke sa odstráni a znova zaznamená na správnej. Ak dodávateľa platíte zo svojej účtovnej knihy, kliknite na kôš vedľa platby v časti **Supplier payments** na objednávke alebo na jej riadku v účtovnej knihe a uveďte dôvod. Dátumy platieb objednávky sa prepočítajú, ale objednávka zostane v stave **Agreed**. Kôš sa nezobrazuje, kým túto platbu žiada žiadosť o peniaze.

Pri nesprávnej proforme kliknite na **x** vedľa nej v časti **Supplier proforma**, uveďte dôvod a nahrajte správnu. V časti **Attachments** môžete odstrániť aj bankový výpis, keď ho už nepoužíva žiadna platba objednávky. Tieto súbory môžete odstrániť, kým je objednávka otvorená; ostatné súbory odstraňuje nakupujúca spoločnosť.

Dôvod zostane v histórii objednávky s vaším menom a nákupca objednávky dostane upozornenie.

## Dobré návyky

- **Zaznamenajte v ten istý deň.** Päť sekúnd v ten deň vám neskôr ušetrí spor o červenej fáze aj písanie dôvodu.
- **Navrhujte dátumy pripravenosti, ktorým veríte.** Realistický dátum, ktorý dodržíte, je lepší než optimistický dátum, ktorý zmeškáte.
- **Informujte nákupcu včas**, keď sa dátum posunie. Nový schválený dátum dohodnutý včas udrží objednávku v termíne; posunutý dátum, na ktorom sa nikto nedohodol, sa zobrazí ako meškanie.

<aside class="wayfinder">
<b>Kde kliknúť v aiku</b><br>
Prihláste sa → <b>Purchase Orders</b> → otvorte objednávku. Každá objednávka je pre jedného z vašich dodávateľov. Fázy sú v hornej časti stránky: použite tam tlačidlá <b>Production started</b>, <b>Production done</b>, <b>QC skipped</b> a, ak odovzdávate tovar prepravnému agentovi, <b>Handed over</b>. Sivé tlačidlo patrí neskoršej fáze: nabehnite naň kurzorom a uvidíte, čo ide skôr. Záloha sa zaznamenáva cez <b>Pay deposit</b> v paneli platieb. Potom otvorte <b>Edit</b>: <b>Proposed ready date</b> a <b>Agent's order number</b> sú v sekcii <b>Clean handover</b>.
</aside>

<aside class="wayfinder">
<b>Aké práva potrebujete</b><br>
Prihlásenie pre vašu agentskú organizáciu. Môžete označovať len svoje vlastné fázy na svojich vlastných objednávkach: začatie výroby, dokončenú výrobu a odovzdanie na fázach, QC skipped, zálohu ako platbu a na stránke Edit svoj navrhovaný dátum pripravenosti a číslo objednávky. Schválenie vzorky, schválený dátum pripravenosti, QC a compliance pre vás otvorené nie sú, pretože ich zaznamenáva nakupujúca spoločnosť.
</aside>
