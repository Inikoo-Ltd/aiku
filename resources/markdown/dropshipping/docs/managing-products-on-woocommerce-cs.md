---
title: Správa produktů ve WooCommerce
summary: Přidejte naše produkty do kanálu WooCommerce, vytvořte je ve svém obchodě nebo je propojte s produkty, které už prodáváte, udržujte zásoby aktuální a opravujte chyby při nahrávání.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, produkty, nahrávání, přiřazení, sku, zásoby
category: products
series: woocommerce
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Otevřete svůj kanál WooCommerce a přejděte do <b>Moje produkty</b>. Stiskněte <b>Přidat produkty</b> a vyberte produkty, které chcete prodávat. Poté každý z nich odešlete do svého obchodu: <b>Vytvořit nový produkt</b> vytvoří ve WooCommerce nový produkt a <b>Shoda s tímto produktem</b> ho propojí s produktem, který už ve svém obchodě máte. Zelené zatržítko znamená, že je produkt aktivní a udržujeme jeho zásoby aktuální.
</aside>

## Otevření seznamu produktů

1. V menu otevřete <b>Kanály</b> a klikněte na název svého obchodu WooCommerce.
2. V přehledu kanálu stiskněte <b>Zobrazit vše</b> pod položkou <b>Produkty</b>. Otevře se stránka <b>Moje produkty</b>.

Pokud stránka zobrazuje <b>Váš kanál ještě není připojen k platformě</b>, nejprve opravte připojení. Viz [Připojení obchodu WooCommerce](connecting-woocommerce).

## Přidání produktů do seznamu

1. Stiskněte <b>Přidat produkty</b>. Otevře se okno <b>Vyberte produkty, které chcete přidat do obchodu</b>.
2. Hledejte podle názvu nebo kódu. Místo jednotlivých produktů můžete také vybrat celou <b>Kategorie</b>, <b>Podkategorie</b> nebo <b>Řada</b>.
3. Zaškrtněte produkty, které chcete. Stiskněte <b>Přidat</b>. Tlačítko ukazuje, kolik jste jich vybrali.

Produkty jsou nyní ve vašem seznamu, ale ve vašem obchodě WooCommerce ještě nejsou. Nejprve je musíte vytvořit nebo přiřadit.

Mnoho produktů můžete také přidat najednou z tabulky tlačítkem pro nahrání vedle <b>Přidat produkty</b> (<b>Import ze souboru xlsx</b>). Pokud máte produkty v jiném kanálu, tlačítko <b>⋮</b> umožňuje <b>Klonovat portfolio z kanálu</b>.

<!-- screenshot: okno Select products to be added to shop s několika zaškrtnutými produkty a tlačítkem Add -->

## Odeslání produktů do obchodu

Každý produkt má sloupec <b>Woo Commerce product</b>. Co tam uvidíte, závisí na produktu:

- <b>Vytvořit nový produkt</b>: vytvoří ve vašem obchodě WooCommerce nový produkt s názvem, popisem a cenou z vašeho seznamu produktů a s našimi obrázky, SKU, čárovým kódem, hmotností, rozměry a zásobami.
- <b>Shoda s tímto produktem</b>: našli jsme ve vašem obchodě produkt se stejným SKU nebo podobným názvem. Zkontrolujte, že je to ten správný, a stisknutím obě položky propojte. Použijte to, když produkt už prodáváte a nechcete druhou kopii.
- <b>Vyberte si jiný produkt z vašeho obchodu</b> (když jsme našli možnou shodu) nebo <b>Přiřaďte to k existujícímu produktu ve vašem obchodě</b> (když jsme nenašli nic): otevře seznam produktů ve vašem obchodě. Vyhledejte produkt, vyberte ho a stiskněte <b>Propojit ... s vybranou položkou na vaší platformě</b>.

Když to vyjde, produkt zobrazí zelené zatržítko a název vašeho produktu ve WooCommerce. Od té chvíle udržujeme jeho zásoby aktuální. Chcete-li ho později propojit s jiným produktem ve WooCommerce, stiskněte <b>Změnit propojený záznam</b>.

