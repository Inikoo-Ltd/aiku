---
title: Export údajov a obrázkov produktov
summary: Stiahnite produkty kanála ako súbor CSV, vyberte si vlastné stĺpce a filtre a stiahnite všetky fotografie produktov ako jeden súbor zip.
date: 2027-01-02
source_date: 2027-01-02
tags: produkty, export, csv, obrázky, stiahnutie, dátový feed
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
V <b>Moje produkty</b> kanála sú tri tlačidlá na stiahnutie: <b>CSV</b> poskytne úplné údaje o každom produkte v zozname, <b>⋮</b> vám umožní vybrať stĺpce a filtre pre menší súbor CSV a <b>Obrázky</b> zabalí všetky fotografie do jedného súboru zip. Jeden produkt, rodinu, oddelenie alebo kolekciu môžete stiahnuť aj z jeho stránky v časti <b>Katalóg</b>.
</aside>

## Kde sú tlačidlá

1. V menu otvorte <b>Kanály</b>, kliknite na svoj kanál a otvorte <b>Moje produkty</b>.
2. Vpravo hore uvidíte skupinu tlačidiel: <b>CSV</b>, <b>⋮</b> a <b>Obrázky</b>.

Tlačidlá sa zobrazujú iba vtedy, keď má kanál produkty a nie je zatvorený, a nie na karte <b>Moje balíčky</b>. Súbory obsahujú iba produkty tohto kanála. Ak chcete exportovať iný kanál, otvorte jeho <b>Moje produkty</b>.

<!-- screenshot: the CSV / ⋮ / Images button group at the top of My Products -->

## Úplné údaje o produktoch (CSV)

Stlačte <b>CSV</b>. Súbor sa stiahne okamžite. Otvorte ho v Exceli, Tabuľkách Google alebo v ľubovoľnom tabuľkovom programe. Každý riadok je jeden produkt, každý stĺpec jeden údaj.

Stĺpce sú tieto:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> alebo <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (vaša vlastná referencia produktu, ak ste ju nastavili).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (číslo EÚ pre kozmetiku, ak ho produkt má).
- <b>Price</b>: vaša cena za jedno vonkajšie balenie (balenie, ktoré objednávate). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: názov produktu.
- <b>Unit RRP</b>: odporúčaná maloobchodná cena za jednu jednotku.
- <b>Unit net weight</b> a <b>Package weight (shipping)</b> v kilogramoch. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> a <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: úroveň zásob, nie číslo: <b>Normal</b>, <b>Low</b> (menej ako 20), <b>VeryLow</b> (menej ako 5), <b>OutofStock</b>, <b>Discontinuing</b> alebo <b>Discontinued</b>.
- <b>Images</b>: odkazy na fotografie v plnej veľkosti oddelené čiarkami.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: kedy sa naposledy zmenila každá časť.
- <b>Available Quantity</b>: koľko kusov tohto produktu môžeme poslať teraz, počítané v baleniach, ktoré objednávate (nie v jednotlivých jednotkách v balení). Produkty, ktoré vyrábame alebo objednávame na požiadanie, vždy zobrazujú 250. Ak produkt nie je na predaj, je to 0.
- <b>For sale</b>: <b>Yes</b> alebo <b>No</b>.
- <b>EU responsible person</b>: názov, adresa a e-mail spoločnosti, ktorá za produkt zodpovedá v EÚ.
- <b>Manufacturer</b>: kto produkt vyrobil. Ak tento údaj nemáme, stĺpec je prázdny.
- <b>Warnings</b> a <b>How to use</b>: bezpečnostné texty, ktoré k produktu máme. Niektoré sú v inom jazyku ako obchod.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: odkazy na zverejnené dokumenty produktu. Viac odkazov je oddelených čiarkami, najnovší je prvý.

Balíčky sú vynechané. Ak ich chcete zahrnúť, najprv otvorte <b>⋮</b> a začiarknite <b>Zahrnúť balíčky</b>.

## Vlastné stĺpce a filtre

Stlačte <b>⋮</b> (<b>Ďalšie možnosti exportu</b>). Otvorí sa panel:

