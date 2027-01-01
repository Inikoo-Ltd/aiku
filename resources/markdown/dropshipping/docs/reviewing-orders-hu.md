---
title: A rendelések áttekintése
summary: Keresse meg az egyes értékesítési csatornák rendeléseit, olvassa le az állapotukat, nézze meg, mit küldtünk el és mit fizetett, és értse meg, miért nem fizetett, törölt vagy hiányzó egy rendelés.
date: 2026-09-25
source_date: 2026-09-25
tags: rendelések, rendelés állapota, nem fizetett, törölt, rendeléslista
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
A rendeléseket értékesítési csatornánként tároljuk. A bal oldali menüben nyissa meg a csatornáját, és kattintson a <b>Rendelések</b> menüpontra. Minden rendelés mutatja az állapotát, és egy piros <b>Nem fizetett</b> címkét, ha még nem tudtuk levonni a pénzt. A kifizetetlen rendelés vár, és addig nem kerül a raktárba, amíg ki nem fizetik. Kattintson a rendelés hivatkozási számára, hogy lássa a termékeket, a szállítási címet, a követési számot és a számlát.
</aside>

## Hol vannak a rendelései

Minden csatlakoztatott csatornának (Shopify, eBay, TikTok, WooCommerce és a többi, valamint a manuális csatorna) saját rendeléslistája van.

1. A bal oldali menüben keresse meg a csatornáját a <b>Csatornák</b> alatt.
2. Kattintson alatta a <b>Rendelések</b> menüpontra.

A lista oszlopai: <b>Állapot</b>, <b>Referenció</b>, <b>Végügyfél</b>, <b>Dátum</b>, <b>Tételek</b> és <b>Összesen</b>. A legújabb rendelések vannak legfelül. A keresőmezővel hivatkozási szám alapján kereshet rendelést.

A <b>Referenció</b> a mi rendelésszámunk. Nem az áruházában lévő rendelésszám, és nem követési szám. A követési szám megtalálásához lásd: [Egy rendelés követési számának megkeresése](/docs/tracking-numbers).

Manual/API csatornán a még előkészítés alatt álló rendelések nem szerepelnek ezen a listán. Addig a <b>Kosarak</b> között vannak, ugyanazon csatorna alatt, amíg le nem adja őket.

A lista letöltéséhez használja az oldal tetején lévő export gombot, és válassza az <b>Excel</b> vagy a <b>CSV-fájl</b> lehetőséget.

<!-- screenshot: the Orders list of one channel, with the Status column, a reference with the red Unpaid label, and the export button -->

## Mit jelentenek az egyes állapotok

- <b>Beküldve</b>: megvan a rendelés. Ha nincs kifizetve, itt marad, amíg ki nem fizetik.
- <b>Raktárban</b>: a rendelés ki van fizetve, és válogatásra vár.
- <b>Válogatás</b>: a raktár összeválogatja a termékeket.
- <b>Várakozás</b>: a válogatás szünetel, például amíg a raktár ellenőriz egy terméket.
- <b>Összeválogatott</b>, <b>Csomagolás</b>, <b>Csomagolt</b>: a csomag előkészítés alatt áll.
- <b>Véglegesítve</b>: a rendelés ki van számlázva, és indulásra kész.
- <b>Feladva</b>: a csomag elhagyta a raktárunkat. A követési szám a rendelésen található.
- <b>Törölve</b>: a rendelést nem fogjuk elküldeni.

A hivatkozási szám mellett kis ikonokat is láthat a <b>Prémium kiszállítás</b>hoz, az <b>Extra csomagolás</b>hoz és a <b>Biztosítás</b>hoz, ha ezeket az adott rendeléshez választotta.

## Kifizetetlen rendelések

A piros <b>Nem fizetett</b> címke azt jelenti, hogy még nem tudtuk levonni a teljes összeget. A rendelés <b>Beküldve</b> állapotban marad, és nem kerül a raktárba.

Amikor egy rendelés az áruházából érkezik, így fizetjük ki:

1. Először az egyenlegéből.
2. Ha az egyenleg nem elég, a mentett kártyáiról, az alapértelmezett kártyával kezdve.

Ha egyik sem működik, a rendelés vár, és e-mailt küldünk, hogy függőben van. Legtöbbször azért történik ez, mert a csatornához nincs mentett kártya. Hogy ez ne ismétlődjön, mentsen el egy kártyát: lásd: [A rendelések kifizetése](/docs/topping-up-and-paying-with-balance).

Egy várakozó rendelés kifizetéséhez:

1. Töltse fel az egyenlegét legalább a fizetendő összeggel. Lásd: [A rendelések kifizetése](/docs/topping-up-and-paying-with-balance).
2. Nyissa meg újra a rendelést. Egy sárga mező ezt írja: <b>A(z) ... rendelés még nincs kifizetve</b>, és megmutatja: <b>Az Ön egyenlege</b>.
3. Kattintson a <b>Fizessen ... egyenleggel</b> gombra. Ez mutatja a fizetendő összeget.

A rendelés ezután a raktárba kerül. A gomb csak akkor jelenik meg, ha az egyenlege fedezi a teljes fizetendő összeget, miközben a rendelés <b>Beküldve</b> vagy <b>Válogatás</b> állapotú.

<b>Jegyzet</b>: a kártyáját nem próbáljuk újra magunktól. A várakozó rendelés addig vár, amíg Ön ki nem fizeti.

## A rendelés részletei

A megnyitáshoz kattintson a rendelés hivatkozási számára. Ezt látja:

