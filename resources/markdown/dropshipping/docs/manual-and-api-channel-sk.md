---
title: Kanál Manual/API
summary: Vytvorte si kanál Manual/API, ak predávate z vlastného webu, trhoviska alebo aplikácie, zadávajte objednávky ručne alebo nám ich posielajte cez naše API.
date: 2027-01-02
source_date: 2027-01-02
tags: manuálny, api, predajný kanál, vlastný web, token api, integrácia
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/166a397ba5387bb6c37941df5ffd6c27.mp4
---

<aside class="tldr">
Kanál <b>Manual/API</b> použite vtedy, keď váš obchod nie je na žiadnej z platforiem, ktoré podporujeme, alebo keď chcete objednávky zadávať sami. Prejdite do <b>Kanály</b>, stlačte <b>Pridať predajný kanál</b>, potom <b>Vytvoriť</b> na karte <b>Manual/API</b> a zadajte názov. Následne pridáte produkty do <b>Moje produkty</b>, svojich kupujúcich pridáte ako <b>Klienti</b> a vytvárate pre nich objednávky ručne alebo cez API.
</aside>

## Kedy použiť kanál Manual/API

Kanál Manual/API nie je prepojený so žiadnym obchodom. Na web sa nič nenahráva a objednávky nechodia samy. Použite ho, keď:

- Predávate na vlastnom webe, na trhovisku, ktoré nepodporujeme, na sociálnych sieťach alebo telefonicky a každú objednávku nám chcete poslať sami.
- Máte vlastný systém alebo vývojára a chcete nám posielať objednávky cez naše API.

Ak je váš obchod na platforme zobrazenej na stránke <b>Pridať predajný kanál</b>, napríklad Shopify, WooCommerce, eBay alebo TikTok Shop, pripojte radšej túto platformu. Produkty sa vám potom nahrávajú automaticky a objednávky prichádzajú samy.

Kanálov Manual/API môžete mať aj viac, napríklad jeden pre každý web.

## Vytvorenie kanála

1. V menu otvorte <b>Kanály</b>. Zobrazí sa zoznam vašich <b>Predajné kanály</b>.
2. Stlačte <b>Pridať predajný kanál</b>. Stránka zobrazí <b>Vyberte kanál, ktorý chcete vytvoriť</b>.
3. Na karte <b>Manual/API</b> stlačte <b>Vytvoriť</b>.
4. Otvorí sa okno <b>Vytvoriť manuálnu platformu</b>. Zadajte názov kanála, napríklad názov svojho webu. Názov môže mať najviac 28 znakov.
5. Stlačte <b>Vytvoriť</b>.

<!-- screenshot: the Add Sales Channel page with the Manual/API card and its Create button, and the Create platform manual window -->

Zobrazí sa správa <b>Váš manuálny obchod bol vytvorený.</b> a otvorí sa stránka kanála.

Každý z vašich kanálov potrebuje vlastný názov. Ak už názov používa iný z vašich kanálov, okno zobrazí chybu. Zvoľte iný názov.

## Stránka vášho kanála

Stránka kanála má ako nadpis názov vášho kanála a hlavičku <b>Manuálna/API správa objednávok</b>. Zobrazuje tri polia, každé s odkazom <b>Zobraziť všetko</b>:

- <b>Objednávky</b>: objednávky, ktoré ste v tomto kanáli zadali.
- <b>Klienti</b>: ľudia, pre ktorých nám posielate objednávky.
- <b>Produkty</b>: produkty vo vašom zozname <b>Moje produkty</b>.

V menu pod názvom kanála nájdete:

- <b>Košíky</b>: objednávky, ktoré ste začali a ešte nezaplatili.
- <b>Moje produkty</b>: produkty, ktoré v tomto kanáli predávate. Pozrite [Správa produktov v kanáli Manual/API](/docs/managing-products-on-the-manual-channel).
- <b>Klienti</b>: vaši kupujúci. Pozrite [Správa klientov](/docs/managing-clients).
- <b>Objednávky</b>: vaše zadané objednávky. Pozrite [Ručné zadávanie objednávok](/docs/placing-orders-manually).
- <b>API</b>: tokeny a dokumentácia na pripojenie vášho vlastného systému. Rovnakú stránku otvorí tlačidlo <b>API</b> hore na stránke kanála vedľa <b>Upraviť</b>. Keď je okno úzke alebo je vedľa stránky otvorený chat, menu môže zobrazovať len ikony bez názvov: použite tlačidlo alebo hľadajte ikonu zástrčky.

