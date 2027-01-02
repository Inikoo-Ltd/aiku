---
title: Kanál Manual/API
summary: Vytvořte si kanál Manual/API, abyste mohli prodávat z vlastního webu, tržiště nebo aplikace, zadávat objednávky ručně nebo nám je posílat přes naše API.
date: 2027-01-02
source_date: 2027-01-02
tags: manual, api, prodejní kanál, vlastní web, token api, integrace
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/166a397ba5387bb6c37941df5ffd6c27.mp4
---

<aside class="tldr">
Kanál <b>Manual/API</b> použijte, když váš obchod není na žádné z platforem, ke kterým se připojujeme, nebo když chcete objednávky zadávat sami. Přejděte do <b>Kanály</b>, stiskněte <b>Přidat prodejní kanál</b>, poté <b>Vytvořit</b> na kartě <b>Manual/API</b> a zadejte název. Potom přidáte produkty do <b>Moje produkty</b>, své kupující přidáte jako <b>Koncoví zákazníci</b> a vytvoříte pro ně objednávky, ručně nebo přes API.
</aside>

## Kdy použít kanál Manual/API

Kanál Manual/API není propojen s žádným obchodem. Na žádný web se nic nenahrává a žádné objednávky nepřicházejí samy. Použijte jej, když:

- Prodáváte na vlastním webu, na tržišti, ke kterému se nepřipojujeme, na sociálních sítích nebo po telefonu a chcete nám každou objednávku poslat sami.
- Máte vlastní systém nebo vývojáře a chcete nám posílat objednávky přes naše API.

Pokud je váš obchod na platformě zobrazené na stránce <b>Přidat prodejní kanál</b>, například Shopify, WooCommerce, eBay nebo TikTok Shop, připojte raději tuto platformu. Produkty se pak nahrají za vás a objednávky přicházejí samy.

Kanálů Manual/API můžete mít i více, například jeden pro každý web.

## Vytvoření kanálu

1. V nabídce otevřete <b>Kanály</b>. Zobrazí se seznam vašich <b>Prodejní kanály</b>.
2. Stiskněte <b>Přidat prodejní kanál</b>. Stránka zobrazí <b>Vyberte kanál, který chcete vytvořit</b>.
3. Na kartě <b>Manual/API</b> stiskněte <b>Vytvořit</b>.
4. Otevře se okno <b>Vytvořit ruční platformu</b>. Zadejte název kanálu, například název svého webu. Název může mít nejvýše 28 znaků.
5. Stiskněte <b>Vytvořit</b>.

<!-- screenshot: the Add Sales Channel page with the Manual/API card and its Create button, and the Create platform manual window -->

Zobrazí se zpráva <b>Váš ruční obchod byl vytvořen.</b> a otevře se stránka kanálu.

Každý z vašich kanálů potřebuje vlastní název. Pokud už název používá jiný z vašich kanálů, okno zobrazí chybu. Zvolte jiný název.

## Stránka vašeho kanálu

Stránka kanálu má jako nadpis název vašeho kanálu a záhlaví <b>Manuální/API správa objednávek</b>. Zobrazuje tři okénka, každé s odkazem <b>Zobrazit vše</b>:

- <b>Objednávky</b>: objednávky, které jste v tomto kanálu zadali.
- <b>Koncoví zákazníci</b>: lidé, kterým posíláte objednávky.
- <b>Produkty</b>: produkty ve vašem seznamu <b>Moje produkty</b>.

V nabídce pod názvem kanálu najdete:

- <b>Košíky</b>: objednávky, které jste založili a ještě nezaplatili.
- <b>Moje produkty</b>: produkty, které v tomto kanálu prodáváte. Viz [Správa produktů v kanálu Manual/API](/docs/managing-products-on-the-manual-channel).
- <b>Koncoví zákazníci</b>: vaši kupující. Viz [Správa koncových zákazníků](/docs/managing-clients).
- <b>Objednávky</b>: vaše zadané objednávky. Viz [Ruční zadávání objednávek](/docs/placing-orders-manually).
- <b>API</b>: tokeny a dokumentace pro propojení vašeho vlastního systému. Stejnou stránku otevře tlačítko <b>API</b> nahoře na stránce kanálu vedle <b>Upravit</b>. Když je okno úzké nebo je vedle stránky otevřený chat, menu může zobrazovat jen ikony bez názvů: použijte tlačítko nebo hledejte ikonu zástrčky.

