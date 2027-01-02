---
title: Export dat a obrázků produktů
summary: Stáhněte produkty kanálu jako soubor CSV, vyberte si vlastní sloupce a filtry a stáhněte všechny fotografie produktů jako jeden soubor zip.
date: 2027-01-02
source_date: 2027-01-02
tags: produkty, export, csv, obrázky, stažení, datový feed
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
V části <b>Moje produkty</b> u kanálu jsou tři tlačítka pro stažení: <b>CSV</b> poskytne úplné údaje o každém produktu v seznamu, <b>⋮</b> umožňuje vybrat sloupce a filtry pro menší CSV a <b>Obrázky</b> vloží všechny fotografie do jednoho souboru zip. Jeden produkt, řadu, kategorii nebo kolekci můžete stáhnout také z její stránky v části <b>Katalog</b>.
</aside>

## Kde tlačítka najdete

1. V menu otevřete <b>Kanály</b>, klikněte na svůj kanál a otevřete <b>Moje produkty</b>.
2. Vpravo nahoře uvidíte skupinu tlačítek: <b>CSV</b>, <b>⋮</b> a <b>Obrázky</b>.

Tlačítka se zobrazují jen tehdy, když kanál má produkty a není uzavřen, a ne na kartě <b>Moje balíčky</b>. Soubory obsahují pouze produkty tohoto kanálu. Chcete-li exportovat jiný kanál, otevřete jeho <b>Moje produkty</b>.

<!-- screenshot: skupina tlačítek CSV / ⋮ / Images v horní části My Products -->

## Úplné údaje o produktech (CSV)

Stiskněte <b>CSV</b>. Soubor se stáhne okamžitě. Otevřete ho v Excelu, Google Sheets nebo jiném tabulkovém programu. Každý řádek je jeden produkt, každý sloupec jeden údaj.

Sloupce jsou:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> nebo <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (vaše vlastní reference produktu, pokud jste ji nastavili).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (číslo kosmetiky v EU, pokud ho produkt má).
- <b>Price</b>: vaše cena za jeden karton (balení, které objednáváte). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: název produktu.
- <b>Unit RRP</b>: doporučená maloobchodní cena za jednu jednotku.
- <b>Unit net weight</b> a <b>Package weight (shipping)</b>, v kilogramech. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> a <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: úroveň zásob, nikoli číslo: <b>Normal</b>, <b>Low</b> (méně než 20), <b>VeryLow</b> (méně než 5), <b>OutofStock</b>, <b>Discontinuing</b> nebo <b>Discontinued</b>.
- <b>Images</b>: odkazy na fotografie v plné velikosti, oddělené čárkami.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: kdy se která část naposledy změnila.
- <b>Available Quantity</b>: kolik kusů tohoto produktu můžeme nyní odeslat, počítáno v baleních, která objednáváte (ne v jednotlivých kusech uvnitř balení). Produkty, které vyrábíme nebo objednáváme na požádání, vždy ukazují 250. Pokud produkt není na prodej, je to 0.
- <b>For sale</b>: <b>Yes</b> nebo <b>No</b>.
- <b>EU responsible person</b>: název, adresa a e-mail společnosti, která za produkt odpovídá v EU.
- <b>Manufacturer</b>: kdo produkt vyrobil. Pokud tento údaj nemáme, je sloupec prázdný.
- <b>Warnings</b> a <b>How to use</b>: bezpečnostní texty, které k produktu máme. Některé jsou v jiném jazyce než obchod.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: odkazy na zveřejněné dokumenty produktu. Více odkazů je odděleno čárkami, nejnovější je první.

Balíčky jsou vynechány. Chcete-li je zahrnout, nejprve otevřete <b>⋮</b> a zaškrtněte <b>Zahrnout balíčky</b>.

## Vlastní sloupce a filtry

Stiskněte <b>⋮</b> (<b>Další možnosti exportu</b>). Otevře se panel:

