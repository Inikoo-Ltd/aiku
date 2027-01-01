---
title: Přehled vašich objednávek
summary: Najděte objednávky každého prodejního kanálu, přečtěte si jejich stav, zjistěte, co bylo odesláno a co jste zaplatili, a pochopte, proč je objednávka nezaplacená, zrušená nebo vůbec chybí.
date: 2026-09-25
source_date: 2026-09-25
tags: objednávky, stav objednávky, nezaplaceno, zrušeno, seznam objednávek
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Objednávky se vedou podle prodejních kanálů. V levé nabídce otevřete svůj kanál a klikněte na <b>Objednávky</b>. Každá objednávka ukazuje svůj stav a červený štítek <b>Nezaplaceno</b>, když jsme zatím nemohli strhnout peníze. Nezaplacená objednávka čeká a do skladu se neodešle, dokud není zaplacena. Kliknutím na referenci objednávky zobrazíte produkty, doručovací adresu, sledovací číslo a fakturu.
</aside>

## Kde jsou vaše objednávky

Každý kanál, který jste připojili (Shopify, eBay, TikTok, WooCommerce a další, a váš manuální kanál), má vlastní seznam objednávek.

1. V levé nabídce najděte svůj kanál pod <b>Kanály</b>.
2. Pod ním klikněte na <b>Objednávky</b>.

Seznam má tyto sloupce: <b>Stav</b>, <b>Reference</b>, <b>Koncový zákazník</b>, <b>Datum</b>, <b>Položky</b> a <b>Celkem</b>. Nejnovější objednávky jsou nahoře. Pomocí vyhledávacího pole najdete objednávku podle reference.

<b>Reference</b> je naše číslo objednávky. Není to číslo objednávky ve vašem obchodě ani sledovací číslo. Sledovací číslo najdete podle návodu [Zjištění sledovacího čísla objednávky](/docs/tracking-numbers).

V kanálu Manual/API nejsou objednávky, které ještě připravujete, v tomto seznamu. Jsou v <b>Košíky</b> pod stejným kanálem, dokud je nezadáte.

Chcete-li seznam stáhnout, použijte tlačítko exportu nahoře na stránce a zvolte <b>Excel</b> nebo <b>CSV</b>.

<!-- screenshot: the Orders list of one channel, with the Status column, a reference with the red Unpaid label, and the export button -->

## Co jednotlivé stavy znamenají

- <b>Podáno</b>: objednávku máme. Pokud není zaplacena, zůstane zde, dokud nebude zaplacena.
- <b>Ve skladu</b>: objednávka je zaplacena a čeká na vychystání.
- <b>Sbírání</b>: sklad vychystává produkty.
- <b>Čekání</b>: vychystávání je pozastaveno, například když sklad kontroluje produkt.
- <b>Vybráno</b>, <b>Balení</b>, <b>Zabaleno</b>: balík se připravuje.
- <b>Finalizováno</b>: objednávka je vyfakturována a připravena k odeslání.
- <b>Odesláno</b>: balík opustil náš sklad. Sledovací číslo je u objednávky.
- <b>Zrušeno</b>: objednávka nebude odeslána.

Vedle reference můžete také vidět malé ikony pro <b>Prémiové odeslání</b>, <b>Extra balení</b> a <b>Pojištění</b>, pokud jste je u dané objednávky zvolili.

## Nezaplacené objednávky

Červený štítek <b>Nezaplaceno</b> znamená, že jsme zatím nemohli strhnout celou částku. Objednávka zůstává <b>Podáno</b> a do skladu se neodešle.

Když objednávka přijde z vašeho obchodu, platíme ji takto:

1. Nejprve z vašeho zůstatku.
2. Pokud zůstatek nestačí, z vašich uložených karet, počínaje výchozí kartou.

Pokud nefunguje ani jedno, objednávka čeká a pošleme vám e-mail, že je pozastavena. Nejčastěji se to stává proto, že pro kanál není uložena žádná karta. Aby se to neopakovalo, uložte kartu: viz [Platba za vaše objednávky](/docs/topping-up-and-paying-with-balance).

Zaplacení čekající objednávky:

1. Dobijte zůstatek alespoň o dlužnou částku. Viz [Platba za vaše objednávky](/docs/topping-up-and-paying-with-balance).
2. Znovu otevřete objednávku. Žlutý rámeček říká <b>Objednávka ... ještě není zaplacena</b> a ukazuje <b>Váš zůstatek</b>.
3. Klikněte na tlačítko <b>Platba ... se zůstatkem</b>. Zobrazuje dlužnou částku.

Objednávka poté jde do skladu. Tlačítko se zobrazí, jen když váš zůstatek pokrývá celou dlužnou částku, dokud je objednávka ve stavu <b>Podáno</b> nebo <b>Sbírání</b>.

<b>Poznámka:</b> kartu sami znovu nezkoušíme. Čekající objednávka zůstává čekat, dokud ji nezaplatíte.

## Uvnitř objednávky

Kliknutím na referenci objednávky ji otevřete. Uvidíte:

