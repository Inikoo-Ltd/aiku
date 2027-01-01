---
title: Správa produktov na WooCommerce
summary: Pridajte naše produkty do svojho kanála WooCommerce, vytvorte ich vo svojom obchode alebo ich prepojte s produktmi, ktoré už predávate, udržiavajte zásoby aktuálne a opravte chyby pri nahrávaní.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, produkty, nahrávanie, párovanie, sku, zásoby
category: products
series: woocommerce
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Otvorte svoj kanál WooCommerce a prejdite do <b>Moje produkty</b>. Stlačte <b>Pridať produkty</b> a vyberte produkty, ktoré chcete predávať. Potom každý pošlite do svojho obchodu: <b>Vytvoriť nový produkt</b> vytvorí nový produkt vo WooCommerce a <b>Spárovať s týmto produktom</b> ho prepojí s produktom, ktorý už vo svojom obchode máte. Zelené zaškrtnutie znamená, že produkt je aktívny a udržiavame jeho zásoby aktuálne.
</aside>

## Otvorenie zoznamu produktov

1. V menu otvorte <b>Kanály</b> a kliknite na názov svojho obchodu WooCommerce.
2. Na dashboarde kanála stlačte <b>Zobraziť všetko</b> pod <b>Produkty</b>. Otvorí sa stránka <b>Moje produkty</b>.

Ak stránka zobrazuje <b>Váš kanál ešte nie je pripojený k platforme</b>, najprv opravte pripojenie. Pozrite si [Pripojenie vášho obchodu WooCommerce](connecting-woocommerce).

## Pridanie produktov do vášho zoznamu

1. Stlačte <b>Pridať produkty</b>. Otvorí sa okno <b>Vyberte produkty, ktoré chcete pridať do obchodu</b>.
2. Hľadajte podľa názvu alebo kódu. Namiesto jednotlivých produktov môžete vybrať aj celé <b>Oddelenie</b>, <b>Pododdelenie</b> alebo <b>Rodinu</b>.
3. Začiarknite produkty, ktoré chcete. Stlačte <b>Pridať</b>. Tlačidlo ukazuje, koľko ste ich vybrali.

Produkty sú teraz vo vašom zozname, ale vo vašom obchode WooCommerce ešte nie sú. Najprv ich musíte vytvoriť alebo spárovať.

Veľa produktov môžete pridať naraz aj z tabuľky tlačidlom nahrávania vedľa <b>Pridať produkty</b> (<b>Importovať zo súboru xlsx</b>). Ak máte produkty v inom kanáli, tlačidlo <b>⋮</b> vám umožní <b>Klonovať portfólio z kanála</b>.

<!-- screenshot: the Select products to be added to shop window with a few products ticked and the Add button -->

## Odoslanie produktov do vášho obchodu

Každý produkt má stĺpec <b>Woo Commerce product</b>. Čo tam uvidíte, závisí od produktu:

- <b>Vytvoriť nový produkt</b>: vytvorí nový produkt vo vašom obchode WooCommerce s názvom, popisom a cenou z vášho zoznamu produktov a našimi obrázkami, SKU, čiarovým kódom, hmotnosťou, rozmermi a zásobami.
- <b>Spárovať s týmto produktom</b>: vo vašom obchode sme našli produkt s rovnakým SKU alebo podobným názvom. Skontrolujte, či je správny, a stlačením ho prepojte. Použite to, keď produkt už predávate a nechcete druhú kópiu.
- <b>Vyberte si iný produkt z vášho obchodu</b> (keď sme našli možnú zhodu) alebo <b>Priraďte ho k existujúcemu produktu vo vašom obchode</b> (keď sme nenašli nič): otvorí zoznam produktov vo vašom obchode. Vyhľadajte produkt, vyberte ho a stlačte <b>Prepojiť ... s vybranou položkou na vašej platforme</b>.

Keď to funguje, produkt zobrazuje zelené zaškrtnutie a názov vášho produktu WooCommerce. Odvtedy udržiavame jeho zásoby aktuálne. Ak ho chcete neskôr prepojiť s iným produktom WooCommerce, stlačte <b>Zmeniť prepojenú ponuku</b>.

