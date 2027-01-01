---
title: Ruční zadávání objednávek
summary: Vytvořte objednávku pro koncového zákazníka v kanálu Manual/API, přidejte produkty, zvolte možnosti doručení, zaplaťte v pokladně a sledujte objednávku až do odeslání.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, objednávky, košík, pokladna, platba, zůstatek, vyzvednutí, odeslání
category: orders
series: manual
order: 4
shops: awd, dssk, dse
videos: https://v.awreels.com/v/efe14100c3a8837fd1b0b1ad777795b9.mp4
---

<aside class="tldr">
Otevřete koncového zákazníka ve svém kanálu Manual/API a stiskněte <b>Vytvořit objednávku</b>. Otevře se košík: přidejte produkty tlačítkem <b>Přidat produkty</b>, zvolte možnosti doručení a stiskněte <b>Pokračovat k pokladně</b>. Nejprve použijeme zůstatek na vašem účtu a zbytek zaplatíte kartou. Jakmile je objednávka zaplacena, jde do skladu a sledujete ji v <b>Objednávky</b>.
</aside>

## Než začnete

- Potřebujete kanál Manual/API. Viz [Kanál Manual/API](/docs/manual-and-api-channel).
- Osoba, které zboží posíláte, musí být koncovým zákazníkem tohoto kanálu. Viz [Správa koncových zákazníků](/docs/managing-clients).

## Vytvoření objednávky

1. Otevřete svůj kanál Manual/API a poté <b>Koncoví zákazníci</b>.
2. Klikněte na jméno koncového zákazníka. Otevře se jeho stránka.
3. Stiskněte <b>Vytvořit objednávku</b>.

Otevře se košík nové objednávky. Nahoře zobrazuje koncového zákazníka, jeho kontaktní údaje a doručovací adresu. Než budete pokračovat, zkontrolujte jméno a adresu.

## Přidání produktů

- <b>Přidat produkty</b> otevře okno <b>Přidat produkty do objednávky</b>. Hledejte podle názvu nebo kódu produktu, zadejte množství a produkty přidejte. Můžete vybrat jakýkoli produkt, který prodáváme, nejen ty z <b>Moje produkty</b>.
- <b>Nahrát produkty</b> přidá mnoho produktů z tabulky. V okně si stáhněte šablonu (.xlsx), vyplňte sloupce <b>code</b> a <b>quantity</b> a nahrajte ji.

Produkty se objeví v seznamu. Množství zde můžete změnit nebo řádek odebrat. Odhadovaná hmotnost balíku je zobrazena vedle adresy.

<!-- screenshot: a basket with the client and address at the top, products in the list, the delivery options and the Continue to Checkout button -->

## Volba možností doručení

- <b>Osobní odběr</b>: zapněte, pokud objednávku z našeho skladu vyzvednete vy nebo kurýr, kterého objednáte, místo abychom ji poslali my. Je za to příplatek. Když je vypnuto, pošleme objednávku na zobrazenou adresu. Chcete-li ji pro tuto objednávku změnit, stiskněte <b>Upravit</b> pod adresou.
- Rychlejší odeslání: u AW Dropship UK se tato možnost jmenuje <b>Same Day Dispatch</b>, u AW Dropship Europe <b>Premium Dispatch</b> a u AW Dropship España <b>Envío Premium</b>. Je za to příplatek. Podmínky si přečtěte u ikony informací vedle ní.
- <b>Extra protective packing for fragile items</b> (pouze AW Dropship UK): extra balení pro křehké produkty. Je za to příplatek.
- <b>Pokyny k doručení</b>: poznámka pro kurýra. <b>Tato zpráva bude vytištěna na přepravním štítku</b>, takže ji pište pro kurýra, ne pro nás.
- <b>Další pokyny</b>: poznámka pro náš tým.

Poplatky a celková částka objednávky se po přepnutí možnosti aktualizují.

Toto jsou příplatky na tomto webu:

{order_charges}

## Platba

Pokud zůstatek na vašem účtu pokrývá celou objednávku, košík místo <b>Pokračovat k pokladně</b> zobrazí <b>Odeslat objednávku</b>. Stiskněte je a objednávka se zaplatí z vašeho zůstatku. Poznámka říká <b>Toto je vaše konečné potvrzení. Můžete zaplatit celou částku z vašeho aktuálního zůstatku.</b>

Jinak:

