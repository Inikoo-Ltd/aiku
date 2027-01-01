---
title: Správa produktov v kanáli Manual/API
summary: Pridajte produkty, ktoré predávate, do Moje produkty v kanáli Manual/API, importujte ich z tabuľky alebo z iného kanála, stiahnite si údaje a obrázky produktov a odstráňte produkty, ktoré už nepredávate.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, moje produkty, portfólio, pridať produkty, import, csv, obrázky
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
<b>Moje produkty</b> je zoznam produktov, ktoré predávate v kanáli. Otvorte ho pod svojím kanálom Manual/API a stlačením <b>Pridať produkty</b> vyberte produkty z nášho katalógu. V kanáli Manual/API sa nič nikam nenahráva: zoznam je určený pre vaše vlastné použitie a pre API. Na ručné zadávanie objednávok ho nepotrebujete. Ak chcete produkt prestať predávať, stlačte tlačidlo <b>X</b> na jeho riadku.
</aside>

## Otvorenie Moje produkty

V menu prejdite do svojho kanála Manual/API a otvorte <b>Moje produkty</b>. Môžete tiež stlačiť <b>Zobraziť všetko</b> v poli <b>Produkty</b> na stránke kanála.

Ak je zoznam prázdny, stránka hovorí <b>Vo svojom portfóliu nemáte žiadne položky</b> a zobrazí tlačidlo <b>Pridať produkt</b>.

Každý riadok produktu zobrazuje obrázok, názov a kód, zásoby, ktoré máme (<b>Zásoby:</b>), hmotnosť, vašu cenu (<b>Cena:</b>) a odporúčanú maloobchodnú cenu (<b>OPC:</b>).

## Pridanie produktov

1. Stlačte <b>Pridať produkty</b>.
2. Otvorí sa okno <b>Pridajte produkty k svojmu produktu</b>.
3. Vyberte, podľa čoho chcete hľadať: <b>Produkt</b> hľadá v názvoch a kódoch produktov, <b>Oddelenie</b>, <b>Pododdelenie</b> a <b>Rodina</b> nájdu produkty v skupine s týmto názvom.
4. Píšte do vyhľadávacieho poľa a začiarknite produkty, ktoré chcete.
5. Stlačte <b>Pridať … products and close</b>. Číslo je počet začiarknutých produktov.

<!-- screenshot: the Add products window with the Product / Department / Sub-department / Family filter and the Add products and close button -->

Zobrazí sa <b>Portfóliá boli úspešne pridané</b> a produkty sa objavia v zozname.

## Pridanie viacerých produktov naraz

### Z tabuľky

1. Stlačte tlačidlo nahrávania vedľa <b>Pridať produkty</b> (popis <b>Importovať zo súboru xlsx</b>).
2. V okne <b>Hromadný import portfólií</b> stlačte <b>Stiahnuť šablónu (.xlsx)</b>.
3. Do stĺpca <b>sku</b> vyplňte naše kódy produktov, jeden na riadok. Stĺpec <b>title</b> je voliteľný.
4. Nahrajte súbor.

Riadky sa preskočia, keď kód v našom obchode neexistuje alebo produkt nie je na predaj. História nahrávania ukazuje, čo sa pridalo a čo zlyhalo.

### Z iného kanála

Ak už máte produkty v inom kanáli, môžete ich skopírovať. Stlačte tlačidlo s tromi bodkami vedľa <b>Pridať produkty</b>. V časti <b>Klonovať portfólio z kanála:</b> vyberte kanál, z ktorého sa má kopírovať. Číslo v zátvorke je počet jeho produktov. Kopírovanie beží na pozadí a po dokončení sa stránka znova načíta.

## Vyhľadanie produktov vo vašom zozname

Použite pole vyhľadávania alebo tlačidlá filtra nad zoznamom:

- <b>Len na predaj</b>: produkty, ktoré môžete objednať teraz.
- <b>Nie je na predaj</b>: produkty, ktoré momentálne nepredávame.
- <b>Vyradené</b>: produkty, ktoré už nebudeme predávať.
- <b>Nie je na sklade</b>: produkty, ktoré momentálne nie sú na sklade.

