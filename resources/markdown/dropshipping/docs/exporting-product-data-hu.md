---
title: Termékadatok és képek exportálása
summary: Töltse le egy csatorna termékeit CSV-fájlként, válassza ki a saját oszlopait és szűrőit, és töltse le az összes termékfotót egyetlen zip-fájlban.
date: 2027-01-02
source_date: 2027-01-02
tags: termékek, exportálás, csv, képek, letöltés, adatfolyam
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
Egy csatorna <b>Termékeim</b> oldalán három letöltés gomb van: a <b>CSV-fájl</b> a lista minden termékének teljes adatait adja, a <b>⋮</b> lehetővé teszi az oszlopok és szűrők kiválasztását egy kisebb CSV-hez, a <b>Képek</b> pedig az összes fotót egyetlen zip-fájlba teszi. Egyetlen terméket, családot, kategóriát vagy gyűjteményt is letölthet az oldaláról a <b>Katalógus</b>ban.
</aside>

## Hol vannak a gombok

1. Nyissa meg a menüben a <b>Csatornák</b> pontot, kattintson a csatornájára, és nyissa meg a <b>Termékeim</b> oldalt.
2. A jobb felső sarokban gombcsoportot lát: <b>CSV-fájl</b>, <b>⋮</b> és <b>Képek</b>.

A gombok csak akkor jelennek meg, ha a csatornának vannak termékei és nincs lezárva, és nem a <b>Csomagjaim</b> lapon. A fájlok csak ennek a csatornának a termékeit tartalmazzák. Másik csatorna exportálásához nyissa meg annak <b>Termékeim</b> oldalát.

<!-- screenshot: the CSV / ⋮ / Images button group at the top of My Products -->

## Teljes termékadatok (CSV)

Nyomja meg a <b>CSV-fájl</b> gombot. A fájl azonnal letöltődik. Nyissa meg Excelben, Google Táblázatokban vagy bármilyen táblázatkezelő programban. Minden sor egy termék, minden oszlop egy adat.

Az oszlopok:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> vagy <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (a termék saját hivatkozása, ha megadott ilyet).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (az EU kozmetikai azonosítószáma, ha a terméknek van).
- <b>Price</b>: az Ön ára egy gyűjtőkartonra (az Ön által rendelt csomag). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: a termék neve.
- <b>Unit RRP</b>: az egy darabra vonatkozó ajánlott fogyasztói ár.
- <b>Unit net weight</b> és <b>Package weight (shipping)</b>, kilogrammban. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> és <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: készletszint, nem szám: <b>Normal</b>, <b>Low</b> (20 alatt), <b>VeryLow</b> (5 alatt), <b>OutofStock</b>, <b>Discontinuing</b> vagy <b>Discontinued</b>.
- <b>Images</b>: hivatkozások a teljes méretű fotókra, vesszővel elválasztva.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: mikor módosult utoljára az egyes rész.
- <b>Available Quantity</b>: mennyit tudunk most elküldeni ebből a termékből, az Ön által rendelt csomagokban számolva (nem a csomagon belüli egyedi darabokban). Az általunk gyártott vagy igény szerint rendelt termékeknél mindig 250 jelenik meg. Értéke 0, ha a termék nem eladó.
- <b>For sale</b>: <b>Yes</b> vagy <b>No</b>.
- <b>EU responsible person</b>: annak a cégnek a neve, címe és e-mail-címe, amely az EU-ban felel a termékért.
- <b>Manufacturer</b>: ki gyártotta a terméket. Üres, ha nincs meg nálunk ez az adat.
- <b>Warnings</b> és <b>How to use</b>: a termékhez nálunk meglévő biztonsági szövegek. Némelyik más nyelven íródott, mint a bolt nyelve.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: hivatkozások a termék közzétett dokumentumaira. Több hivatkozást vessző választ el, a legújabb az első.

A csomagok kimaradnak. Ha szeretné belefoglalni őket, előbb nyissa meg a <b>⋮</b> menüt, és jelölje be a <b>Csomagok belefoglalása</b> lehetőséget.

## Saját oszlopok és szűrők

Nyomja meg a <b>⋮</b> gombot (<b>Egyéb exportálási lehetőségek</b>). Megnyílik egy panel:

- <b>Csomagok</b>: jelölje be a <b>Csomagok belefoglalása</b> lehetőséget a csomagjai hozzáadásához. Alapértelmezés szerint ki van kapcsolva, és mindkét CSV-letöltésre vonatkozik.
- <b>Exportálandó oszlopok</b>: jelölje be a kívánt oszlopokat. Az <b>Összes kijelölése</b> és az <b>Összes kijelölés törlése</b> felül található. Az oszlopok: a termék, a kategória, az alkategória és a termékcsalád kódjai és nevei, vonalkód, anyagok, méretek, súlyok, származás és vámkódok, <b>Készlet</b> (szám), <b>Állapot</b> (<b>Raktáron</b> vagy <b>Nincs raktáron</b>), <b>Árult</b> és <b>Az adatok frissítve</b>. Az utolsó oszlopok a teljes CSV biztonsági adatai: felelős személy, gyártó, figyelmeztetések, használati útmutató és hivatkozások a dokumentumokra.
- <b>Termék állapota</b>: <b>Aktív</b>, <b>Megszűnik</b>, <b>Megszűnt</b>. Kezdetben csak az <b>Aktív</b> van bejelölve.
- <b>Termék eladási állapota</b>: <b>Kizárja azokat a termékeket, amelyek nem eladók</b>, <b>Kizárja a készleten nem lévő termékeket</b>, <b>Csak a nem eladó termékek</b>.

Nyomja meg a <b>Bővített tulajdonságok exportálása</b> gombot. A fájl új lapon megnyílik, és letöltődik. Ez a fájl nem tartalmaz árakat, leírásokat vagy képhivatkozásokat: azokhoz használja a teljes <b>CSV-fájl</b> letöltést.

<!-- screenshot: the Export Options panel with Columns to Export, Product State and Product Sale Status -->

## Az összes termékfotó (zip)

1. Nyomja meg a <b>Képek</b> gombot. Egy ablak ezt mondja: <b>Your download images request is being processed.</b> Összegyűjtjük a lista minden termékének fotóit.
2. Amikor elkészült, az ablak ezt mondja: <b>A képei letöltésre készek.</b> Nyomja meg a <b>Letöltés</b> gombot, és mentse el a zip-fájlt.
3. A gomb most ezt mutatja: <b>Képek letöltése</b>. Vigye rá az egeret, hogy lássa, meddig működik még a hivatkozás. A hivatkozás a létrehozása után egy nappal lejár.

Minden fotó neve a termékkódból és egy számból áll, például <b>abc-01__12345.jpg</b>, így látható, melyik termékhez tartozik.

Amikor a csatornában termékeket adnak hozzá vagy módosítanak, a régi zip törlődik. Nyomja meg újra a <b>Képek</b> gombot egy új készítéséhez.

Ebben a letöltésben nincsenek termékvideók.

## Egy termék, család vagy gyűjtemény

A <b>Katalógus</b>ban nyisson meg egy terméket, családot, alkategóriát, kategóriát vagy gyűjteményt. A jobb felső sarokban:

- A <b>CSV-fájl</b> letölti a termékeit ugyanazokkal az oszlopokkal, mint a teljes CSV.
- A termék-, család- és gyűjteményoldalakon nyomja meg a <b>⋮</b> gombot, és válassza a <b>Képek</b> lehetőséget a <b>Válasszon másik letölthető fájltípust</b> alatt, hogy a fotóikat zip-fájlként töltse le.

Weboldalunk katalógusoldalain a listában minden családnál és terméknél két letöltés ikon van: <b>Termékek letöltése (csv)</b> és <b>Képek letöltése (zip)</b>.

## Ha valami nem működik

- **Nem látom a CSV és Képek gombokat.** A csatornának még nincsenek termékei, a csatorna le van zárva, vagy a <b>Csomagjaim</b> lapon van. Előbb adjon hozzá termékeket, vagy lépjen vissza a <b>Termékeim</b> lapra.
- **A CSV-ben kevesebb termék van, mint a Termékeim oldalon.** A teljes <b>CSV-fájl</b> kihagyja a csomagokat. A <b>Bővített tulajdonságok exportálása</b> fájl a <b>Termék állapota</b> és a <b>Termék eladási állapota</b> szűrőket is használja: jelölje be az összes állapotot, hogy mindent megkapjon.
- **"Válasszon ki legalább egy oszlopot".** Jelöljön be legalább egy oszlopot az <b>Exportálandó oszlopok</b> alatt.
- **A képek hivatkozása Expired üzenetet mutat, vagy nem nyílik meg.** Nyomja meg újra a <b>Képek</b> gombot egy új zip készítéséhez.
- **A zip csak egy error.txt nevű fájlt tartalmaz.** A lista egyik termékének sincs fotója. Ellenőrizze, hogy a csatornának vannak-e termékei.
- **A Manufacturer, a Warnings vagy egy dokumentumoszlop üres.** Ehhez a termékhez nincs meg nálunk ez az adat. Nem minden termékhez kell minden dokumentum. A több termékből álló csomaghoz nincsenek dokumentumhivatkozások: nézze meg a benne lévő termékeket egyenként.
- **Az Excel furcsa betűket mutat.** Nyissa meg a fájlt a <b>Data → From Text/CSV</b> menüponttal, és válassza az UTF-8-at, vagy nyissa meg Google Táblázatokban.
- **"A(z) ... adatfolyam még nem érhető el, kérjük, később próbálja újra."** Az adott család vagy kategória fájlja még készül. Próbálja újra néhány perc múlva.
