---
title: Správa produktů v kanálu Manual/API
summary: Přidejte produkty, které prodáváte, do Moje produkty v kanálu Manual/API, importujte je z tabulky nebo z jiného kanálu, stáhněte si data a obrázky produktů a odeberte produkty, které už neprodáváte.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, moje produkty, portfolio, přidání produktů, import, csv, obrázky
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
<b>Moje produkty</b> je seznam produktů, které prodáváte v kanálu. Otevřete ho pod svým kanálem Manual/API a stisknutím <b>Přidat produkty</b> vyberte produkty z našeho katalogu. V kanálu Manual/API se nikam nic nenahrává: seznam slouží pro vaši vlastní potřebu a pro API. K ručnímu zadávání objednávek ho nepotřebujete. Chcete-li produkt přestat prodávat, stiskněte tlačítko <b>X</b> na jeho řádku.
</aside>

## Otevření Moje produkty

V menu přejděte do svého kanálu Manual/API a otevřete <b>Moje produkty</b>. Můžete také stisknout <b>Zobrazit vše</b> v boxu <b>Produkty</b> na stránce kanálu.

Pokud je seznam prázdný, stránka zobrazí <b>Ve svém portfoliu nemáte žádné položky</b> a tlačítko <b>Přidat produkt</b>.

Každý řádek produktu zobrazuje obrázek, název a kód, zásoby, které máme (<b>Zásoby:</b>), hmotnost, vaši cenu (<b>Cena:</b>) a doporučenou maloobchodní cenu (<b>DMOC:</b>).

## Přidání produktů

1. Stiskněte <b>Přidat produkty</b>.
2. Otevře se okno <b>Přidejte produkty k vašemu produktu</b>.
3. Vyberte, podle čeho hledat: <b>Produkt</b> hledá v názvech a kódech produktů, <b>Kategorie</b>, <b>Podkategorie</b> a <b>Řada</b> najdou produkty ve skupině s daným názvem.
4. Pište do vyhledávacího pole a zaškrtněte produkty, které chcete.
5. Stiskněte <b>Přidat … products and close</b>. Číslo je počet produktů, které jste zaškrtli.

<!-- screenshot: okno Add products s filtrem Product / Department / Sub-department / Family a tlačítkem Add products and close -->

Zobrazí se <b>Portfolia byla úspěšně přidána</b> a produkty se objeví v seznamu.

## Přidání mnoha produktů najednou

### Z tabulky

1. Stiskněte tlačítko pro nahrání vedle <b>Přidat produkty</b> (nápověda <b>Import ze souboru xlsx</b>).
2. V okně <b>Hromadný import portfolií</b> stiskněte <b>Stáhnout šablonu (.xlsx)</b>.
3. Do sloupce <b>sku</b> vyplňte naše kódy produktů, jeden na řádek. Sloupec <b>title</b> je volitelný.
4. Nahrajte soubor.

Řádky se přeskočí, pokud kód v našem obchodě neexistuje nebo produkt není na prodej. Historie nahrávání ukazuje, co bylo přidáno a co selhalo.

### Z jiného kanálu

Pokud už máte produkty v jiném kanálu, můžete je zkopírovat. Stiskněte tlačítko se třemi tečkami vedle <b>Přidat produkty</b>. V části <b>Klonovat portfolio z kanálu:</b> vyberte kanál, ze kterého se má kopírovat. Číslo v závorce je počet jeho produktů. Kopírování běží na pozadí a po dokončení se stránka znovu načte.

## Vyhledání produktů v seznamu

Použijte vyhledávací pole nebo tlačítka filtrů nad seznamem:

- <b>Pouze na prodej</b>: produkty, které můžete nyní objednat.
- <b>Není na prodej</b>: produkty, které momentálně neprodáváme.
- <b>Ukončeno</b>: produkty, které už znovu prodávat nebudeme.
- <b>Není skladem</b>: produkty, které momentálně nejsou skladem.

Ikona přeškrtnutého rámečku znamená, že je produkt ukončen. Jeho nápověda říká <b>Tato produktová řada byla ukončena. Prosím, odstraňte tuto položku.</b> Ikona přeškrtnutých peněz znamená <b>Tato produktová řada momentálně není v prodeji</b>. Tyto produkty odeberte ze svého webu, aby je vaši kupující nemohli objednat.

## Získání dat a obrázků produktů pro váš web

V kanálu Manual/API produkty na váš web nenahráváme. Data si vezměte odtud:

- <b>CSV</b>: stáhne váš seznam produktů s cenami, zásobami a popisy.
- Tlačítko se třemi tečkami vedle <b>CSV</b> otevře <b>Možnosti exportu</b>. Vyberte sloupce, <b>Stav produktu</b> a <b>Stav prodeje produktu</b>, které chcete, a poté stiskněte <b>Exportovat rozšířené vlastnosti</b>. Zaškrtnutím <b>Zahrnout balíčky</b> přidáte své balíčky.
- <b>Obrázky</b>: připraví stažení obrázků vašich produktů. Až bude vše připraveno, stiskněte <b>Stáhnout obrázky</b>. Odkaz funguje jen omezenou dobu, uvedenou v nápovědě tlačítka.
- Přes API může váš systém číst stejný seznam a stahovat ho jako feed CSV nebo JSON. Viz [Kanál Manual/API](/docs/manual-and-api-channel).

Zásoby a ceny se mění. Seznam stahujte znovu nebo ho čtěte přes API dostatečně často, aby byl váš web správně.

## Odebrání produktu

Stiskněte tlačítko <b>X</b> na řádku produktu (nápověda <b>Odebrat produkt ze seznamu</b>). Produkt opustí váš seznam. Objednávky, které jste s ním již zadali, se nemění. Později ho můžete znovu přidat pomocí <b>Přidat produkty</b>.

## Když se něco pokazí

- <b>V okně Přidat produkty nemohu najít produkt.</b> Zkontrolujte, zda hledáte na správné kartě: <b>Produkt</b> hledá názvy a kódy produktů, <b>Řada</b> a <b>Kategorie</b> hledají názvy skupin. Okno nezobrazuje produkty, které už jsou ve vašem seznamu, produkty, které nejsou na prodej, a ukončené produkty.
- <b>Při nahrání mé tabulky se přeskočily řádky s "SKU nebylo v tomto obchodě nalezeno".</b> Kód ve sloupci <b>sku</b> není jedním z našich kódů produktů na tomto webu. Zkopírujte kód přesně tak, jak je uveden u produktu.
- <b>Při nahrání mé tabulky se přeskočily řádky s "Produkt není na prodej".</b> Tento produkt momentálně neprodáváme. Vynechte ho.
- <b>Produkt se zobrazuje jako ukončený nebo není na prodej.</b> Nelze ho objednat. Odeberte ho ze svého webu i z <b>Moje produkty</b>.
- <b>Produkt není skladem.</b> Zůstává ve vašem seznamu. Pomocí <b>Není skladem</b> tyto produkty najdete a na svém webu je skryjte, dokud se nevrátí.
- <b>Odkaz ke stažení obrázků už nefunguje.</b> Odkaz vyprší. Znovu stiskněte <b>Obrázky</b> a vytvořte nový.
- <b>Moje produkty nejsou na mém webu.</b> Z kanálu Manual/API nikdy nenahráváme. Načtěte je sami pomocí stažení CSV nebo přes API. Pokud prodáváte na platformě uvedené na stránce <b>Přidat prodejní kanál</b>, například Shopify, WooCommerce, eBay nebo TikTok Shop, připojte tuto platformu jako vlastní kanál a produkty se nahrají za vás.