Keď produkt spárujete, iba ho prepojíme a aktualizujeme jeho zásoby. Názov, popis, cenu ani obrázky, ktoré už vo WooCommerce máte, nemeníme.

<!-- screenshot: My Products rows showing Create new product, Match with this product, and a green tick on a linked product -->

### Viac produktov naraz

- Začiarknite v zozname niekoľko produktov. Nad zoznamom sa zobrazia tlačidlá: <b>Vytvoriť nové</b> ich pošle všetky ako nové produkty, <b>Spárovať</b> ich prepojí s produktmi vo vašom obchode s rovnakým SKU.
- Ak niektoré produkty vo vašom obchode ešte nie sú, uvidíte <b>Ešte nesynchronizované produkty: ...</b>. Stlačením <b>Nahrať všetko ako nové produkty</b> ich vytvoríte všetky alebo <b>Spárovať všetko s predvoleným produktom</b> prepojíte každý produkt, ktorý má vo vašom obchode rovnaké SKU.

Veľké nahrávania bežia na pozadí a zobrazujú okno s priebehom. Počas ich behu môžete pracovať ďalej.

Párovanie hľadá vo vašom obchode naše SKU alebo náš kód produktu. Na veľkosti písmen nezáleží. Ak sa vaše SKU líšia od našich, použite <b>Priraďte ho k existujúcemu produktu vo vašom obchode</b> a produkt vyberte sami.

## Čo posielame do WooCommerce

- Názov, popis a cenu z vášho zoznamu produktov.
- Naše obrázky, SKU a čiarový kód (ako GTIN, UPC, EAN alebo ISBN).
- Hmotnosť v jednotke, ktorú váš obchod používa, a rozmery, keď ich máme.
- Krajinu pôvodu a zloženie ako atribúty produktu a odkazy na dokumenty produktu v popise.
- Zásoby, ktoré môžete predávať. Produkty, ktoré sú na predaj, sa zverejnia. Produkty, ktoré nie sú na sklade, čoskoro budú dostupné alebo ešte nie sú pripravené, sa uložia ako koncepty.

Kategóriu za vás nevyberáme. Nové produkty prichádzajú bez kategórie, preto si vo WooCommerce pridajte vlastné kategórie.

## Zásoby a ceny

Zmeny zásob posielame do vášho obchodu automaticky. Stlačením <b>Aktualizovať zásoby</b> navrchu <b>Moje produkty</b> hneď odošlete aktuálne zásoby všetkých svojich produktov do tohto kanála.

V <b>Spravovať predajný kanál</b> môžete zmeniť, ako sa zásoby zobrazujú:

- <b>Aktualizácia zásob</b>: zapnite alebo vypnite automatické aktualizácie zásob.
- <b>Maximálne množstvo na inzerciu</b>: najvyššie číslo zásob, ktoré vo vašom obchode zobrazujeme, aj keď máme viac.
- <b>Prahová hodnota zásob</b>: keď naše zásoby klesnú na toto číslo, produkt sa vo vašom obchode zobrazí ako nedostupný.

Vaša <b>Cenová politika</b> v <b>Spravovať predajný kanál</b> určuje cenu produktov, ktoré odteraz pridáte. Produkty, ktoré už sú vo vašom zozname, nemení. Ak chcete zmeniť ich ceny, začiarknite ich a stlačte <b>Upraviť cenu</b>.

## Odstránenie produktov

Produkt možno odstrániť tromi spôsobmi. Vyberajte opatrne, pretože tlačidlo lebky odstráni produkt aj z vášho obchodu WooCommerce.

- Tlačidlo lebky na riadku produktu vás požiada o potvrdenie a potom produkt odstráni z vášho zoznamu a, ak je prepojený, natrvalo ho odstráni z vášho obchodu WooCommerce. Nejde do koša WooCommerce.
- <b>Odpojiť a odstrániť</b> (po začiarknutí produktov) odstráni začiarknuté produkty z vášho zoznamu a prepojené odstráni aj z vášho obchodu WooCommerce. Ak chcete produkt ponechať vo svojom obchode WooCommerce, nepoužívajte ho: neprepojené produkty zostanú vo vašom obchode.
- <b>Zrušiť prepojenie</b> (po začiarknutí produktov) ponechá produkty vo vašom zozname aj vo WooCommerce, ale preruší prepojenie. Prestaneme aktualizovať ich zásoby. Môžete ich neskôr spárovať znova.