- <b>Balíčky</b>: začiarknite <b>Zahrnúť balíčky</b>, aby sa pridali vaše balíčky. Predvolene je vypnuté a platí pre obe stiahnutia CSV.
- <b>Stĺpce na export</b>: začiarknite stĺpce, ktoré chcete. <b>Vybrať všetko</b> a <b>Zrušiť výber všetkých</b> sú navrchu. Stĺpce sú kódy a názvy produktu, oddelenia, pododdelenia a rodiny, čiarový kód, materiály, rozmery, hmotnosti, pôvod a colné kódy, <b>Sklad</b> (číslo), <b>Stav</b> (<b>Na sklade</b> alebo <b>Nie je na sklade</b>), <b>Na predaj</b> a <b>Údaje aktualizované</b>. Posledné stĺpce sú bezpečnostné údaje z úplného CSV: zodpovedná osoba, výrobca, upozornenia, návod na použitie a odkazy na dokumenty.
- <b>Stav produktu</b>: <b>Aktívne</b>, <b>Vyraďuje sa</b>, <b>Vyradené</b>. Na začiatku je začiarknuté iba <b>Aktívne</b>.
- <b>Stav predaja produktu</b>: <b>Vylúčiť produkty, ktoré nie sú na predaj</b>, <b>Vylúčiť produkty, ktoré nie sú na sklade</b>, <b>Iba produkty, ktoré nie sú na predaj</b>.

Stlačte <b>Exportovať rozšírené vlastnosti</b>. Súbor sa otvorí na novej karte a stiahne sa. Tento súbor neobsahuje ceny, popisy ani odkazy na obrázky: na ne použite úplné <b>CSV</b>.

<!-- screenshot: the Export Options panel with Columns to Export, Product State and Product Sale Status -->

## Všetky fotografie produktov (zip)

1. Stlačte <b>Obrázky</b>. Okno hovorí <b>Your download images request is being processed.</b> Zbierame fotografie každého produktu v zozname.
2. Keď je pripravené, okno hovorí <b>Vaše obrázky sú pripravené na stiahnutie.</b> Stlačte <b>Stiahnuť</b> a uložte súbor zip.
3. Tlačidlo teraz hovorí <b>Stiahnuť obrázky</b>. Ak nad ním podržíte myš, uvidíte, ako dlho odkaz ešte funguje. Odkaz vyprší jeden deň po vytvorení.

Každá fotografia je pomenovaná kódom produktu a číslom, napríklad <b>abc-01__12345.jpg</b>, takže vidíte, ku ktorému produktu patrí.

Kedykoľvek sa produkty v kanáli pridajú alebo zmenia, starý zip sa odstráni. Na vytvorenie nového znova stlačte <b>Obrázky</b>.

V tomto stiahnutí nie sú žiadne videá produktov.

## Jeden produkt, rodina alebo kolekcia

V časti <b>Katalóg</b> otvorte produkt, rodinu, pododdelenie, oddelenie alebo kolekciu. Vpravo hore:

- <b>CSV</b> stiahne jeho produkty s rovnakými stĺpcami ako úplné CSV.
- Na stránkach produktu, rodiny a kolekcie stlačte <b>⋮</b> a v časti <b>Vyberte iný typ súboru na stiahnutie</b> vyberte <b>Obrázky</b>, aby ste stiahli ich fotografie ako súbor zip.

Na stránkach katalógu našej webovej stránky má každá rodina a produkt v zozname dve ikony na stiahnutie: <b>Stiahnuť produkty (csv)</b> a <b>Stiahnuť obrázky (zip)</b>.

## Keď sa niečo pokazí

- **Nevidím tlačidlá CSV a Obrázky.** Kanál ešte nemá produkty, kanál je zatvorený alebo ste na karte <b>Moje balíčky</b>. Najprv pridajte produkty alebo sa vráťte na kartu <b>Moje produkty</b>.
- **CSV má menej produktov ako Moje produkty.** Úplné <b>CSV</b> vynecháva balíčky. Súbor <b>Exportovať rozšírené vlastnosti</b> navyše používa filtre <b>Stav produktu</b> a <b>Stav predaja produktu</b>: začiarknite všetky stavy, aby ste dostali všetko.
- **"Vyberte aspoň jeden stĺpec".** Začiarknite aspoň jeden stĺpec v <b>Stĺpce na export</b>.
- **Odkaz na obrázky hovorí Expired alebo sa neotvorí.** Znova stlačte <b>Obrázky</b> a vytvorte nový zip.
- **Zip obsahuje iba súbor s názvom error.txt.** Žiadny z produktov v zozname nemá fotografiu. Skontrolujte, či má kanál produkty.
- **Stĺpec Manufacturer, Warnings alebo stĺpec s dokumentom je prázdny.** Túto informáciu k produktu nemáme. Nie každý produkt potrebuje všetky dokumenty. Balíček zložený z viacerých produktov nemá odkazy na dokumenty: pozrite si jednotlivé produkty v ňom.
- **Excel zobrazuje zvláštne znaky.** Otvorte súbor cez <b>Data → From Text/CSV</b> a vyberte UTF-8 alebo ho otvorte v Tabuľkách Google.
- **"Dátový kanál pre ... zatiaľ nie je dostupný, skúste to neskôr."** Súbor pre túto rodinu alebo oddelenie sa ešte vytvára. Skúste to znova o niekoľko minút.