1. Stiskněte <b>Pokračovat k pokladně</b>.
2. Pokladna zobrazí číslo objednávky. Pokud máte nějaký zůstatek, sdělí, kolik se zaplatí zůstatkem, a požádá vás o zaplacení zbytku.
3. V části <b>Online platby</b> zadejte údaje o kartě a potvrďte. Vaše banka může požadovat schválení platby ve své aplikaci nebo kódem.
4. Po provedení platby stránka zobrazí <b>Platba provedena. Čekáme na potvrzení...</b> a poté otevře objednávku.

Chcete-li objednávku před zaplacením změnit, stiskněte na stránce pokladny <b>Zpět do košíku</b>.

## Nedokončené objednávky: Košíky

Objednávka, kterou jste vytvořili, ale nezaplatili, zůstává v <b>Košíky</b> pod vaším kanálem. Číslo vedle <b>Košíky</b> v nabídce ukazuje, kolik jich máte. Otevřete košík a dokončete jej, nebo stiskněte <b>Vymazat</b> na jeho řádku (popisek <b>Smazat košík</b>) a odeberte jej. Košík se do skladu neodešle, dokud není zaplacen.

## Sledování objednávek

Otevřete <b>Objednávky</b> pod svým kanálem. Seznam ukazuje <b>Stav</b>, <b>Reference</b>, koncového zákazníka, <b>Datum</b>, položky a celkovou částku. Kliknutím na objednávku zobrazíte její produkty, dodací listy, zásilky se sledovacími odkazy a faktury.

Ikona stavu říká, kde objednávka je. Najetím myši zobrazíte název:

- <b>Podáno</b>: obdrželi jsme objednávku.
- <b>Ve skladu</b>, <b>Sbírání</b>, <b>Vybráno</b>, <b>Balení</b>, <b>Zabaleno</b>: náš tým ji připravuje.
- <b>Čekání</b>: ve skladu je pozastavena.
- <b>Finalizováno</b>: připravena k odeslání.
- <b>Odesláno</b>: odesláno. Sledovací odkaz je u objednávky.
- <b>Zrušeno</b>: objednávka byla zrušena.

Ikony nahoře u objednávky ukazují možnosti, které jste zvolili: hvězdička pro <b>Prémiové odeslání</b>, krabice pro <b>Extra balení</b>.

Pokud některé položky nemůžeme odeslat, objednávka zobrazí, že <b>Některé položky se neodesílají</b>. Peníze za tyto položky se vrací automaticky.

Stránka objednávky uvádí její faktury s tlačítkem pro stažení. Všechny vaše faktury najdete také v nabídce pod <b>Faktury</b>.

## Když se něco pokazí

- <b>Na stránce koncového zákazníka nevidím Vytvořit objednávku.</b> Tlačítko je pouze u koncových zákazníků kanálu Manual/API. U připojených kanálů objednávky přicházejí z vašeho obchodu.
- <b>Košík hlásí „Nemůžeme doručit do země …“.</b> Do této země nezasíláme. Změňte doručovací adresu, nebo zapněte <b>Osobní odběr</b>, pokud si dopravu zajišťujete sami.
- <b>Košík hlásí, že vaše fakturační adresa je zakázaná.</b> Aktualizujte fakturační adresu ve svém účtu, nebo nám napište do chatu na našem webu.
- <b>Pokračovat k pokladně je šedé a vyžaduje nahrání souboru.</b> Zvolili jste tištěnou vložku, která potřebuje vaši grafiku. Nahrajte pro ni soubor, nebo vložku před pokladnou odeberte.
- <b>Platba kartou selhala.</b> Pokladna hlásí <b>Něco se pokazilo</b>. Zkontrolujte údaje o kartě a zda vaše banka platbu schválila, a zkuste to znovu. Můžete také dobít zůstatek a zaplatit jím.
- <b>Pokladna hlásí „Platba se stále zpracovává“.</b> Neplaťte znovu. Objednávka se odešle automaticky, jakmile je platba potvrzena.
- <b>Pokladna hlásí „Objednávka již byla odeslána“.</b> Objednávka je již zaplacena. Otevřete ji v <b>Objednávky</b>.
- <b>Má objednávka je zobrazena jako Nezaplaceno.</b> Platba objednávku nepokryla. Přidejte peníze na zůstatek pomocí <b>Dobití</b>, otevřete objednávku a stiskněte <b>Platba … se zůstatkem</b>. Tlačítko se zobrazí, když váš zůstatek pokrývá dlužnou částku. Objednávka poté jde do skladu.
- <b>Potřebuji změnit nebo zrušit objednávku, kterou jsem již zaplatil(a).</b> Tlačítko pro zrušení neexistuje. Napište nám co nejdříve do chatu na našem webu. Zrušit nebo změnit ji můžeme jen před odesláním. Jakmile je zabalena, může být pozdě.