Ak prepojený produkt odstránite vo WooCommerce sami, odstránime ho aj z vášho zoznamu.

Produkty, ktoré už nepredávame, zobrazujú červenú značku. <b>Táto produktová rada bola ukončená. Prosím, odstráňte túto položku</b> znamená, že by ste ho mali odstrániť zo svojho obchodu. <b>Táto produktová rada momentálne nie je na predaj</b> znamená, že ho momentálne nemožno nahrať.

## Kontrola, čo sa stalo

Otvorte kartu <b>Záznamy</b> (ikona hodín vpravo od kariet) a uvidíte každé nahrávanie, či sa podarilo, a správu, ktorú poslal váš obchod.

Stĺpec <b>Stav</b> zobrazuje pri každom produkte tri zaškrtnutia: <b>Má platné ID produktu platformy</b>, <b>Existujúce na platforme</b> a <b>Stav platformy</b>. Tri zelené zaškrtnutia znamenajú, že produkt je prepojený a aktívny.

## Keď sa niečo pokazí

Ak nahrávanie zlyhá, riadok produktu zobrazuje správu z vášho obchodu a krátky tip. Najčastejšie sú tieto:

- <b>Obchod odpovedal webovou stránkou namiesto údajov</b>, chyba 503, časový limit alebo prázdna odpoveď: váš web nefunguje, je príliš pomalý, je v režime údržby alebo nás blokuje. Je to najčastejší problém pri nahrávaní. Skontrolujte, či sa váš web otvára v prehliadači, požiadajte hostingovú spoločnosť, aby povolila naše servery, a potom nahrajte znova.
- <b>Produkt s týmto SKU už vo vašom obchode existuje</b>, <b>Invalid or duplicated SKU</b> alebo <b>product with SKU ... already present in the lookup table</b>: váš obchod už má produkt s týmto SKU. Keď stlačíte <b>Vytvoriť nový produkt</b>, pokúsime sa s týmto produktom prepojiť sami. Ak sa správa stále zobrazuje, spárujte produkt ručne cez <b>Priraďte ho k existujúcemu produktu vo vašom obchode</b>. Ak produkt vo svojom obchode nenájdete, pozrite sa do koša WooCommerce: odstránený produkt drží SKU, kým ho natrvalo neodstránite.
- <b>Invalid or duplicated GTIN</b>: iný produkt vo vašom obchode už má rovnaký čiarový kód (GTIN, UPC, EAN alebo ISBN). Spárujte s týmto produktom alebo odstráňte čiarový kód z druhého produktu vo WooCommerce a potom nahrajte znova.
- <b>Váš obchod nedokázal uložiť obrázky produktu</b>: priečinok nahrávania WordPress nie je zapisovateľný. Požiadajte hostingovú spoločnosť, aby opravila oprávnenia priečinka, a potom nahrajte znova.
- <b>Účet pripojený k vášmu obchodu nemá oprávnenie vytvárať produkty</b> (alebo ich upravovať či čítať): kľúče nemajú oprávnenie <b>Read/Write</b>. Znova pripojte kanál s účtom správcu.
- <b>Váš obchod odmietol prihlasovacie údaje</b>: kľúče boli vo WooCommerce odstránené alebo zmenené. Na stránke kanála stlačte <b>Skúste sa znova pripojiť</b>.
- <b>Tento produkt už vo vašom obchode neexistuje</b>: produkt bol vo WooCommerce odstránený. Vytvorte ho znova alebo ho spárujte s iným produktom.
- Chýba tlačidlo <b>Pridať produkty</b>: váš obchod naposledy neodpovedal, keď sme sa k nemu pokúsili dostať, preto sme kanál pozastavili. Skontrolujte, či je váš web online. Tlačidlo sa vráti, keď sa k vášmu obchodu znova dostaneme.

Problémy na vašom vlastnom webe, napríklad že nefunguje, je pomalý alebo nás blokuje, a pravidlá produktov, ktoré ste nastavili vo WooCommerce, môžete vyriešiť iba vy alebo vaša hostingová spoločnosť.