- <b>Balíčky</b>: zaškrtněte <b>Zahrnout balíčky</b>, aby se přidaly vaše balíčky. Ve výchozím stavu je vypnuto a platí pro obě stažení CSV.
- <b>Sloupce k exportu</b>: zaškrtněte sloupce, které chcete. <b>Vybrat vše</b> a <b>Zrušit výběr všeho</b> jsou nahoře. Sloupce jsou kódy a názvy produktu, kategorie, podkategorie a řady, čárový kód, materiály, rozměry, hmotnosti, původ a celní kódy, <b>Sklad</b> (číslo), <b>Stav</b> (<b>Skladem</b> nebo <b>Není skladem</b>), <b>Na prodej</b> a <b>Data aktualizována</b>. Poslední sloupce jsou bezpečnostní údaje z úplného CSV: odpovědná osoba, výrobce, upozornění, návod k použití a odkazy na dokumenty.
- <b>Stav produktu</b>: <b>Aktivní</b>, <b>Ukončuje se</b>, <b>Ukončeno</b>. Na začátku je zaškrtnuto jen <b>Aktivní</b>.
- <b>Stav prodeje produktu</b>: <b>Vyloučit produkty, které nejsou na prodej</b>, <b>Vyloučit produkty, které nejsou skladem</b>, <b>Pouze produkty, které nejsou na prodej</b>.

Stiskněte <b>Exportovat rozšířené vlastnosti</b>. Soubor se otevře na nové kartě a stáhne se. Tento soubor neobsahuje ceny, popisy ani odkazy na obrázky: ty najdete v úplném souboru <b>CSV</b>.

<!-- screenshot: panel Export Options se sekcemi Columns to Export, Product State a Product Sale Status -->

## Všechny fotografie produktů (zip)

1. Stiskněte <b>Obrázky</b>. Okno oznámí <b>Your download images request is being processed.</b> Shromáždíme fotografie každého produktu v seznamu.
2. Až bude vše připraveno, okno oznámí <b>Vaše obrázky jsou připraveny ke stažení.</b> Stiskněte <b>Stáhnout</b> a uložte soubor zip.
3. Tlačítko nyní zní <b>Stáhnout obrázky</b>. Najetím myši zjistíte, jak dlouho ještě odkaz funguje. Odkaz vyprší jeden den po vytvoření.

Každá fotografie je pojmenována kódem produktu a číslem, například <b>abc-01__12345.jpg</b>, takže poznáte, ke kterému produktu patří.

Kdykoli se v kanálu produkty přidají nebo změní, starý zip se smaže. Znovu stiskněte <b>Obrázky</b> a vytvořte nový.

V tomto stažení nejsou žádná videa produktů.

## Jeden produkt, řada nebo kolekce

V části <b>Katalog</b> otevřete produkt, řadu, podkategorii, kategorii nebo kolekci. Vpravo nahoře:

- <b>CSV</b> stáhne její produkty se stejnými sloupci jako úplný soubor CSV.
- Na stránkách produktů, řad a kolekcí stiskněte <b>⋮</b> a v části <b>Vyberte jiný typ souboru ke stažení</b> vyberte <b>Obrázky</b>, abyste stáhli jejich fotografie jako soubor zip.

Na stránkách katalogu našeho webu má každá řada a produkt v seznamu dvě ikony stažení: <b>Stáhnout produkty (csv)</b> a <b>Stáhnout obrázky (zip)</b>.

## Když se něco pokazí

- **Nevidím tlačítka CSV a Obrázky.** Kanál zatím nemá žádné produkty, kanál je uzavřen, nebo jste na kartě <b>Moje balíčky</b>. Nejprve přidejte produkty, nebo se vraťte na kartu <b>Moje produkty</b>.
- **CSV obsahuje méně produktů než Moje produkty.** Úplný soubor <b>CSV</b> balíčky vynechává. Soubor <b>Exportovat rozšířené vlastnosti</b> také používá filtry <b>Stav produktu</b> a <b>Stav prodeje produktu</b>: zaškrtněte všechny stavy, abyste dostali vše.
- **"Vyberte alespoň jeden sloupec".** Zaškrtněte alespoň jeden sloupec v části <b>Sloupce k exportu</b>.
- **Odkaz na obrázky hlásí Expired nebo se neotevře.** Znovu stiskněte <b>Obrázky</b> a vytvořte nový zip.
- **Zip obsahuje jen soubor error.txt.** Žádný z produktů v seznamu nemá fotografii. Zkontrolujte, zda kanál má produkty.
- **Sloupec Manufacturer, Warnings nebo sloupec s dokumentem je prázdný.** Tuto informaci k produktu nemáme. Ne každý produkt potřebuje všechny dokumenty. Balíček složený z více produktů nemá odkazy na dokumenty: podívejte se na jednotlivé produkty v něm.
- **Excel zobrazuje divné znaky.** Otevřete soubor přes <b>Data → From Text/CSV</b> a vyberte UTF-8, nebo ho otevřete v Google Sheets.
- **"Datový kanál pro ... zatím není k dispozici, zkuste to prosím znovu později."** Soubor pro danou řadu nebo kategorii se stále vytváří. Zkuste to znovu za několik minut.