Když produkt přiřadíte, pouze ho propojíme a aktualizujeme jeho zásoby. Název, popis, cenu ani obrázky, které už ve WooCommerce máte, neměníme.

<!-- screenshot: řádky My Products s Create new product, Match with this product a zeleným zatržítkem u propojeného produktu -->

### Mnoho produktů najednou

- V seznamu zaškrtněte několik produktů. Nad seznamem se objeví tlačítka: <b>Vytvořit nový</b> je odešle všechny jako nové produkty, <b>Shoda</b> je propojí s produkty ve vašem obchodě se stejným SKU.
- Pokud některé produkty ve vašem obchodě ještě nejsou, uvidíte <b>Máte ... produkty, které ještě nebyly synchronizovány</b>. Stisknutím <b>Nahrát vše jako nové produkty</b> je vytvoříte všechny, nebo stisknutím <b>Přiřaďte vše k výchozímu produktu</b> propojíte každý produkt, který má ve vašem obchodě stejné SKU.

Velká nahrávání běží na pozadí a zobrazují okno s průběhem. Během nich můžete dál pracovat.

Přiřazení hledá ve vašem obchodě naše SKU nebo náš kód produktu. Na velkých a malých písmenech nezáleží. Pokud se vaše SKU liší od našich, použijte <b>Přiřaďte to k existujícímu produktu ve vašem obchodě</b> a produkt vyberte sami.

## Co odesíláme do WooCommerce

- Název, popis a cenu z vašeho seznamu produktů.
- Naše obrázky, SKU a čárový kód (jako GTIN, UPC, EAN nebo ISBN).
- Hmotnost v jednotce, kterou váš obchod používá, a rozměry, pokud je máme.
- Zemi původu a složení jako atributy produktu a odkazy na dokumenty k produktu v popisu.
- Zásoby, které můžete prodat. Produkty, které jsou na prodej, se zveřejní. Produkty, které jsou vyprodané, brzy dostupné nebo ještě nepřipravené, se uloží jako koncepty.

Kategorii za vás nevybíráme. Nové produkty přicházejí bez kategorie, takže si ve WooCommerce přidejte vlastní kategorie.

## Zásoby a ceny

Změny zásob posíláme do vašeho obchodu automaticky. Stisknutím <b>Aktualizovat skladové zásoby</b> nahoře v části <b>Moje produkty</b> hned odešlete aktuální zásoby všech svých produktů do tohoto kanálu.

V části <b>Správa prodejního kanálu</b> můžete změnit, jak se zásoby zobrazují:

- <b>Aktualizace zásob</b>: zapněte nebo vypněte automatické aktualizace zásob.
- <b>Maximální množství k inzerci</b>: nejvyšší počet zásob, který ve vašem obchodě zobrazujeme, i když máme víc.
- <b>Práh zásob</b>: když naše zásoby klesnou na toto číslo, produkt se ve vašem obchodě zobrazí jako vyprodaný.

Vaše <b>Cenová politika</b> v části <b>Správa prodejního kanálu</b> určuje cenu produktů, které přidáte od nynějška. Nemění produkty, které už jsou ve vašem seznamu. Chcete-li změnit jejich ceny, zaškrtněte je a stiskněte <b>Upravit cenu</b>.

## Odebrání produktů

Produkt lze odebrat třemi způsoby. Vybírejte pečlivě, protože tlačítko s lebkou produkt také smaže z vašeho obchodu WooCommerce.

- Tlačítko s lebkou na řádku produktu požádá o potvrzení, poté produkt odebere z vašeho seznamu a pokud je propojen, trvale ho smaže z vašeho obchodu WooCommerce. Nejde do koše WooCommerce.
- <b>Odpojit a smazat</b> (po zaškrtnutí produktů) odebere zaškrtnuté produkty z vašeho seznamu a propojené také smaže z vašeho obchodu WooCommerce. Chcete-li produkt ve svém obchodě WooCommerce ponechat, nepoužívejte ho: produkty, které nejsou propojeny, ve vašem obchodě zůstanou.
- <b>Odpojit</b> (po zaškrtnutí produktů) ponechá produkty ve vašem seznamu i ve WooCommerce, ale přeruší propojení. Přestaneme aktualizovat jejich zásoby. Později je můžete znovu přiřadit.

