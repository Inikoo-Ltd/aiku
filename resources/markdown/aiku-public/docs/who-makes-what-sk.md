---
title: Kto čo vyrába
summary: Naučte aiku, ktorí remeselníci zvyčajne vyrábajú ktorú kategóriu alebo artefakt, aby sa zoznam To produce sám roztriedil do hromádok pre jednotlivých ľudí. Odporúčanie, nikdy zámok.
date: 2026-09-08
source_date: 2026-12-09
tags: production, crafts, hr
category: production
help_routes: grp.org.productions.show.crafts.artefact_departments, grp.org.productions.show.crafts.artefacts
series: Ordering from partners
order: 5
---

<aside class="tldr">
Pre manažéra alebo plánovača továrne. Dve malé kroky nastavenia urobia zoznam <a href="/docs/fulfilling-partner-orders-sk">To produce</a> užitočným: zaraďte artefakty do <b>kategórií</b> (na obrazovke nazývané oddelenia) a pripojte <b>remeselníkov</b>, ktorí zvyčajne vyrábajú danú kategóriu alebo artefakt. Potom si pohľad <i>By artisan</i> zostaví hromádku každého človeka sám. Nič tu nikomu nebráni prevziať prácu niekoho iného; iba to hovorí, kto to zvyčajne robí.
</aside>

## Kategórie a rodiny

Artefakt je jedna vec, ktorú továreň vyrába. Kategória, na obrazovke **oddelenie** (department), je polica takých vecí: kúpeľové gule, mydlo, esenciálne oleje, značková séria. Každý artefakt patrí najviac do jedného oddelenia. Vnútri oddelenia sú **rodiny** (families) jemnejším triedením, rovnaké ako produktové rodiny v katalógu: levanduľové kúpeľové gule, citrusové. Rodiny sú voliteľné a slúžia len na hľadanie; podľa rodiny sa nič neplánuje.

- **Factory → Crafts → Artefacts** má tri záložky: **Departments**, **Families** a **All artefacts**. Otvorením oddelenia alebo rodiny uvidíte jej artefakty a tlačidlom **new** na ktorejkoľvek záložke vytvoríte novú.
- Na presun artefaktov ich odškrtnite v ktoromkoľvek zozname artefaktov a použite **Move to department** alebo **Move to family**.
- Vymazanie rodiny ponechá jej artefakty na mieste, bez rodiny.
- Celý katalóg artefaktov, alebo surovín, možno naraz nahrať tlačidlom **upload** v zozname.

Oddelenia riadia dve veci: pohľad *By category* na zozname To produce a záložný variant pre remeselníkov, vysvetlený ďalej.

## Remeselníci

Na každej stránke oddelenia a na každej stránke artefaktu je pod nadpisom riadok: **Usually made by**. Rodiny ho nemajú.

- Osobu pripojíte výberom mena z **Add artisan…**. Ponúkajú sa iba pracujúci zamestnanci vašej organizácie.
- Pripojiť môžete koľko ľudí chcete. Prvý je zvýraznený; to je predvolený vlastník.
- Kliknutím na malý krížik na čipe osobu odpojíte. Na poradí záleží: prvý pripojený človek zostáva prvým, kým ho neodstránite.

aiku to číta takto. Pri riadku v To produce sa pozrie najprv na artefakt. Ak má artefakt remeselníkov, riadok patrí prvému z nich. Ak nie, pozrie sa na oddelenie artefaktu a vezme prvého remeselníka tam. Ak nemá nikoho ani jedno, riadok sedí pod *Unassigned*, a na Boarde otázka *Kto to vyrobí?* nepríde s navrhnutým menom.

Najlacnejší spôsob, ako nastaviť továreň, je teda: pripojte remeselníkov k oddeleniam a jednotlivé artefakty upravujte len pri výnimkách. Jeden človek vyrába všetko mydlo okrem toho jedného výrobku, ktorý potrebuje iné ruky.

## Zdieľanie jednej zákazky medzi remeselníkov

Veľký riadok sa dá zdieľať. Na zákazke výroby kliknite vedľa množstva riadku na **Split / Assign multiple artisans** (rozdeliť / priradiť viacerých remeselníkov). Pre každý riadok vyberte remeselníka a počet kusov, ktoré vyrobí; **Add artisan** pridá ďalší riadok. Riadky musia dať presne celkové množstvo riadku, rámček sa po dosiahnutí zhody zafarbí na zeleno. Potom **Save assignments**.

- Každý riadok sa stane podzákazkou pomenovanou podľa zákazky výroby s písmenom: JOaroma-0101-A, -B, -C. Všetky majú rovnaký kód šarže, takže sa tovar uloží do skladu ako jedna šarža.
- Na výrobe každý remeselník vidí ako svoju iba vlastnú časť. Čas, kusy a odmena sa pripíšu tomu, kto session zaznamená, ako vždy.
- Riadok ukazuje celkový postup všetkých častí a tabuľku podzákaziek s cieľom každého remeselníka, hotovými kusmi, stavom, časom a odmenou.
- Rovnaké tlačidlo otvorte znova, ak chcete presunúť kusy alebo zmeniť mená. Časť, ktorú už niekto začal, sa nedá odstrániť ani znížiť pod už vyrobené množstvo. Prvý riadok zostáva vždy.
- Keď bolo čokoľvek z riadku už prijaté do skladu, riadok sa už nedá rozdeliť.

### Zdieľanie len jedného kroku