Bežný postup je takýto:

1. Pridajte produkty, ktoré predávate, do <b>Moje produkty</b> cez <b>Pridať produkty</b>. Pre API je to nutné. Pri objednávkach, ktoré zadávate sami, je to voliteľné: v košíku si môžete vybrať ľubovoľný produkt, ktorý predávame.
2. Keď dostanete objednávku, otvorte <b>Klienti</b> a nájdite svojho kupujúceho alebo ho pridajte.
3. Na stránke klienta stlačte <b>Vytvoriť objednávku</b>, pridajte produkty a množstvá a zaplaťte.

## Zmena názvu alebo zatvorenie kanála

Ak chcete kanál premenovať, stlačte na stránke kanála <b>Upraviť</b> a zmeňte <b>Názov obchodu</b>.

Ak chcete kanál zatvoriť, prejdite do <b>Kanály</b> a stlačte tlačidlo zatvorenia v stĺpci <b>Akcia</b> (popis <b>Zatvoriť kanál</b>). Okno <b>Zatvoriť tento kanál?</b> vysvetlí, čo zatvorenie znamená. Zadajte názov kanála a stlačte <b>Zatvoriť kanál</b>. Zatvorený kanál zmizne z menu. Vaše minulé objednávky a faktúry zostanú zachované.

## Pripojenie vlastného systému cez API

API umožňuje vášmu webu alebo aplikácii robiť samostatne to, čo robíte vy na stránkach kanála: čítať náš katalóg produktov s aktuálnymi cenami, pridávať produkty do <b>Moje produkty</b>, vytvárať a meniť klientov, vytvárať objednávky, pridávať do nich produkty, odosielať ich a sledovať ich. Zoznam <b>Moje produkty</b> si môžete stiahnuť aj ako feed CSV alebo JSON a nahrať produkty do vlastného webu. Oba feedy obsahujú aj bezpečnostné údaje každého produktu: zodpovednú osobu v EÚ, výrobcu, upozornenia, návod na použitie a odkazy na bezpečnostné dokumenty. Pozrite si [Export údajov a obrázkov produktov](/docs/exporting-product-data).

Otvorte <b>API</b> pod svojím kanálom. Stránka má tieto záložky:

- <b>Prehľad</b>: ako sa pripojiť, základná adresa API a tlačidlo <b>Dokumentácia API</b>. Dokumentácia uvádza každý endpoint s príkladmi.
- <b>Tokeny API</b>: tokeny pre tento kanál.
- <b>Volania API</b>: požiadavky, ktoré váš systém odoslal.
- <b>História</b>: zmeny vykonané vo vašom účte.

Začnite klientmi: každá objednávka cez API patrí klientovi, preto váš systém najprv vytvorí klienta. Stránka [Vytváranie klientov cez API](/docs/creating-clients-with-the-api) obsahuje kompletný príklad požiadavky a odpovede, všetky polia a vysvetlenie každej chyby.

### Získanie tokenu

1. Stlačte <b>Generovať token API</b>.
2. Ak má byť token len na čítanie údajov, zaškrtnite <b>Iba na čítanie (nemožno vytvárať, meniť ani odosielať objednávky)</b>.
3. Stlačte <b>Kliknutím vygenerujete</b>.
4. Skopírujte token ikonou kopírovania a bezpečne si ho uschovajte. Okno uvádza: <b>Tento token si uschovajte na bezpečnom mieste, už ho nebudete môcť vidieť.</b> Krátky popis v zozname tokenov je len názov, nie samotný token.

Token posielajte s každou požiadavkou v hlavičke <b>Authorization: Bearer</b>, za ktorou nasleduje váš token. Každý token patrí jednému kanálu: produkty, klienti a objednávky, ktoré váš systém vytvorí, sa uložia do tohto kanála. Ak chcete token vyradiť z používania, odstráňte ho v záložke <b>Tokeny API</b>.