Obvyklý postup je tento:

1. Produkty, které prodáváte, přidejte do <b>Moje produkty</b> pomocí <b>Přidat produkty</b>. To je potřeba pro API. U objednávek, které zadáváte sami, je to volitelné: v košíku si můžete vybrat jakýkoli produkt, který prodáváme.
2. Když přijde objednávka, otevřete <b>Koncoví zákazníci</b>, najděte svého kupujícího nebo ho přidejte.
3. Na stránce koncového zákazníka stiskněte <b>Vytvořit objednávku</b>, přidejte produkty a množství a zaplaťte.

## Změna názvu nebo uzavření kanálu

Kanál přejmenujete tak, že na jeho stránce stisknete <b>Upravit</b> a změníte <b>Název obchodu</b>.

Chcete-li kanál uzavřít, přejděte do <b>Kanály</b> a stiskněte tlačítko zavření ve sloupci <b>Akce</b> (popisek <b>Zavřít kanál</b>). Okno <b>Zavřít tento kanál?</b> vysvětluje, co uzavření znamená; zadejte název kanálu a stiskněte <b>Zavřít kanál</b>. Uzavřený kanál z nabídky zmizí. Vaše dřívější objednávky a faktury zůstanou zachovány.

## Propojení vlastního systému přes API

API umožňuje vašemu webu nebo aplikaci dělat samostatně to, co děláte na stránkách kanálu: číst náš katalog produktů s aktuálními cenami, přidávat produkty do <b>Moje produkty</b>, vytvářet a měnit koncové zákazníky, vytvářet objednávky, přidávat do nich produkty, odesílat je a sledovat. Seznam <b>Moje produkty</b> si také můžete stáhnout jako zdroj CSV nebo JSON a nahrát produkty na vlastní web. Oba zdroje obsahují také bezpečnostní údaje každého produktu: odpovědnou osobu v EU, výrobce, upozornění, návod k použití a odkazy na bezpečnostní dokumenty. Viz [Export dat a obrázků produktů](/docs/exporting-product-data).

Pod svým kanálem otevřete <b>API</b>. Stránka má tyto záložky:

- <b>Přehled</b>: jak se připojit, základní adresa API a tlačítko <b>Dokumentace k API</b>. Dokumentace uvádí každý endpoint s příklady.
- <b>Tokeny API</b>: tokeny tohoto kanálu.
- <b>Volání API</b>: požadavky, které Váš systém odeslal.
- <b>Historie</b>: změny provedené na vašem účtu.

Začněte koncovými zákazníky: každá objednávka přes API patří nějakému koncovému zákazníkovi, takže Váš systém nejprve vytvoří jeho záznam. [Vytváření koncových zákazníků přes API](/docs/creating-clients-with-the-api) obsahuje úplný příklad požadavku a odpovědi, všechna pole a význam každé chyby.

### Získání tokenu

1. Stiskněte <b>Generovat token API</b>.
2. Pokud je token jen pro čtení dat, zaškrtněte <b>Pouze pro čtení (nelze vytvářet, měnit ani odesílat objednávky)</b>.
3. Stiskněte <b>Kliknutím vygenerujete</b>.
4. Token zkopírujte ikonou kopírování a bezpečně jej uložte. Okno říká <b>Uložte si tento token na bezpečné místo, znovu už jej neuvidíte.</b> Krátký štítek v seznamu tokenů je jen název, nikoli samotný token.

Token posílejte s každým požadavkem v hlavičce <b>Authorization: Bearer</b>, za kterou následuje Váš token. Každý token patří jednomu kanálu: produkty, koncoví zákazníci a objednávky, které Váš systém vytvoří, přicházejí do tohoto kanálu. Aby token přestal fungovat, smažte jej v záložce <b>Tokeny API</b>.

