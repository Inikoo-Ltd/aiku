---
title: Zaznamenávanie času zamestnancov na práci pre fulfillment
summary: Stránka Práca pre fulfillment — vedúci priradí zamestnancov skladu k práci pre fulfillment zo svojej vlastnej obrazovky, s činnosťou a zákazníkom, a zastaví ju, keď prejdú na inú prácu. Dashboard ukazuje, kto je práve na práci pre fulfillment a koľko hodín zabrala podľa osoby, činnosti a zákazníka, a dokončenú prácu možno účtovať na otvorenú faktúru zákazníka.
date: 2026-12-15
source_date: 2026-12-15
tags: fulfilment, warehouse, labour, clocking, billing
category: warehouse
---

<aside class="tldr">
Otvorte <b>váš fulfillment → Práca</b> v bočnom paneli. Stlačte <b>Priradiť zamestnancov</b>, vyberte ľudí, činnosť a, ak ho poznáte, zákazníka, a čas sa spustí; keď sa vrátia k inej práci, stlačte <b>Zastaviť</b>. Karta <b>Dashboard</b> ukazuje, kto je práve na práci pre fulfillment a koľko hodín zabrala dnes, včera, za 7 alebo 30 dní, rozdelené podľa osoby, činnosti a zákazníka. Karta <b>Zaznamenaná práca</b> obsahuje zoznam všetkých prác a tu sa dokončená práca účtuje zákazníkovi. Nikto nepotrebuje tablet: vedúci všetko zaznamená zo svojej vlastnej obrazovky.
</aside>

## Na čo to slúži

Zamestnanci skladu sa požičiavajú fulfillmentu na pár hodín: vykládka kontajnera, zaskladnenie paliet, vychystávanie a balenie pre zákazníka. Tieto hodiny sa nikde nezapisovali, takže nikto nevedel povedať, koľko času skladu fulfillment zaberá. Táto stránka ich zaznamenáva.

Práca tu nie je záznam dochádzky. Ľudia si ďalej zaznamenávajú príchod a odchod ako vždy; práca hovorí len to, ktorá časť tohto času išla na fulfillment.

## Priradenie ľudí k práci

Stlačte **Priradiť zamestnancov** v hornej časti stránky.

1. **Ľudia**: vyberte jedného alebo viacerých. Tí, ktorí majú práve zaznamenaný príchod, sú uvedení ako prví; ostatní majú označenie **Bez príchodu**.
2. **Činnosť**: Vychystávanie a balenie, Príjem tovaru, Zaskladnenie, Nakládka a vykládka alebo Iná manuálna práca.
3. **Zákazník** (nepovinné): pre koho je práca. Nechajte prázdne, ak práca nie je pre žiadneho konkrétneho zákazníka.
4. **Začína teraz** alebo **Už vykonané**:
   - **Začína teraz** spustí čas v tejto chvíli. Beží, kým nestlačíte **Zastaviť**. Kto už je na inej práci pre fulfillment, presunie sa na novú a stará práca sa skončí.
   - **Už vykonané** si pýta **Od** a **Do**, pre prácu, ktorú zaznamenávate dodatočne. Nemôže sa prekrývať s inou prácou tej istej osoby ani byť v budúcnosti.
5. **Poznámka** (nepovinné), napr. „vykládka 40-stopového kontajnera“.

Stlačte **Spustiť čas** alebo **Zaznamenať prácu**.

## Zastavenie a oprava

- **Zastaviť** na karte osoby alebo v jej riadku v časti **Zaznamenaná práca** ukončí prácu teraz.
- **Upraviť** mení činnosť, zákazníka, poznámku a časy. **Odstrániť** je v tom istom okne a vyžaduje druhé stlačenie.
- Ak si niekto zaznamená odchod a práca o dve hodiny stále beží, aiku ju ukončí v čase jeho odchodu.
- Práca, ktorá beží 16 hodín bez odchodu, podľa ktorého by sa dala ukončiť, sa ukončí a označí **Zostalo bežať: nastavte koniec**. Zobrazuje sa v žltom rámčeku na dashboarde, kým ju niekto neotvorí a nenastaví, kedy sa práca naozaj skončila.

## Ako sa počítajú hodiny