Pokud propojený produkt smažete ve WooCommerce sami, odebereme ho i z vašeho seznamu.

Produkty, které už neprodáváme, zobrazují červenou značku. <b>Tato produktová řada byla ukončena. Prosím, odstraňte tuto položku.</b> znamená, že byste ho měli odebrat ze svého obchodu. <b>Tato produktová řada momentálně není v prodeji</b> znamená, že ho momentálně nelze nahrát.

## Kontrola, co se stalo

Otevřete kartu <b>Protokoly</b> (ikona hodin vpravo vedle karet), kde uvidíte každé nahrávání, zda se podařilo, a zprávu, kterou nám váš obchod vrátil.

Sloupec <b>Stav</b> zobrazuje u každého produktu tři zatržítka: <b>Má platné ID produktu platformy</b>, <b>Existují na platformě</b> a <b>Stav platformy</b>. Tři zelená zatržítka znamenají, že je produkt propojen a aktivní.

## Když se něco pokazí

Pokud nahrávání selže, řádek produktu zobrazí zprávu z vašeho obchodu a krátkou radu. Nejčastější:

- <b>Obchod odpověděl webovou stránkou místo dat</b>, chyba 503, vypršení časového limitu nebo prázdná odpověď: váš web je nedostupný, příliš pomalý, v režimu údržby nebo nás blokuje. Je to nejčastější problém při nahrávání. Zkontrolujte, že se váš web otevírá v prohlížeči, požádejte svého poskytovatele hostingu, aby povolil naše servery, a poté nahrávejte znovu.
- <b>Produkt s tímto SKU už ve vašem obchodě existuje</b>, <b>Invalid or duplicated SKU</b> nebo <b>product with SKU ... already present in the lookup table</b>: váš obchod už produkt s tímto SKU má. Když stisknete <b>Vytvořit nový produkt</b>, pokusíme se tento produkt propojit sami. Pokud se zpráva stále zobrazuje, přiřaďte produkt ručně pomocí <b>Přiřaďte to k existujícímu produktu ve vašem obchodě</b>. Pokud produkt ve svém obchodě nemůžete najít, podívejte se do koše WooCommerce: smazaný produkt drží SKU, dokud ho trvale nesmažete.
- <b>Invalid or duplicated GTIN</b>: jiný produkt ve vašem obchodě už má stejný čárový kód (GTIN, UPC, EAN nebo ISBN). Přiřaďte se k tomuto produktu, nebo odeberte čárový kód z druhého produktu ve WooCommerce a poté nahrávejte znovu.
- <b>Váš obchod nemohl uložit obrázky produktu</b>: do složky pro nahrávání WordPressu nelze zapisovat. Požádejte svého poskytovatele hostingu o opravu oprávnění složky a poté nahrávejte znovu.
- <b>Účet připojený k vašemu obchodu nemá oprávnění vytvářet produkty</b> (nebo je upravovat či číst): klíče nemají oprávnění <b>Read/Write</b>. Znovu připojte kanál účtem administrátora.
- <b>Váš obchod odmítl přihlašovací údaje</b>: klíče byly ve WooCommerce smazány nebo změněny. Stiskněte <b>Zkuste se znovu připojit</b> na stránce kanálu.
- <b>Tento produkt už ve vašem obchodě neexistuje</b>: produkt byl ve WooCommerce smazán. Vytvořte ho znovu nebo ho přiřaďte k jinému produktu.
- Tlačítko <b>Přidat produkty</b> chybí: váš obchod při našem posledním pokusu neodpověděl, takže jsme kanál pozastavili. Zkontrolujte, že je váš web online. Tlačítko se vrátí, jakmile se k vašemu obchodu opět dostaneme.

Problémy na vašem vlastním webu, například že je nedostupný, pomalý nebo nás blokuje, a pravidla produktů, která nastavíte ve WooCommerce, může vyřešit jen vy nebo váš poskytovatel hostingu.