<!-- screenshot: the API page Overview tab with the API documentation and Generate API token buttons -->

### Nejprve vyzkoušejte na stagingu

Záložka <b>Přehled</b> obsahuje také <b>Otevřít testovací kopii</b>. Staging je samostatná kopie webu, na které můžete testovat bez skutečných objednávek a plateb. Přihlaste se stejným e-mailem a heslem. Staging se každou neděli ve 03:00 UTC obnoví čerstvou kopií, čímž se smaže vše, co jste tam vytvořili. Tokeny ze skutečného webu na stagingu nefungují: vygenerujte si samostatný token na stagingu a po každém obnovení nový. Základní adresa stagingu je zobrazena v záložce <b>Přehled</b>.

Chcete-li platit objednávky na stagingu bez skutečných peněz, přidejte si testovací zůstatek: na stagingu otevřete <b>Dobití</b>, zadejte částku a zaplaťte testovací kartou zobrazenou na platební stránce. Nikdy tam nepoužívejte skutečnou kartu. Žádné peníze se nestrhnou, zůstatek existuje pouze na stagingu a váš skutečný zůstatek se nezmění. Objednávky, které pak odešlete přes staging API, se platí z tohoto zůstatku. Obnovení testovací zůstatek smaže, proto jej po každém obnovení dobijte znovu.

Objednávky na stagingu sklad nevychystává ani neodesílá. Chcete-li vyzkoušet, jak API vrací odeslanou objednávku se sledováním zásilky, zaplaťte objednávku na stagingu, počkejte, až se zobrazí <b>Ve skladu</b>, a odešlete <code>PATCH dropshipping/order/{id}/dispatch-test</code> na základní adresu stagingu se svým tokenem ze stagingu. Objednávka projde vychystáním a balením a vrátí se jako <b>Odesláno</b> s testovacím sledovacím číslem <code>TEST-</code> následovaným číslem objednávky. Nic se neodesílá, nevolá se žádný dopravce a na skutečném webu se nic nezmění; toto volání funguje pouze na stagingu. Vyzkoušejte to před dalším obnovením, které vše smaže. Napište nám v chatu na našem webu, co fungovalo a co chybělo: chat je na skutečném webu, takže vaše zpětná vazba se po obnovení zachová.

Chcete-li vyzkoušet jiné konce, pošlete v těle téhož volání <code>{"outcome": "partial"}</code> nebo <code>{"outcome": "cancelled"}</code>. <code>partial</code> označí první řádek jako nedostupný a zbytek odešle, takže objednávka potřebuje alespoň dva řádky. <code>cancelled</code> objednávku zruší a to, co jste zaplatili, vrátí na Váš zůstatek na stagingu. Bez <code>outcome</code> se odešle celá objednávka.

Co API vrací u objednávky:

- <code>state</code>: <code>creating</code> (ještě neodesláno), <code>submitted</code>, <code>in_warehouse</code> (čeká na vychystání), <code>handling</code> (vychystává se), <code>handling_blocked</code> (vychystávání je zastaveno, protože položka chybí: náš tým vás kontaktuje nebo ji nahradí, poté vychystávání pokračuje), <code>picked</code>, <code>packing</code>, <code>packed</code>, <code>finalised</code> (vyfakturováno, připraveno k odeslání), <code>dispatched</code> nebo <code>cancelled</code>. Samostatný stav pozastavení neexistuje: nejblíže je <code>handling_blocked</code> a nezaplacená objednávka zůstává <code>submitted</code>.
- <code>pay_status</code>: <code>unpaid</code>, <code>paid</code>, <code>no_need</code> (není co platit) nebo <code>unknown</code>.
- Každý řádek v <code>transactions</code>: <code>quantity_ordered</code>, po odeslání objednávky pak <code>quantity_dispatched</code>. Řádek, který jsme nemohli odeslat, je odeslán s menším množstvím, než bylo objednáno: rozdíl je to, co nebylo skladem. <code>quantity_cancelled</code> se nastaví, když je zrušena celá objednávka. Pokud po odeslání objednávky řádek změníme, <code>quantity_ordered</code> ukazuje nové množství. <code>quantity_fail</code> je u objednávek zadaných přes API 0.
- <code>shipments</code>: jedna položka na zásilku, s <code>shipper_label</code> (dopravce), <code>tracking_number</code>, <code>trackings</code> a <code>tracking_urls</code>. Objednávka se odesílá jednou, takže pro pozdější část neexistuje druhá zásilka.

