---
title: Práce se seznamem Moje produkty
summary: Přečtěte si seznam Moje produkty svého kanálu, odešlete produkty do svého obchodu nebo je propojte s nabídkami, které již máte, udržujte zásoby aktuální a zjistěte, jak číst chyby při nahrávání.
date: 2026-09-25
source_date: 2026-09-25
tags: produkty, moje produkty, portfolio, nahrávání, párování, sku, zásoby, protokoly
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
<b>Moje produkty</b> je seznam našich produktů, které prodáváte v jednom kanálu. Každý kanál má svůj vlastní seznam. Odtud každý produkt odešlete do svého obchodu tlačítkem <b>Vytvořit nový produkt</b> nebo jej propojíte s nabídkou, kterou již máte, tlačítkem <b>Shoda</b>. Jakmile je produkt propojen, udržujeme jeho zásoby aktuální a záložka <b>Protokoly</b> ukazuje každé nahrání, spárování a aktualizaci zásob spolu s odpovědí vaší platformy.
</aside>

## Otevření seznamu Moje produkty

1. V nabídce otevřete <b>Kanály</b>. Každý kanál se pod ním zobrazí se svým logem.
2. Klikněte na kanál a poté na <b>Moje produkty</b>. Číslo vedle něj udává, kolik produktů je v seznamu.

Stránka má tři záložky: <b>Moje produkty</b>, <b>Moje balíčky</b> (viz [Vytváření balíčků](/docs/bundles)) a <b>Protokoly</b> (ikona hodin vpravo).

Pokud se zobrazí červené pole <b>Váš kanál ještě není připojen k platformě</b>, spojení s vaším obchodem je přerušeno. Dokud se znovu nepřipojíte, nelze nic nahrát a neodesílají se žádné zásoby. Postupujte podle návodu k připojení vaší platformy.

<!-- screenshot: My Products page of a Shopify channel with the tabs, the buttons at the top and a few rows -->

## Co ukazuje každý řádek

- **Produkt**: náš kód produktu (kliknutím otevřete produkt), název, <b>Zásoby</b>, <b>Hmotnost</b> (hmotnost produktu / hmotnost s obalem), <b>Dimenze</b>, naše <b>Cena</b> (to, co nám platíte) a <b>DMOC</b>. Pokud váš kanál zobrazuje ceny s DPH, uvidíte <b>Cena (včetně DPH)</b> a <b>DMOC (včetně DPH)</b> (ne u Shopify).
- **Stav**: u Shopify znamená zelený stisk ruky <b>Produkt propojený se službou Shopify</b> a červený <b>Nepřipojeno</b>. Na jiných platformách jsou tři zaškrtnutí: <b>Má platné ID produktu platformy</b>, <b>Existují na platformě</b> a <b>Stav platformy</b>. Tři zelená zaškrtnutí znamenají, že produkt je aktivní a propojený.
- **Zpráva**: zelené zaškrtnutí, když je vše v pořádku. Červená zpráva, když vaše platforma produkt odmítla (u Shopify se místo toho podívejte do záložky <b>Protokoly</b>). Kliknutím zobrazíte <b>Odpověď platformy ...</b> s úplným textem od vaší platformy a často i s tím, co dělat. Přeškrtnuté pole znamená <b>Tato produktová řada byla ukončena. Prosím, odstraňte tuto položku.</b> Přeškrtnutý dolar znamená <b>Tato produktová řada momentálně není v prodeji</b>.
- **Sloupec produktu vaší platformy** (například <b>Shopify product</b> nebo <b>eBay product</b>): do které nabídky ve vašem obchodě je tento produkt propojen, nebo tlačítka pro jeho propojení.

## Odeslání produktu do obchodu

U produktu, který ještě není propojen, máte dvě možnosti.

**Vytvořit novou nabídku.** Stiskněte <b>Vytvořit nový produkt</b>. Produkt ve vašem obchodě vytvoříme s naším názvem, popisem, obrázky, cenou, SKU a zásobami.