Keď viac rúk potrebuje len jeden krok, napríklad Making 1,128 steamers alebo Packing, rozdeľte radšej tento krok než celú zákazku. V tom istom rámčeku **Split / Assign multiple artisans** vyberte krok pod **What to split** (čo rozdeliť). Každému remeselníkovi dajte jeho množstvo, alebo stlačte **Split evenly** (rozdeliť rovnomerne). Riadky musia dať presne celkové množstvo kroku. Potom **Save assignments**.

- Ostatné kroky, zmesi a uloženie do skladu zostávajú ako jedna zákazka: žiadne ďalšie zákazky výroby.
- Na tablete každý remeselník vidí len svoju časť a môžu na nej pracovať naraz. Ich session, ciele, pásma a odmena sa zaznamenajú ako vždy.
- Krok je hotový, keď je hotová každá časť. Ďalšie kroky môžu začať s tým, čo je dovtedy hotové, ako vždy.
- Ak remeselník vyrobí viac, než je jeho časť, prebytok sa odpočíta z toho, čo ešte majú vyrobiť ostatní. Ak klepne na **My part is finished** (moja časť je hotová) a niečo mu zostáva, zvyšok dostane ten, komu zostáva najviac.
- Na zákazke výroby krok ukazuje postup každého remeselníka. **Change split** (zmeniť rozdelenie) presunie kusy medzi nimi, pridá ďalšieho človeka, **Back to one artisan** (späť na jedného remeselníka) vráti krok jednej osobe. Časť sa nedá znížiť pod to, čo už remeselník vyrobil.
- Kroky vážené v kg, zmesi zdieľané medzi linkami a kroky spojené do jednej šarže sa takto rozdeliť nedajú. Zákazku s rozdeleným krokom sa nedá rozdeliť na podzákazky, kým sa krok nevráti jednému remeselníkovi.

## Kroky, ktoré si svoje zákazky na objednávku priraďujú samy

Niektorú prácu na objednávku robí jeden človek, napríklad plnenie olejov na objednávku. Pri takýchto krokoch môžete plánovač úplne preskočiť. Otvorte krok v **Factory → Operations → Tasks** (Továreň → Prevádzka → Úlohy), kliknite na **edit** a v poli **Assign to order jobs automatically** (Automaticky priraďovať zákazkám na objednávku) vyberte meno alebo pracovnú oblasť.

- Keď objednávka dá na To produce produkt s týmto krokom, aiku vytvorí zákazku hneď: jednu zákazku na objednávku, so všetkými riadkami tejto objednávky pre daný krok.
- Meno dostane každú zákazku. Pracovná oblasť dá každú zákazku najmenej vyťaženému remeselníkovi oblasti, ktorý je dnes prihlásený alebo bol na tablete za posledný týždeň. Ak nikto nevyhovuje, riadok čaká na To produce ako zvyčajne.
- Na tablete prichádzajú zákazky od najstaršej objednávky a každý riadok ukazuje svoju objednávku, takže remeselník dokončí vždy jednu objednávku a tá môže ísť do skladu.
- Ak zákazník objednávku zmení alebo zruší skôr, než niekto zákazku začne, zákazka sa vráti a vytvorí sa znova z novej objednávky. Keď ju niekto začal, zostáva tak, ako je.
- Produkty vyrábané v šaržiach viac ako jedného kusa zostávajú na To produce pre plánovača, aby sa malé objednávky mohli podeliť o šaržu.
- Riadky doplnenia zásob a riadky od partners sa takto nikdy nepriraďujú.
- Vymažte pole a vrátite sa k ručnému priraďovaniu. Riadky, ktoré už sú na zákazke, si svoju zákazku ponechajú.

## Čím to nie je

- **Nie je to poistka.** Pracovné príkazy (job orders) ani úlohové relácie to nekontrolujú. Ktokoľvek môže vyrobiť čokoľvek, a plánovač môže pri pustení karty do *Assigned* vybrať ľubovoľné meno.
- **Nie je to záznam zručností.** Hovorí, kto to zvyčajne robí, čo je slušný náznak, kto v tom je dobrý, ale nikoho to nehodnotí.
- **Nie je to história.** Kto skutočne čo vyrobil, je pod **Factory → Artisans → Performance**, zostavené z uzavretých úlohových relácií.
- **Nie je to zoznam remeselníkov.** Kto sa vôbec počíta ako remeselník, ukazuje pás *Open job orders per artisan* na To produce, kde krížik skryje niekoho, kto nevyrába veci.

<aside class="wayfinder"><strong>Kde kliknúť v aiku</strong>
<ul>
<li><b>Oddelenia a rodiny:</b> vaša organizácia → <b>Factory</b> → <b>Crafts</b> → <b>Artefacts</b> → záložka <b>Departments</b> alebo <b>Families</b>.</li>
<li><b>Presunúť artefakty:</b> odškrtnite artefakty v ktoromkoľvek zozname artefaktov → <b>Move to department</b> alebo <b>Move to family</b>.</li>
<li><b>Pripojiť remeselníka:</b> otvorte oddelenie alebo artefakt → <b>Usually made by</b> → <b>Add artisan…</b>. Odpojíte krížikom na čipe.</li>
<li><b>Vidieť účinok:</b> <b>Factory</b> → <b>To produce</b> → <b>By artisan</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Aké oprávnenia potrebujete</strong>
<ul>
<li>Pripájanie a odpájanie remeselníkov: pozícia <b>Production floor supervisor</b> (vedúci dielne) pre továreň, alebo organisation supervisor. Pozície sa nastavujú v karte zamestnanca v Human Resources. Mená vidí každý, kto vidí stránku.</li>
<li>Vytváranie oddelení a rodín, presúvanie artefaktov, nahrávanie: organisation supervisor. Žiadna pozícia v továrni to zatiaľ nepokrýva.</li>
</ul>
</aside>
