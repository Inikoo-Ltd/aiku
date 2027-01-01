---
title: Proč se produkt v mém obchodě zobrazuje jako nedostupný
summary: Zjistěte, proč váš obchod zobrazuje produkt jako nedostupný, ačkoli je u nás skladem, a opravte to na Shopify, WooCommerce, eBay, TikTok Shop a Wix.
date: 2026-09-25
source_date: 2026-09-25
tags: zásoby, nedostupné, inventář, shopify, wix, woocommerce, ebay, tiktok, lokace
category: troubleshooting
shops: awd, dssk, dse
---

<aside class="tldr">
Zásoby do vašeho obchodu posíláme jen u produktů, které jsou v <b>Moje produkty</b> <b>propojeny</b>, a to jen dokud je váš kanál připojen. Obvyklé důvody, proč se zobrazí „není skladem“: produkt není propojen, u nás skutečně není skladem nebo není v prodeji, nastavení vašeho kanálu skrývá nízké zásoby, nebo (na Shopify) jsou zásoby na jiné lokaci. Zkontrolujte je v pořadí níže a poté stiskněte <b>Aktualizovat skladové zásoby</b>.
</aside>

## Jak se zásoby dostávají do vašeho obchodu

- Zásoby posíláme jen u produktů, které jsou propojeny s nabídkou ve vašem obchodě: zeleně ve sloupci <b>Stav</b> seznamu <b>Moje produkty</b>.
- Když se změní naše zásoby, váš obchod aktualizujeme sami. Nemusíte nic dělat.
- U produktů, které nejsou v prodeji nebo jsou ukončené, posíláme 0, i když zbývají nějaké kusy.
- Nastavení vašeho kanálu může číslo, které posíláme, snížit. Viz krok 4.

## Zkontrolujte postupně

### 1. Je kanál připojen?

V nabídce otevřete <b>Kanály</b>, klikněte na svůj kanál a otevřete <b>Moje produkty</b>. Pokud červené pole hlásí <b>Váš kanál ještě není připojen k platformě</b>, nemůžeme nic poslat. Nejprve kanál znovu připojte. Na Shopify se ujistěte, že jste ve Shopify stiskli <b>Install</b> a dokončili tak připojení.

### 2. Je produkt propojen?

Najděte produkt v <b>Moje produkty</b>. Na Shopify musí být stav zelený stisk ruky (<b>Produkt propojený se službou Shopify</b>). Na jiných platformách musí být všechna tři zaškrtnutí zelená.

Pokud je červený, nabídka ve vašem obchodě není z našeho pohledu naše, takže její zásoby nikdy neaktualizujeme. To se často stává, když jste produkt vytvořili sami nebo jej importovali z jiné aplikace. Propojte jej tlačítkem <b>Shoda s tímto produktem</b>, nebo spárujte vše najednou tlačítkem <b>Přiřaďte vše k výchozímu produktu</b>. Viz [Práce se seznamem Moje produkty](/docs/my-products).

### 3. Je u nás skladem?

Podívejte se na <b>Zásoby</b> (na Shopify <b>Sklad</b>) na řádku. Kromě Shopify můžete použít filtr <b>Není skladem</b> a zobrazit všechny produkty bez zásob. Přeškrtnutý dolar znamená <b>Tato produktová řada momentálně není v prodeji</b> a přeškrtnuté pole znamená, že je ukončen. Ve všech těchto případech váš obchod právem zobrazuje „není skladem“.

Chcete-li být upozorněni, až se produkt vrátí, použijte tlačítko obálky u produktu na našem webu. Vaše upomínky najdete v nabídce pod <b>Připomenutí dostupnosti</b>.

### 4. Zkontrolujte nastavení zásob kanálu

Na stránce kanálu stiskněte <b>Správa prodejního kanálu</b> (nebo <b>Upravit</b>). V části <b>Správa zásob</b>:

- <b>Aktualizace zásob</b>: když je vypnuto, přestaneme zásoby aktualizovat automaticky. Nechte zapnuto.
- <b>Práh zásob</b>: když naše zásoby klesnou na toto číslo nebo níže, pošleme 0. Například při prahu 10 se produkt s 8 kusy zobrazí jako nedostupný. Nechte prázdné, aby se posílaly skutečné zásoby.
- <b>Maximální množství k inzerci</b>: nejvíce, co zobrazíme, i když máme víc. Nechte prázdné pro žádné omezení.