**Propojit s nabídkou, kterou již máte.** Použijte, když produkt už prodáváte a nechcete druhou kopii.
- Pokud jsme ve vašem obchodě našli nabídku se stejným SKU, zobrazí se na řádku. Stiskněte <b>Shoda s tímto produktem</b>.
- Chcete-li vybrat jinou, stiskněte <b>Vyberte si jiný produkt z vašeho obchodu</b>, nebo <b>Přiřaďte to k existujícímu produktu ve vašem obchodě</b>, když jsme nic nenašli. Prohledejte svůj obchod, vyberte položku a stiskněte <b>Propojit ... s vybranou položkou na vaší platformě</b>.
- Chcete-li změnit již propojený produkt, stiskněte <b>Změnit propojený záznam</b> (u Shopify: <b>Propojení s jiným produktem</b>).

## Práce s mnoha produkty najednou

Když některé produkty ještě nejsou propojeny, žlutý pruh hlásí <b>Máte ... produkty, které ještě nebyly synchronizovány</b>. Má dvě tlačítka:

- <b>Nahrát vše jako nové produkty</b>: vytvoří všechny ve vašem obchodě. Na eBay se nezobrazuje.
- <b>Přiřaďte vše k výchozímu produktu</b>: propojí každý produkt s nabídkou ve vašem obchodě se stejným SKU. Porovnáváme SKU ve vašem obchodě s SKU produktu v <b>Moje produkty</b> a s naším kódem produktu; na velikosti písmen nezáleží. Produkty, pro které žádná nabídka s takovým SKU neexistuje, zůstanou beze změny.

Chcete-li pracovat jen s některými produkty, zaškrtněte je v seznamu. Zobrazí se tato tlačítka:

- <b>Vytvořit nový (...)</b>: vytvoří zaškrtnuté produkty ve vašem obchodě.
- <b>Shoda (...)</b>: propojí zaškrtnuté produkty podle SKU.
- <b>Odpojit (...)</b> a <b>Odpojit a smazat (...)</b>: viz [Odebírání produktů](/docs/removing-products).
- <b>Upravit cenu (...)</b>: nastaví vaši prodejní cenu zaškrtnutých produktů na eBay, Shopify, WooCommerce a Wix, jako procento nebo částku nad DMOC nebo pod ním. Nezobrazuje se, když je váš kanál nastaven tak, aby si ponechal vlastní ceny.

Velké úlohy běží na pozadí. Okno s průběhem ukazuje, kolik je hotovo, a stránka se sama znovu načte.

<!-- screenshot: the yellow "products not synced yet" bar with Upload all as new product and Match all with default product -->

## Hledání produktů v seznamu

Použijte vyhledávací pole nebo filtrační tlačítka: <b>Pouze na prodej</b>, <b>Není na prodej</b>, <b>Ukončeno</b> a <b>Není skladem</b>. U Shopify jsou filtry v nabídce <b>Filter</b>: <b>Pouze na prodej</b>, <b>Není na prodej</b>, <b>Ukončeno</b>, <b>Připojeno k Shopify</b> a <b>Nepřipojeno</b>. Filtr nedostupných produktů u Shopify neexistuje.

## Zásoby

Zásoby odesíláme jen u produktů, které jsou propojeny (zelený stav). Nemusíte nic dělat: když se změní naše zásoby, aktualizujeme váš obchod.

Chcete-li zásoby odeslat hned, stiskněte nahoře na stránce <b>Aktualizovat skladové zásoby</b>. Odešle aktuální zásoby produktů tohoto kanálu. Pokud zatím není propojen žádný z vašich produktů, zobrazí se <b>Nic k aktualizaci</b>. Tlačítko je u kanálů Shopify, WooCommerce, eBay, TikTok Shop a Wix, nikoli u kanálů Allegro nebo manuálních.

Zásoby můžete omezit nebo skrýt v nastavení kanálu. Viz [Proč se produkt v mém obchodě zobrazuje jako nedostupný](/docs/out-of-stock-in-my-store).

## Další tlačítka

- <b>Přidat produkty</b>, tlačítko nahrávání a <b>Klonovat portfolio z kanálu</b>: přidávají produkty. Viz [Vyhledání a přidání produktů](/docs/sourcing-products).
- <b>CSV</b>, <b>⋮</b> (<b>Další možnosti exportu</b>) a <b>Obrázky</b>: stáhnou údaje o vašich produktech a fotografie. Viz [Export údajů o produktech a obrázků](/docs/exporting-product-data).
- <b>Publikovat ... konceptů</b> (pouze eBay): zveřejní nabídky, které byly na eBay nahrány jako koncepty.
- <b>Aktualizovat všechny dimenze</b> (pouze Shopify): odešle naše aktuální rozměry do všech vašich produktů na Shopify.

