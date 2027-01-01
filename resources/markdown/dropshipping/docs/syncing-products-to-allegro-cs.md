---
title: Přidávání a synchronizace produktů na Allegro
summary: Přidejte naše produkty do svého kanálu Allegro, vytvořte je jako nabídky na Allegro nebo je propojte s nabídkami, které již máte, a porozumějte zprávám, které Allegro posílá zpět.
date: 2026-09-25
source_date: 2026-09-25
tags: allegro, produkty, nabídky, nahrávání, párování, cena, měna
category: products
series: allegro
order: 2
shops: dssk, dse
---

<aside class="tldr">
Otevřete svůj kanál Allegro, přejděte do <b>Moje produkty</b> a stiskněte <b>Přidat produkty</b>. Vyberte produkty a stiskněte <b>Přidat</b>. Poté stiskněte <b>Nahrát vše jako nové produkty</b>, abyste je vytvořili jako nabídky na Allegro, nebo <b>Přiřaďte vše k výchozímu produktu</b>, abyste je propojili s nabídkami, které již máte. Produkt se třemi zelenými zaškrtnutími je na Allegro aktivní. Pokud nahrávání selže, najeďte myší na červenou zprávu na jeho řádku a zjistíte proč.
</aside>

## Než začnete

Váš kanál Allegro musí mít na svém dashboardu tři zelená zaškrtnutí a váš účet Allegro potřebuje reklamační podmínky (<b>Warunki reklamacji</b>). Viz návod k připojení účtu Allegro.

## Přidání produktů do Moje produkty

1. V nabídce otevřete svůj kanál Allegro a přejděte do <b>Moje produkty</b>.
2. Pokud je seznam prázdný, stiskněte uprostřed stránky <b>Přidat produkt</b>. Jinak stiskněte vpravo nahoře <b>Přidat produkty</b>. Otevře se okno s naším katalogem.
3. Hledejte podle názvu nebo kódu produktu, nebo procházejte podle <b>Kategorie</b>, <b>Podkategorie</b> nebo <b>Řada</b>.
4. Zaškrtněte produkty, které chcete. Tlačítko vpravo nahoře ukazuje, kolik jste jich vybrali, například <b>Přidat 5</b>. Stiskněte je.

<!-- screenshot: the Add products window with some products ticked and the Add button -->

Produkty jsou nyní v <b>Moje produkty</b>, ale na Allegro ještě nejsou. Žlutá zpráva hlásí <b>Máte ... produkty, které ještě nebyly synchronizovány</b>.

## Vytvoření nabídek na Allegro

- Chcete-li vytvořit všechny, stiskněte ve žluté zprávě <b>Nahrát vše jako nové produkty</b>. Okno zobrazí <b>Nahrávání portfolií...</b> a počítá produkty. Když uvádí <b>Nahrávání dokončeno!</b>, stránka se sama znovu načte. Pokud ne, stránku obnovte.
- Chcete-li vytvořit jen některé, zaškrtněte je v seznamu a stiskněte <b>Vytvořit nový (N)</b>, kde N je počet zaškrtnutých.
- Chcete-li vytvořit jeden, stiskněte na jeho řádku <b>Vytvořit nový produkt</b>.

<!-- screenshot: My Products with the yellow "products not synced yet" message and the Upload all as new product button -->

U každého produktu:

- Vyhledáme produkt v katalogu Allegro podle jeho čárového kódu a zjistíme jeho kategorii. Pokud Allegro čárový kód nezná, navrhne kategorii podle názvu podkategorie produktu.
- Navrhneme produkt do katalogu Allegro, nebo použijeme produkt z katalogu, který Allegro již má.
- Vytvoříme nabídku <b>Buy Now</b> a ihned ji zveřejníme jako aktivní.
- Použijeme ceník dopravy <b>AW-EU-</b> a zásady vrácení, které jsme vytvořili při vašem připojení.

Co nabídka obsahuje:

- Název zkrácený na 75 znaků. Allegro delší názvy nepřijímá.
- Váš popis. Allegro přijímá jen prostý text, tučný text a odstavce, takže ostatní formátování odstraňujeme. Zalomení řádků se změní na mezery.
- Text se odesílá v angličtině. Allegro jej pro kupující překládá do svých jazyků.
- Vaši cenu, přepočtenou na měnu vašeho trhu Allegro: PLN pro Polsko, CZK pro Českou republiku, EUR pro Slovensko a HUF pro Maďarsko. Používáme aktuální směnný kurz z měny vašeho dropshippingového účtu. Ceny v HUF se zaokrouhlují nahoru na dalších 5 HUF, protože Allegro Maďarsko přijímá jen takové.
- Naše zásoby, omezené hodnotou <b>Maximální množství k inzerci</b>, pokud jste ji nastavili v <b>Správa prodejního kanálu</b>, <b>Správa zásob</b>.
- Dobu expedice 24 hodin.