Preškrtnutá ikona škatule znamená, že produkt je vyradený. Jej popis hovorí <b>Táto produktová rada bola ukončená. Prosím, odstráňte túto položku</b>. Preškrtnutá ikona peňazí znamená <b>Táto produktová rada momentálne nie je na predaj</b>. Tieto produkty odstráňte zo svojho vlastného webu, aby ich vaši kupujúci nemohli objednať.

## Získanie údajov a obrázkov produktov pre váš web

V kanáli Manual/API produkty na váš web nenahrávame. Údaje si vezmite odtiaľto:

- <b>CSV</b>: stiahne váš zoznam produktov s cenami, zásobami a popismi.
- Tlačidlo s tromi bodkami vedľa <b>CSV</b> otvorí <b>Možnosti exportu</b>. Vyberte stĺpce, <b>Stav produktu</b> a <b>Stav predaja produktu</b>, ktoré chcete, a potom stlačte <b>Exportovať rozšírené vlastnosti</b>. Začiarknutím <b>Zahrnúť balíčky</b> pridáte svoje balíčky.
- <b>Obrázky</b>: pripraví stiahnutie obrázkov vašich produktov. Keď je pripravené, stlačte <b>Stiahnuť obrázky</b>. Odkaz funguje iba obmedzený čas, uvedený v popise tlačidla.
- Cez API môže váš systém čítať ten istý zoznam a stiahnuť ho ako feed CSV alebo JSON. Pozrite si [Kanál Manual/API](/docs/manual-and-api-channel).

Zásoby a ceny sa menia. Zoznam sťahujte znova alebo ho čítajte cez API dostatočne často, aby bol váš web správny.

## Odstránenie produktu

Stlačte tlačidlo <b>X</b> na riadku produktu (popis <b>Odstrániť produkt zo zoznamu</b>). Produkt zmizne z vášho zoznamu. Objednávky, ktoré ste s ním už zadali, sa nemenia. Môžete ho neskôr znova pridať cez <b>Pridať produkty</b>.

## Keď sa niečo pokazí

- <b>Nemôžem nájsť produkt v okne Pridať produkty.</b> Skontrolujte, či hľadáte na správnej karte: <b>Produkt</b> hľadá názvy a kódy produktov, <b>Rodina</b> a <b>Oddelenie</b> hľadajú názvy skupín. Okno nezobrazuje produkty, ktoré už sú vo vašom zozname, produkty, ktoré nie sú na predaj, ani vyradené produkty.
- <b>Pri nahrávaní mojej tabuľky sa preskočili riadky s "SKU sa v tomto obchode nenašlo".</b> Kód v stĺpci <b>sku</b> nie je jedným z našich kódov produktov na tejto webovej stránke. Skopírujte kód presne tak, ako sa zobrazuje pri produkte.
- <b>Pri nahrávaní mojej tabuľky sa preskočili riadky s "Produkt nie je na predaj".</b> Tento produkt momentálne nepredávame. Vynechajte ho.
- <b>Produkt sa zobrazuje ako vyradený alebo nie je na predaj.</b> Nemôžete ho objednať. Odstráňte ho zo svojho vlastného webu a z <b>Moje produkty</b>.
- <b>Produkt nie je na sklade.</b> Zostáva vo vašom zozname. Pomocou <b>Nie je na sklade</b> tieto produkty nájdete a na svojom webe ich skryjete, kým sa nevrátia.
- <b>Odkaz na stiahnutie obrázkov už nefunguje.</b> Odkaz vyprší. Znova stlačte <b>Obrázky</b> a vytvorte nový.
- <b>Moje produkty nie sú na mojom webe.</b> Z kanála Manual/API nikdy nenahrávame. Načítajte ich sami cez stiahnutie CSV alebo API. Ak predávate na platforme zobrazenej na stránke <b>Pridať predajný kanál</b>, napríklad Shopify, WooCommerce, eBay alebo TikTok Shop, pripojte túto platformu ako samostatný kanál a produkty sa nahrajú za vás.