## Záložka Protokoly

Záložka <b>Protokoly</b> uvádí každé nahrání, spárování a aktualizaci zásob tohoto kanálu: <b>Kód produktu</b>, <b>Typ</b> (<b>upload</b>, <b>match</b> nebo <b>update-stock</b>), <b>Platforma</b>, <b>Stav</b> (<b>Hotovo</b>, <b>Probíhá</b> nebo <b>Nepodařilo se</b>), <b>Odpověď</b> od vaší platformy a <b>Datum</b>. Když produkt nebo jeho zásoby nedorazily, podívejte se nejdříve sem.

## Když se něco pokazí

Červená zpráva na řádku a <b>Odpověď</b> v <b>Protokoly</b> je odpověď vaší platformy. Nejběžnější z nich:

- **Throttled / too many calls / request timeout / internal error.** Vaše platforma nás požádala o zpomalení nebo včas neodpověděla. S produktem není nic špatně. Zkuste to znovu za několik minut.
- **The store answered with a web page instead of data, or returned 503, timed out or an empty reply** (WooCommerce). Váš web je nedostupný, je v režimu údržby, nebo nás blokuje jeho bezpečnostní plugin či hosting. Zkontrolujte, zda je váš web online. Požádejte svůj hosting, aby naše připojení povolil, a zkuste to znovu.
- **A product with this SKU already exists in your store / Invalid or duplicated SKU / already present in the lookup table** (WooCommerce). Produkt s tímto SKU už máte. Použijte <b>Shoda</b> místo <b>Vytvořit nový produkt</b>. Pokud je starý produkt v koši WooCommerce, nejprve koš vyprázdněte.
- **Invalid or duplicated GTIN** (WooCommerce). Jiný produkt ve vašem obchodě již tento čárový kód používá. Odeberte čárový kód z druhého produktu ve WooCommerce, nebo se spárujte s ním.
- **Cannot list more products: your Shop probation tier allows at most 100 total product listings** (TikTok). Toto je limit TikToku pro nové obchody, nikoli problém produktu. Odeberte nabídky, které nepotřebujete, nebo požádejte TikTok o zvýšení vaší úrovně.
- **product_weight received 0 / weight cannot be zero** (TikTok). TikTok vyžaduje hmotnost. Hmotnost našeho produktu sami změnit nemůžete: napište nám do chatu na našem webu a uveďte kód produktu.
- **Image must be at least 300:300** (TikTok). Jeden z našich obrázků je pro TikTok příliš malý. Napište nám do chatu na našem webu a uveďte kód produktu.
- **Price out of range / incorrect price** (TikTok). TikTok určuje cenové rozpětí, které může váš obchod používat. Zkontrolujte rozpětí v TikTok Shop Seller Center. Pokud je cena, kterou posíláme, mimo něj, napište nám do chatu na našem webu a uveďte kód produktu.
- **Category qualification / category is restricted** (TikTok). Požádejte o kategorii v Qualification Center v TikTok Shop Seller Center a poté nahrajte znovu.
- **Requires an active seller account** (TikTok) nebo **create a seller account** (eBay). Nejprve dokončete svůj prodejní účet na platformě.
- **The listing would cause you to exceed the amount you can list this month** (eBay). Dosáhli jste prodejního limitu na eBay. Požádejte eBay o jeho zvýšení, nebo počkejte do příštího měsíce.
- **Invalid data in the associated fulfilment policy** (eBay). Vaše zásady dopravy (fulfilment) na eBay mají problém. Opravte je na eBay a poté zkontrolujte zásady zvolené v nastavení vašeho kanálu.
- **Item specific Type / Brand missing, or custom values for Size no longer supported** (eBay). eBay pro danou kategorii chce další údaje. Viz [Správa produktů na eBay](/docs/managing-products-on-ebay).
- **Not allowed to revise an ended item** (eBay). Nabídka na eBay skončila. Produkt odpojte a vytvořte jej znovu.
- **Overseas Warehouse Block Policy** (eBay). Pokud je váš účet registrován v některých zemích, nahoře se zobrazí červené <b>Důležité upozornění</b>. eBay může blokovat nabídky skladované v zámoří. Požádejte o schválení podporu eBay.
- **This product line has been discontinued.** Už jej neprodáváme. Odeberte jej ze svého seznamu i ze svého obchodu.