<!-- screenshot: Manage Stock section of the channel settings with Stock Update, Max Quantity To Advertise and Stock Threshold -->

### 5. Odešlete zásoby hned

V <b>Moje produkty</b> stiskněte <b>Aktualizovat skladové zásoby</b> (Shopify, WooCommerce, eBay, TikTok Shop a Wix). Zobrazí se <b>Aktualizace zásob byla zahájena</b>. Může to trvat několik minut. Poté otevřete záložku <b>Protokoly</b>: řádky typu <b>update-stock</b> ukazují <b>Hotovo</b> nebo <b>Nepodařilo se</b> spolu s odpovědí vaší platformy.

Pokud se zobrazí <b>Nic k aktualizaci</b>, žádný z vašich produktů zatím není propojen. Vraťte se ke kroku 2.

## Shopify

Na Shopify jsou naše zásoby na naší vlastní lokaci pro vychystávání, pojmenované <b>aiku-</b> následované kódem našeho obchodu a kódem vašeho kanálu v závorce, například <b>aiku-awd (my-store)</b>.

1. Ve Shopify otevřete <b>Produkty</b> a produkt, který se zobrazuje jako nedostupný.
2. V části <b>Zásoby</b> zkontrolujte, že je naše lokace uvedena a má zásoby.
3. Pokud jsou zásoby na jiné lokaci (například na adrese vašeho obchodu) s hodnotou 0, je to číslo, které Shopify pro tuto lokaci zobrazuje. Naše zásoby jsou vždy jen na naší lokaci.

Pokud Shopify odpoví, že produkt není na naší lokaci skladem, přidáme jej na naši lokaci sami, aby další aktualizace zásob mohla projít. Pokud záložka <b>Protokoly</b> uvádí <b>No variant on Shopify matches this sku</b>, SKU varianty na Shopify není náš kód produktu. Změňte SKU ve Shopify na náš kód, nebo produkt znovu propojte pomocí <b>Propojení s jiným produktem</b>.

## Wix

Zásoby neposíláme u produktu Wix, který není propojen. Pokud Wix hlásí, že všechny vaše produkty nejsou skladem, byly produkty nejspíše přidány přímo ve Wix nebo nebyly spárovány. V <b>Moje produkty</b> použijte <b>Přiřaďte vše k výchozímu produktu</b> a propojte je podle SKU, nebo <b>Vytvořit nový produkt</b>, abychom je vytvořili my. Poté stiskněte <b>Aktualizovat skladové zásoby</b>.

## eBay

Když pošleme 0, eBay zobrazí nabídku jako nedostupnou. Pokud váš účet na eBay nepoužívá možnost nedostupnosti, může eBay nabídku místo toho ukončit. Zapněte tuto možnost v prodejních předvolbách eBay, aby nabídky zůstaly a vrátily se, až budeme mít zásoby.

## WooCommerce a TikTok Shop

Zkontrolujte záložku <b>Protokoly</b>. U WooCommerce znamená aktualizace zásob se stavem <b>Nepodařilo se</b> s hlášením „503“, „timed out“ nebo „The store answered with a web page instead of data“, že nás váš web nepustil dovnitř. Zkontrolujte, zda je váš web online a zda nás neblokuje váš hosting nebo bezpečnostní plugin, a poté znovu stiskněte <b>Aktualizovat skladové zásoby</b>.

## Když se něco pokazí

- **„Aktualizace zásob selhala. Tento kanál není připojen k platformě, takže nelze aktualizovat skladové zásoby.“** Znovu připojte kanál a zkuste to znovu.
- **„Nic k aktualizaci“.** Žádný z vašich produktů není propojen. Nejprve je propojte (krok 2).
- **Zásoby jsou v Moje produkty správně, ale v mém obchodě špatně, a Protokoly ukazují Hotovo.** Váš obchod může přičítat zásoby ze svých vlastních lokací nebo aplikací. Zkontrolujte, že zásoby tohoto produktu nemění žádná jiná aplikace ani lokace.
- **Produkt je zase skladem, ale můj obchod stále ukazuje 0.** Stiskněte <b>Aktualizovat skladové zásoby</b> a zkontrolujte záložku <b>Protokoly</b>. Pokud aktualizace ukazuje <b>Nepodařilo se</b>, zpráva tam uvádí důvod.