<!-- screenshot: the API page Overview tab with the API documentation and Generate API token buttons -->

### Najprv testujte na stagingu

Záložka <b>Prehľad</b> obsahuje aj <b>Otvoriť zrkadlo stagingu</b>. Staging je samostatná kópia webu, na ktorej môžete testovať bez skutočných objednávok a platieb. Prihláste sa rovnakým e-mailom a heslom. Staging sa každú nedeľu o 03:00 UTC obnoví čistou kópiou, čím sa vymaže všetko, čo ste tam vytvorili. Tokeny zo skutočného webu na stagingu nefungujú: na stagingu vygenerujte samostatný token a po každom obnovení nový. Základná adresa stagingu sa zobrazuje v záložke <b>Prehľad</b>.

Ak chcete platiť objednávky na stagingu bez skutočných peňazí, pridajte si testovací zostatok: na stagingu otvorte <b>Dobitie</b>, zadajte sumu a zaplaťte testovacou kartou zobrazenou na platobnej stránke. Nikdy tam nepoužívajte skutočnú kartu. Žiadne peniaze sa nestrhnú, zostatok existuje iba na stagingu a váš skutočný zostatok sa nezmení. Objednávky, ktoré potom odošlete cez staging API, sa platia z tohto zostatku. Obnovenie testovací zostatok vymaže, preto ho po každom obnovení dobite znova.

Objednávky na stagingu sklad nevychystáva ani neodosiela. Ak chcete otestovať, ako API vráti odoslanú objednávku so sledovaním, zaplaťte objednávku na stagingu, počkajte, kým sa zobrazí <b>V sklade</b>, a potom pošlite <code>PATCH dropshipping/order/{id}/dispatch-test</code> na základnú adresu stagingu so svojím tokenom zo stagingu. Objednávka prejde vychystaním a balením a vráti sa ako <b>Odoslané</b> s testovacím sledovacím číslom <code>TEST-</code> a číslom objednávky. Nič sa neodosiela, nevolá sa žiadny dopravca, na skutočnom webe sa nič nezmení a toto volanie funguje len na stagingu. Otestujte ho pred ďalším obnovením, ktoré ho vymaže. Napíšte nám v chate na našom webe, čo fungovalo a čo chýbalo: chat je na skutočnom webe, takže vaša spätná väzba sa po obnovení zachová.

Na otestovanie ďalších záverov pošlite v tele rovnakého volania <code>{"outcome": "partial"}</code> alebo <code>{"outcome": "cancelled"}</code>. <code>partial</code> označí prvý riadok ako nedostupný a ostatné odošle, takže objednávka musí mať aspoň dva riadky. <code>cancelled</code> objednávku zruší a zaplatenú sumu vráti na váš zostatok na stagingu. Bez <code>outcome</code> sa odošle celá objednávka.

Čo API vracia pre objednávku:

- <code>state</code>: <code>creating</code> (ešte neodoslaná), <code>submitted</code>, <code>in_warehouse</code> (čaká na vychystanie), <code>handling</code> (vychystáva sa), <code>handling_blocked</code> (vychystávanie sa zastavilo, pretože chýba položka: náš tím vás kontaktuje alebo ju nahradí a vychystávanie pokračuje), <code>picked</code>, <code>packing</code>, <code>packed</code>, <code>finalised</code> (zafakturovaná, pripravená na odoslanie), <code>dispatched</code> alebo <code>cancelled</code>. Samostatný stav pozastavenia neexistuje: najbližší je <code>handling_blocked</code> a nezaplatená objednávka zostáva <code>submitted</code>.
- <code>pay_status</code>: <code>unpaid</code>, <code>paid</code>, <code>no_need</code> (nie je čo platiť) alebo <code>unknown</code>.
- Každý riadok v <code>transactions</code>: <code>quantity_ordered</code> a po odoslaní objednávky <code>quantity_dispatched</code>. Riadok, ktorý sme nemohli odoslať, sa odošle s menším množstvom, než bolo objednané: rozdiel je to, čo nebolo na sklade. <code>quantity_cancelled</code> sa nastaví, keď sa zruší celá objednávka. Ak riadok po odoslaní objednávky zmeníme, <code>quantity_ordered</code> ukazuje nové množstvo. <code>quantity_fail</code> je pri objednávkach zadaných cez API 0.
- <code>shipments</code>: jeden záznam na každú zásielku s <code>shipper_label</code> (dopravca), <code>tracking_number</code>, <code>trackings</code> a <code>tracking_urls</code>. Objednávka sa odosiela raz, takže pre neskoršiu časť neexistuje druhá zásielka.