- Felül egy idővonalat a rendelés eddigi lépéseivel, és egy <b>Fizetett</b> vagy <b>Nem fizetett</b> címkét.
- A végügyfelet: név, e-mail-cím, telefonszám és szállítási cím.
- <b>Súly</b>: az összes termék becsült súlya.
- <b>Szállítólevelek</b>: a csomagok, az állapotuk, és a <b>Szállítmányok</b> alatt a futár és a követési szám. A PDF-ikon (<b>Komissiózási lista letöltése</b>) letölti a csomagban lévő termékek listáját.
- <b>Számlák</b>: a rendeléshez tartozó számlánk, megnyitható vagy PDF-ként letölthető. Lásd: [A számlái](/docs/invoices).
- Az árösszesítő: <b>Tételek</b>, díjak, <b>Nettó</b>, adó és <b>Összesen</b>.

Ezek az extra díjak ezen a weboldalon:

{order_charges}

- A <b>Tranzakciók</b> fül: minden termék a <b>Mennyiség</b>ével. Ha kevesebbet küldtünk, mint amennyit rendelt, az elküldött mennyiség pirosan jelenik meg a megrendelt mennyiség fölött, amely át van húzva.
- <b>Megjegyzések a személyzettől</b>, <b>Kiszállítási utasítások</b> és <b>Egyéb utasítások</b>. A kiszállítási utasítások rákerülnek a szállítási címkére.

<!-- screenshot: an order page showing the timeline, the Delivery Notes box with a tracking number and the Invoices box -->

## Ha nem minden lett elküldve

Néha nem tudunk minden terméket elküldeni, például ha az egyik elfogy válogatás közben. A rendelés oldalán ilyenkor ez látható: <b>Feladva | Modified</b>, a listában pedig egy sárga figyelmeztető ikon jelenik meg az állapot mellett. A <b>Tranzakciók</b> fül megmutatja, mely termékeket nem küldtük el. Az el nem küldött termékek ára a rendelés kiszámlázásakor magától visszakerül az egyenlegére.

## Törölt rendelések

A törölt rendelés felül a <b>Törölve</b> állapotot mutatja, és egy piros <b>Rendelés törölve</b> mezőt, ha rögzítettek okot. A rá már kifizetett pénz visszakerül az egyenlegére.

Shopify-rendelésnél felül van egy szinkronizáló gomb is (az elemleírása: <b>Rendelési állapot szinkronizálása</b>). Kattintson rá, hogy értesítse a Shopify-t a rendelés törléséről. Ha ezt látja: <b>A rendelés állapota a Shopify-ban naprakész.</b>, a Shopify már tud róla.

Nincs törlés gomb. Rendelés törléséhez kérdezzen minket a weboldalunkon lévő chatben, a rendelés hivatkozási számával. Csak a feladás előtt tudjuk törölni. A becsomagolás után lehet, hogy már késő.

## Értékelés írása

Egyes weboldalainkon, a rendelés feladása után egy idővel, a rendelés tetején megjelenik egy <b>Értékelés</b> gomb. Ezzel értékelheti a rendelést és a termékeket.

## Ha valami nem működik

**Az áruházamból érkezett rendelés nincs a listán.** Ellenőrizze ezeket, ebben a sorrendben:

- Csak az adott csatorna <b>Termékeim</b> listájában szereplő termékek jönnek át. Ha a rendelésben egyik termék sincs a <b>Termékeim</b> listában, a rendelés nem jelenik meg a <b>Rendelések</b> között, mert nincs mit elküldenünk.
- Ellenőrizze, hogy a megfelelő csatornát nézi-e. Minden csatornának saját listája van.
- A csatornának továbbra is csatlakoztatva kell lennie. Ha a csatorna oldala szerint nincs csatlakoztatva, először csatlakoztassa újra.
- **Shopify**: csak azok a rendelések jönnek át, amelyeket a Shopify a mi teljesítési helyszínünkre küld, és teljesítési kérésként érkeznek. Ha a rendelés egyik terméke nincs a <b>Termékeim</b> listában, a kérés ezen része el lesz utasítva a Shopify-ban, a többi pedig átjön. Ha az egész kérést elutasítják (egyik termék sincs a <b>Termékeim</b> listában, vagy a rendelésnek nincs szállítási címe), a rendelés <b>Törölve</b> állapotban jelenik meg a <b>Rendelések</b> között, az okkal a <b>Megjegyzések a személyzettől</b> alatt. Javítsa a rendelést a Shopify-ban, és kérje újra a teljesítést. Az a rendelés, amelyet az Ön saját áruháza teljesít, már teljesített, vagy amelynek kérését a Shopify-ban törölték, nem jön át. Ez a szokásos oka annak, hogy egy tesztrendelés nem érkezik meg: ellenőrizze a Shopify-ban, hogy a termékei készleten vannak-e a mi helyszínünkön.

**A Shopify-teljesítési kérésemet elfogadták, de nem látom a rendelést, hogy kifizessem.** Nézze meg a Shopify-csatorna <b>Rendelések</b> oldalán az állapotát és a piros <b>Nem fizetett</b> címkét. Ha nincs ott, kérdezzen minket a weboldalunkon lévő chatben, a Shopify rendelésszámával.

**A rendelés régóta Beküldve állapotú.** Szinte mindig azért, mert nincs kifizetve. Kövesse a fenti „Kifizetetlen rendelések” lépéseit.

**A rendelés ezt írja: „Nem tudunk szállítani ide: ...”.** Erről a weboldalról nem szállítunk abba az országba. Lásd: [Országok, ahová nem tudunk szállítani](/docs/delivery-restrictions).

**Egy termék sérülten érkezett meg, vagy a vevőm vissza szeretne küldeni valamit.** Kérdezzen minket a weboldalunkon lévő chatben, a rendelés hivatkozási számával és fényképekkel. A vevője ne küldjön vissza semmit, amíg nem egyeztünk meg a chatben. A visszatérítések az egyenlegére kerülnek.