### Jak se platí objednávky přes API

Když Váš systém odešle objednávku, zaplatíme ji nejprve z vašeho zůstatku na účtu a poté z vašich uložených karet. Před zahájením přidejte kartu. Jakmile máte token, nabídka zobrazí <b>Uložené karty</b>. Dokud není uložena žádná karta, stránka API zobrazuje <b>Zatím nemáte uložené žádné karty.</b> s tlačítkem <b>Přidat kartu</b>.

Pokud objednávku nepokryje ani Váš zůstatek, ani karty, je objednávka označena <b>Nezaplaceno</b> a do skladu nepostoupí. Přidejte peníze na zůstatek pomocí <b>Dobití</b>, otevřete objednávku a stiskněte <b>Platba … se zůstatkem</b>. Tlačítko se zobrazí, když Váš zůstatek pokrývá dlužnou částku.

## Když se něco pokazí

- <b>Při vytváření kanálu se zobrazí, že název je již obsazen.</b> Jiný z vašich otevřených kanálů má tento název. Zadejte jiný název. Název uzavřeného kanálu lze použít znovu.
- <b>Mé objednávky nepřicházejí samy.</b> Kanál Manual/API nikdy neshromažďuje objednávky z webu. Vytvořte je na stránce koncového zákazníka nebo je pošlete ze svého systému přes API. Pokud prodáváte na platformě zobrazené na stránce <b>Přidat prodejní kanál</b>, připojte tuto platformu jako samostatný kanál.
- <b>Mé produkty nejsou na mém webu.</b> Z kanálu Manual/API nic nenahráváme. Nahrajte je na svůj web sami, pomocí stažení CSV v <b>Moje produkty</b> nebo přes API.
- <b>Ztratil(a) jsem token API.</b> Nelze jej znovu zobrazit. Vygenerujte nový token, vložte jej do svého systému a starý smažte.
- <b>API odmítá vytvořit koncového zákazníka.</b> Pošlete adresu uvnitř objektu <b>address</b>, se zemí jako kódem ISO v <b>country_code</b>, například <b>GB</b>. Viz [Vytváření koncových zákazníků přes API](/docs/creating-clients-with-the-api).
- <b>API odpovídá, že nemohu vytvářet ani měnit objednávky.</b> Token je pouze pro čtení. Vygenerujte token bez zaškrtnutého <b>Pouze pro čtení</b>.
- <b>API na chvíli odmítá moje požadavky.</b> Každý token může odeslat nejvýše 120 požadavků za minutu. Zpomalte svůj systém a zkuste to znovu po minutě.
- <b>API hlásí "This order has no products yet".</b> Před odesláním přidejte do objednávky alespoň jeden produkt.
- <b>API hlásí "Unable to find related portfolio item".</b> Přes API přidáváte produkt do objednávky pomocí jeho položky v <b>Moje produkty</b>, nikoli samotným produktem. Nejprve přidejte produkt do <b>Moje produkty</b> a použijte id této položky.
- <b>API hlásí, že jiná transakce se stejným produktem již existuje.</b> Produkt už v objednávce je. Změňte množství na tomto řádku, místo abyste jej přidávali znovu.
- <b>API hlásí, že objednávka "is already in the 'submitted' state and cannot be updated".</b> Odeslané objednávky nelze přes API měnit ani mazat. Pokud je třeba objednávku změnit, napište nám do chatu na našem webu.
- <b>Má objednávka přes API je zobrazena jako Nezaplaceno.</b> Váš zůstatek ani uložené karty ji nepokryly. Dobijte svůj zůstatek, otevřete objednávku a stiskněte <b>Platba … se zůstatkem</b> a zkontrolujte, zda je vaše uložená karta stále platná.