### Ako sa platia objednávky cez API

Keď váš systém odošle objednávku, zaplatíme ju najprv zo zostatku vášho účtu, potom z vašich uložených kariet. Pred začiatkom si pridajte kartu. Keď máte token, menu zobrazuje <b>Uložené karty</b>. Kým nie je uložená žiadna karta, stránka API zobrazuje <b>Zatiaľ nemáte uložené žiadne karty.</b> s tlačidlom <b>Pridať kartu</b>.

Ak objednávku nepokryje ani zostatok, ani karty, objednávka sa označí ako <b>Nezaplatené</b> a do skladu nepôjde. Pridajte peniaze na zostatok cez <b>Dobitie</b>, otvorte objednávku a stlačte <b>Zaplatiť … zo zostatku</b>. Tlačidlo sa zobrazí, keď váš zostatok pokrýva splatnú sumu.

## Keď sa niečo pokazí

- <b>Pri vytváraní kanála sa hlási, že názov je už obsadený.</b> Iný z vašich otvorených kanálov má rovnaký názov. Zadajte iný názov. Názov zatvoreného kanála sa dá použiť znova.
- <b>Moje objednávky nechodia samy.</b> Kanál Manual/API nikdy nezbiera objednávky z webu. Vytvorte ich na stránke klienta alebo ich pošlite zo svojho systému cez API. Ak predávate na platforme zobrazenej na stránke <b>Pridať predajný kanál</b>, pripojte ju ako samostatný kanál.
- <b>Moje produkty nie sú na mojom webe.</b> Z kanála Manual/API nenahrávame nič. Nahrajte ich na svoj web sami, pomocou stiahnutia CSV v <b>Moje produkty</b> alebo cez API.
- <b>Stratil som token API.</b> Nedá sa znova zobraziť. Vygenerujte nový token, vložte ho do svojho systému a starý odstráňte.
- <b>API odmieta vytvoriť klienta.</b> Pošlite adresu vo vnútri objektu <b>address</b>, s krajinou ako kódom ISO v <b>country_code</b>, napríklad <b>GB</b>. Pozrite [Vytváranie klientov cez API](/docs/creating-clients-with-the-api).
- <b>API odpovedá, že nemôžem vytvárať ani meniť objednávky.</b> Token je iba na čítanie. Vygenerujte token bez zaškrtnutého <b>Iba na čítanie</b>.
- <b>API na krátky čas odmieta moje požiadavky.</b> Každý token môže urobiť najviac 120 požiadaviek za minútu. Spomaľte svoj systém a skúste to znova o minútu.
- <b>API hlási "This order has no products yet".</b> Pred odoslaním pridajte do objednávky aspoň jeden produkt.
- <b>API hlási "Unable to find related portfolio item".</b> Cez API pridávate produkt do objednávky pomocou jeho položky v <b>Moje produkty</b>, nie pomocou samotného produktu. Najprv pridajte produkt do <b>Moje produkty</b> a použite ID tejto položky.
- <b>API hlási, že transakcia s rovnakým produktom už existuje.</b> Produkt už v objednávke je. Zmeňte množstvo na tomto riadku namiesto jeho opätovného pridania.
- <b>API hlási, že objednávka "is already in the 'submitted' state and cannot be updated".</b> Odoslané objednávky sa cez API nedajú meniť ani odstrániť. Ak sa objednávka musí zmeniť, napíšte nám do chatu na našom webe.
- <b>Moja objednávka cez API je Nezaplatené.</b> Váš zostatok a uložené karty ju nepokryli. Dobite si zostatok, otvorte objednávku a stlačte <b>Zaplatiť … zo zostatku</b> a skontrolujte, či je vaša uložená karta stále platná.