## Propojení nabídek, které již na Allegro máte

Pokud je produkt na Allegro už jako vaše vlastní nabídka, propojte jej místo vytvoření druhé nabídky. Propojení vaši nabídku na Allegro nemění.

- <b>Přiřaďte vše k výchozímu produktu</b> ve žluté zprávě propojí každý produkt, jehož externí ID (<b>sygnatura</b>) na Allegro je stejné jako náš kód produktu. Produkty bez shody zůstanou beze změny. Propojování běží na pozadí, takže po chvíli stránku obnovte.
- Chcete-li propojit jen některé produkty, zaškrtněte je a stiskněte <b>Shoda (N)</b>.
- U jednoho produktu stiskněte na jeho řádku <b>Přiřaďte to k existujícímu produktu ve vašem obchodě</b>, vyberte nabídku a stiskněte <b>Propojit ... s vybranou položkou na vaší platformě</b>.

Abyste mohli spárovat, vložte nejprve náš kód produktu do pole externího ID své nabídky na Allegro.

## Zkontrolujte, že je produkt aktivní

Každý řádek má ve sloupci <b>Stav</b> tři malá zaškrtnutí: <b>Má platné ID produktu platformy</b>, <b>Existují na platformě</b> a <b>Stav platformy</b>. Tři zelená zaškrtnutí znamenají, že nabídka je na Allegro a je propojena. Zelený kroužek vedle nich znamená, že poslední nahrávání proběhlo v pořádku.

Své nabídky na Allegro uvidíte, když se přihlásíte do <b>Moje Allegro</b> a otevřete seznam nabídek.

## Změna nebo odebrání produktů

- Název, popis ani cenu nabídky na Allegro nemůžete upravit z <b>Moje produkty</b> a nabídku po vytvoření nikdy neměníme. Změňte je na Allegro.
- <b>Odpojit (N)</b> přestane zaškrtnuté produkty propojovat s jejich nabídkami. Nabídky na Allegro zůstanou.
- <b>Odpojit a smazat (N)</b>, nebo koš na řádku, odebere produkt z <b>Moje produkty</b>. Na Allegro nic nemažeme: nabídka tam zůstane. Pokud ji už nechcete prodávat, ukončete ji na Allegro.

## Když se něco pokazí

Najeďte myší na červenou zprávu na řádku a přečtěte si, co Allegro odpovědělo. Nejčastější zprávy:

<b>You do not have any Complaints Terms.</b>
Vytvořte reklamační podmínky (<b>Warunki reklamacji</b>) v prodejním nastavení Allegro. Poté nahrajte znovu.

<b>The user with an inactive or unverified account cannot create new product proposals.</b>
Allegro ještě nedokončilo kontrolu vašeho účtu. Dokončete ověření na Allegro a poté nahrajte znovu.

<b>No shipping price list set.</b>
Ve vašem účtu Allegro chybí ceník dopravy <b>AW-EU-</b>. Připojte stejný účet Allegro znovu přes <b>Vytvořit kanály</b>: ceník vytvoříme znovu. Pokud zpráva zůstane, napište nám do chatu na našem webu.

<b>You cannot create a product without providing correct values for all the required parameters: [...]</b> nebo <b>Missing mandatory parameters: ...</b>
Kategorie, kterou Allegro zvolilo, potřebuje údaje, které u tohoto produktu nemáme, například délku nebo čárový kód (EAN). Vyberte jiný produkt, nebo vytvořte nabídku sami na Allegro a propojte ji tlačítkem <b>Shoda</b>.

<b>Allegro has no matching category for "..."</b>
Allegro nemohlo pro produkt najít kategorii. Vytvořte nabídku sami na Allegro a propojte ji tlačítkem <b>Shoda</b>, nebo vyberte jiný produkt.

<b>Unable to get the ... exchange rate.</b>
V tu chvíli jsme nemohli přepočítat cenu na měnu vašeho Allegro. Zkuste nahrávání později znovu.

<b>Chybí tlačítko „Nahrát vše jako nové produkty“</b>
Tlačítko a <b>Přidat produkty</b> se na krátkou dobu skryjí poté, co váš účet Allegro neodpověděl. Po chvíli stránku obnovte. Pokud stále chybí, zkontrolujte, že dashboard kanálu má stále tři zelená zaškrtnutí. Pokud ne, stiskněte <b>Znovu se připojte</b>.