- Nahoře časovou osu s kroky, kterými objednávka prošla, a štítek <b>Zaplacené</b> nebo <b>Nezaplaceno</b>.
- Vašeho koncového zákazníka: jméno, e-mail, telefon a doručovací adresu.
- <b>Hmotnost</b>: odhadovaná hmotnost všech produktů.
- <b>Dodací listy</b>: balíky, jejich stav a pod <b>Zásilky</b> dopravce a sledovací číslo. Ikona PDF (<b>Stáhnout seznam odběru</b>) stáhne seznam produktů v balíku.
- <b>Faktury</b>: naše faktura k objednávce, k otevření nebo stažení jako PDF. Viz [Vaše faktury](/docs/invoices).
- Souhrn ceny: <b>Položky</b>, poplatky, <b>Netto</b>, daň a <b>Celkem</b>.

Toto jsou příplatky na tomto webu:

{order_charges}

- Záložka <b>Transakce</b>: každý produkt s jeho <b>Množství</b>. Když bylo odesláno méně, než bylo objednáno, odeslané množství je zobrazeno červeně nad objednaným množstvím, které je přeškrtnuté.
- <b>Poznámky od zaměstnanců</b>, <b>Pokyny k doručení</b> a <b>Další pokyny</b>. Pokyny k doručení se tisknou na přepravní štítek.

<!-- screenshot: an order page showing the timeline, the Delivery Notes box with a tracking number and the Invoices box -->

## Když nebylo odesláno vše

Někdy nemůžeme odeslat každý produkt, například když jeden při vychystávání dojde. Stránka objednávky pak zobrazí <b>Odesláno | Modified</b> a v seznamu se vedle stavu zobrazí žlutá výstražná ikona. Záložka <b>Transakce</b> ukazuje, které produkty nebyly odeslány. Peníze za produkty, které jsme neodeslali, se vrátí na váš zůstatek samy, jakmile je objednávka vyfakturována.

## Zrušené objednávky

Zrušená objednávka ukazuje nahoře stav <b>Zrušeno</b> a červený rámeček <b>Objednávka zrušena</b>, pokud byl zaznamenán důvod. Peníze, které jste za ni již zaplatili, se vrátí na váš zůstatek.

U objednávky ze Shopify je nahoře také tlačítko synchronizace (popisek <b>Synchronizovat stav objednávky</b>). Kliknutím sdělíte Shopify, že objednávka byla zrušena. Pokud vidíte <b>Stav objednávky na Shopify je aktuální</b>, Shopify už o tom ví.

Tlačítko pro zrušení neexistuje. Chcete-li objednávku zrušit, požádejte nás v chatu na našem webu a uveďte referenci objednávky. Zrušit ji můžeme jen před odesláním. Jakmile je objednávka zabalena, může být pozdě.

## Zanechání recenze

Na některých našich webech se nějakou dobu po odeslání objednávky nahoře u objednávky objeví tlačítko <b>Recenze</b>. Použijte je k ohodnocení objednávky a produktů.

## Když se něco pokazí

**Objednávka z mého obchodu není v seznamu.** Zkontrolujte to v tomto pořadí:

- Přenesou se jen produkty, které jsou v <b>Moje produkty</b> daného kanálu. Pokud žádný z produktů v objednávce není v <b>Moje produkty</b>, objednávka se v <b>Objednávky</b> nezobrazí, protože není co odeslat.
- Zkontrolujte, zda se díváte na správný kanál. Každý kanál má vlastní seznam.
- Kanál musí být stále připojen. Pokud stránka kanálu uvádí, že není připojen, nejprve jej znovu připojte.
- **Shopify**: přenesou se jen objednávky, které Shopify posílá na naši lokaci pro vychystávání, a přicházejí jako požadavek na vychystání. Pokud produkt v objednávce není v <b>Moje produkty</b>, tato část požadavku je na Shopify zamítnuta a zbytek se přenese. Když je zamítnut celý požadavek (žádný z produktů není v <b>Moje produkty</b>, nebo objednávka nemá doručovací adresu), objednávka se v <b>Objednávky</b> zobrazí jako <b>Zrušeno</b> s důvodem pod <b>Poznámky od zaměstnanců</b>. Opravte objednávku na Shopify a požádejte o vychystání znovu. Objednávka, kterou vychystává váš vlastní obchod, která už je vychystána nebo jejíž požadavek byl na Shopify zrušen, se nepřenese. To je obvyklý důvod, proč nedorazí zkušební objednávka: zkontrolujte na Shopify, zda jsou její produkty skladem na naší lokaci.

**Můj požadavek na vychystání na Shopify byl přijat, ale nevidím objednávku k zaplacení.** Podívejte se do <b>Objednávky</b> kanálu Shopify na její stav a červený štítek <b>Nezaplaceno</b>. Pokud tam není, napište nám do chatu na našem webu a uveďte číslo objednávky ze Shopify.

**Objednávka je dlouho ve stavu Podáno.** Téměř vždy je nezaplacená. Postupujte podle kroků v části „Nezaplacené objednávky“ výše.

**Objednávka hlásí „Nemůžeme doručit do země ...“.** Z tohoto webu do této země nezasíláme. Viz [Země, do kterých nemůžeme doručovat](/docs/delivery-restrictions).

**Produkt dorazil rozbitý, nebo můj kupující chce něco vrátit.** Napište nám do chatu na našem webu a uveďte referenci objednávky a fotografie. Váš kupující nesmí nic posílat zpět, dokud se na tom s námi v chatu nedohodneme. Vrácené peníze jdou na váš zůstatek.