- Počíta sa len čas so zaznamenaným príchodom. Práca od 9:00 do 14:00 s obednou prestávkou mimo dochádzky od 12:00 do 12:30 sa počíta ako 4 h 30 min.
- Kto počas práce nemá žiadny záznam dochádzky, tomu sa počíta celá jej dĺžka.
- Príchod, ktorý nebol nikdy uzavretý, sa počíta do tejto chvíle počas 18 hodín a potom sa ignoruje. Ak si niekto zabudne zaznamenať odchod, hodiny práce z toho dňa klesnú, kým sa dochádzka neopraví.
- Keď sa dochádzka opraví, hodiny práce sa upravia samy.
- Práca patrí ku dňu, v ktorom sa začala.

## Karta Dashboard

- **Teraz na práci pre fulfillment**: karta pre každú osobu s činnosťou, zákazníkom a bežiacim časom.
- **Dnes**, **Včera**, **7 dní**, **30 dní** prepínajú obdobie a pole s dátumami vedľa nich prijme ľubovoľný rozsah, napríklad kalendárny týždeň alebo mesiac. Nasledujú ho tri údaje, každý vedľa predchádzajúceho obdobia: **Hodiny pre fulfillment**, **Ľudia, ktorí na tom pracovali** a **Podiel z ich zaznamenaného času**, čo je časť všetkého, čo títo ľudia odpracovali, ktorá išla na fulfillment.
- **Podľa osoby**, **Podľa činnosti** a **Podľa zákazníka** rozdeľujú hodiny. Podľa zákazníka ukazuje aj hodiny v už účtovaných prácach.
- **Posledných 30 dní** sú hodiny za deň.

## Účtovanie práce zákazníkovi

V časti **Zaznamenaná práca** má dokončená práca so zákazníkom tlačidlo **Poplatok**.

1. Stlačte **Poplatok**. Okno ukáže zákazníka, osobu, činnosť a odpracované hodiny.
2. Vyberte **Službu**, ktorá sa účtuje. Pri každej je jej cena.
3. Napíšte **Množstvo**. Aiku ho nevypĺňa ani nezaokrúhľuje: koľko jednotiek práca stojí, rozhodujete vy.
4. Stlačte **Pridať na faktúru**.

Práca teraz ukazuje, čo sa účtovalo, a na otvorenej faktúre zákazníka je riadok tejto služby.

- Účtovanú prácu nemožno upraviť ani odstrániť. Najprv dvakrát stlačte **Zrušiť účtovanie**; riadok z faktúry zmizne.
- Účtovanie možno zrušiť len dovtedy, kým je faktúra otvorená. Po vyfakturovaní zostáva.
- Ak sa riadok odstráni priamo z faktúry, práca sa vráti do stavu neúčtovaná.
- Zákazníkovi bez otvorenej faktúry sa takto účtovať nedá.
- Účtované množstvo sa nemení, keď sa dochádzka neskôr opraví, menia sa len zobrazené hodiny.

<aside class="wayfinder"><strong>Kam kliknúť v aiku</strong>
<ul>
<li><b>Priradiť ľudí k práci:</b> váš fulfillment → <b>Práca</b> → <b>Priradiť zamestnancov</b>.</li>
<li><b>Zo skladu:</b> váš sklad → <b>Tím</b> → <b>Práca pre fulfillment</b>.</li>
<li><b>Zastaviť prácu:</b> <b>Práca</b> → <b>Zastaviť</b> na karte osoby.</li>
<li><b>Zaznamenať prácu dodatočne:</b> <b>Priradiť zamestnancov</b> → <b>Už vykonané</b>.</li>
<li><b>Účtovať prácu:</b> <b>Práca</b> → <b>Zaznamenaná práca</b> → <b>Poplatok</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Oprávnenia, ktoré potrebujete</strong>
<ul>
<li>Na zobrazenie stránky treba právo vidieť fulfillment alebo právo vidieť účtovníctvo v organizácii.</li>
<li>Priraďovať zamestnancov, zastavovať a upravovať môžu vedúci fulfillmentu a vedúci skladov daného fulfillmentu.</li>
<li>Účtovať a rušiť účtovanie môžu vedúci fulfillmentu a ľudia, ktorí môžu fulfillment upravovať. Vedúci skladu prácu zaznamenávajú, ale neúčtujú.</li>
</ul>
</aside>

Súvisiace: <a href="/docs/running-the-warehouse-team">Riadenie tímu skladu</a> pre prehľad, kto je na pracovisku, a jeho dochádzku, a <a href="/docs/correcting-a-clocking">Oprava dochádzky</a>, keď chýba odchod.
