---
title: Termékek kezelése a WooCommerce-ben
summary: Adja hozzá termékeinket a WooCommerce-csatornájához, hozza létre őket az áruházában, vagy kapcsolja össze a már értékesített termékeivel, tartsa naprakészen a készletet, és javítsa ki a feltöltési hibákat.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, termékek, feltöltés, párosítás, sku, készlet
category: products
series: woocommerce
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Nyissa meg a WooCommerce-csatornáját, és lépjen a <b>Termékeim</b> oldalra. Nyomja meg a <b>Termékek hozzáadása</b> gombot, és válassza ki az értékesíteni kívánt termékeket. Ezután küldje el mindegyiket az áruházába: az <b>Új termék létrehozása</b> új terméket hoz létre a WooCommerce-ben, az <b>Egyezik ezzel a termékkel</b> pedig összekapcsolja egy olyan termékkel, amely már megvan az áruházában. A zöld pipa azt jelenti, hogy a termék él, és naprakészen tartjuk a készletét.
</aside>

## A terméklista megnyitása

1. Nyissa meg a menüben a <b>Csatornák</b> pontot, és kattintson a WooCommerce-áruháza nevére.
2. A csatorna irányítópultján nyomja meg az <b>Összes megtekintése</b> gombot a <b>Termékek</b> alatt. Megnyílik a <b>Termékeim</b> oldal.

Ha az oldal ezt mutatja: <b>A csatornája még nincs csatlakoztatva a platformhoz</b>, előbb javítsa a kapcsolatot. Lásd: [A WooCommerce-áruház csatlakoztatása](connecting-woocommerce).

## Termékek hozzáadása a listájához

1. Nyomja meg a <b>Termékek hozzáadása</b> gombot. Megnyílik a <b>Válassza ki a termékeket, amelyeket hozzá szeretne adni az üzlethez</b> ablak.
2. Keressen név vagy kód szerint. Egyes termékek helyett kiválaszthat egy egész <b>Kategória</b>, <b>Alkategória</b> vagy <b>Termékcsalád</b> csoportot is.
3. Jelölje be a kívánt termékeket. Nyomja meg a <b>Hozzáadás</b> gombot. A gomb mutatja, hány terméket jelölt ki.

A termékek most a listájában vannak, de a WooCommerce-áruházában még nincsenek. Előbb létre kell hoznia vagy párosítania kell őket.

Sok terméket egyszerre is hozzáadhat táblázatból a <b>Termékek hozzáadása</b> melletti feltöltés gombbal (<b>Importálás xlsx fájlból</b>). Ha egy másik csatornán vannak termékei, a <b>⋮</b> gomb lehetővé teszi a <b>Portfólió klónozása a csatornából</b> műveletet.

<!-- screenshot: the Select products to be added to shop window with a few products ticked and the Add button -->

## Termékek küldése az áruházába

Minden terméknek van egy <b>Woo Commerce product</b> oszlopa. Amit ott lát, a terméktől függ:

- <b>Új termék létrehozása</b>: új terméket hoz létre a WooCommerce-áruházában, a terméklistájából származó névvel, leírással és árral, valamint a mi képeinkkel, SKU-nkkal, vonalkódunkkal, súlyunkkal, méreteinkkel és készletünkkel.
- <b>Egyezik ezzel a termékkel</b>: találtunk az áruházában egy azonos SKU-jú vagy hasonló nevű terméket. Ellenőrizze, hogy ez-e a megfelelő, majd nyomja meg az összekapcsoláshoz. Használja, ha a terméket már értékesíti, és nem szeretne második példányt.
- <b>Válasszon egy másik terméket az üzletéből</b> (amikor találtunk lehetséges egyezést) vagy <b>Párosítsa egy meglévő termékkel az üzletében</b> (amikor nem találtunk): megnyit egy listát az áruháza termékeiről. Keresse meg a terméket, jelölje ki, és nyomja meg a <b>Kapcsolja össze a ... elemet a platformján kiválasztott elemmel</b> gombot.

Ha működik, a termék zöld pipát és a WooCommerce-termék nevét mutatja. Ettől kezdve naprakészen tartjuk a készletét. Ha később másik WooCommerce-termékhez szeretné kapcsolni, nyomja meg a <b>Kapcsolt listázás módosítása</b> gombot.

Termék párosításakor csak összekapcsoljuk és frissítjük a készletét. A WooCommerce-ben már meglévő nevet, leírást, árat vagy képeket nem módosítjuk.

<!-- screenshot: My Products rows showing Create new product, Match with this product, and a green tick on a linked product -->

### Sok termék egyszerre

- Jelöljön be több terméket a listában. A lista fölött gombok jelennek meg: az <b>Új létrehozása</b> mindet új termékként elküldi, a <b>Párosítás</b> összekapcsolja őket az áruházában lévő azonos SKU-jú termékekkel.
- Ha egyes termékek még nincsenek az áruházában, ezt látja: <b>Vannak ... termékeid, amelyek még nincsenek szinkronizálva</b>. Nyomja meg az <b>Összes feltöltése új termékként</b> gombot mindegyik létrehozásához, vagy a <b>Mind párosítása az alapértelmezett termékkel</b> gombot minden olyan termék összekapcsolásához, amelynek azonos az SKU-ja az áruházában.

A nagy feltöltések a háttérben futnak, és előrehaladási ablakot mutatnak. Futásuk közben dolgozhat tovább.

A párosítás az SKU-nkat vagy a termékkódunkat keresi az áruházában. A kis- és nagybetű nem számít. Ha az SKU-i különböznek a mieinktől, használja a <b>Párosítsa egy meglévő termékkel az üzletében</b> gombot, és válassza ki a terméket saját maga.

## Amit a WooCommerce-nek küldünk

- A nevet, a leírást és az árat a terméklistájából.
- A mi képeinket, SKU-nkat és vonalkódunkat (GTIN, UPC, EAN vagy ISBN formájában).
- A súlyt az áruháza által használt mértékegységben, és a méreteket, ha megvannak.
- A származási országot és az összetevőket termékattribútumként, valamint a termékdokumentumokra mutató hivatkozásokat a leírásban.
- Az eladható készletet. Az eladó termékek közzé vannak téve. Az elfogyott, hamarosan érkező vagy még nem kész termékek piszkozatként kerülnek mentésre.

Nem választunk Ön helyett kategóriát. Az új termékek kategória nélkül érkeznek, ezért adja hozzá a saját kategóriáit a WooCommerce-ben.

## Készlet és árak

A készletváltozásokat automatikusan elküldjük az áruházának. Nyomja meg az <b>Készlet frissítése</b> gombot a <b>Termékeim</b> tetején, hogy az összes termék aktuális készletét azonnal elküldje ennek a csatornának.

Az <b>Értékesítési csatorna kezelése</b> alatt módosíthatja a készlet megjelenítését:

- <b>Készletfrissítés</b>: az automatikus készletfrissítések be- vagy kikapcsolása.
- <b>Maximális hirdetési mennyiség</b>: a legnagyobb készletszám, amelyet az áruházában mutatunk, akkor is, ha nálunk több van.
- <b>Készletküszöb</b>: amikor a készletünk erre a számra csökken, a termék elfogyottként jelenik meg az áruházában.

Az <b>Árazási szabályzat</b> az <b>Értékesítési csatorna kezelése</b> alatt a mostantól hozzáadott termékek árát állítja be. Nem módosítja a már a listájában lévő termékeket. Az áraik módosításához jelölje be őket, és nyomja meg az <b>Ár szerkesztése</b> gombot.

## Termékek eltávolítása

Három módon távolíthat el egy terméket. Válasszon figyelmesen, mert a koponya gomb a terméket a WooCommerce-áruházából is törli.

- A termék sorában lévő koponya gomb megerősítést kér, majd eltávolítja a terméket a listájából, és ha össze van kapcsolva, véglegesen törli a WooCommerce-áruházából. Nem kerül a WooCommerce szemetesébe.
- A <b>Leválasztás és törlés</b> (a termékek bejelölése után) eltávolítja a bejelölt termékeket a listájából, és az összekapcsoltakat a WooCommerce-áruházából is törli. Ha egy terméket meg szeretne tartani a WooCommerce-áruházában, ne használja: a nem összekapcsolt termékek az áruházában maradnak.
- A <b>Leválasztás</b> (a termékek bejelölése után) megtartja a termékeket a listájában és a WooCommerce-ben, de megszakítja az összekapcsolást. Leállítjuk a készletük frissítését. Később újra párosíthatja őket.

Ha egy összekapcsolt terméket Ön maga töröl a WooCommerce-ben, mi is eltávolítjuk a listájából.

Az általunk már nem értékesített termékek piros jelet mutatnak. Az <b>Ez a termékcsalád megszűnt. Kérjük, távolítsa el ezt a tételt.</b> azt jelenti, hogy el kell távolítania az áruházából. Az <b>Ez a termékcsalád jelenleg nem eladó</b> azt jelenti, hogy jelenleg nem töltheti fel.

## Ellenőrizze, mi történt

Nyissa meg a <b>Naplók</b> lapot (az óra ikon a lapok jobb oldalán), hogy lássa az egyes feltöltéseket, hogy sikerültek-e, és az áruháza által visszaküldött üzenetet.

Az <b>Állapot</b> oszlop minden termékhez három pipát mutat: <b>Érvényes platformtermék-azonosítóval rendelkezik</b>, <b>Létezik a platformon</b> és <b>Platform állapota</b>. Három zöld pipa azt jelenti, hogy a termék össze van kapcsolva, és él.

## Ha valami nem működik

Ha egy feltöltés sikertelen, a termék sora az áruháza üzenetét és egy rövid tippet mutat. A leggyakoribbak:

- <b>Az áruház adatok helyett weboldallal válaszolt</b>, 503-as hiba, időtúllépés vagy üres válasz: a weboldala nem működik, túl lassú, karbantartási módban van, vagy blokkol minket. Ez a leggyakoribb feltöltési probléma. Ellenőrizze, hogy az oldala megnyílik-e a böngészőben, kérje meg a tárhelyszolgáltatóját, hogy engedélyezze a szervereinket, majd töltsön fel újra.
- <b>Az áruházában már van ilyen SKU-val rendelkező termék</b>, <b>Invalid or duplicated SKU</b> vagy <b>product with SKU ... already present in the lookup table</b>: az áruházában már van termék ezzel az SKU-val. Amikor megnyomja az <b>Új termék létrehozása</b> gombot, megpróbáljuk magunk összekapcsolni azzal a termékkel. Ha az üzenet még mindig megjelenik, párosítsa a terméket kézzel a <b>Párosítsa egy meglévő termékkel az üzletében</b> gombbal. Ha nem találja a terméket az áruházában, nézze meg a WooCommerce szemetesét: a törölt termék addig megtartja az SKU-t, amíg véglegesen nem törli.
- <b>Invalid or duplicated GTIN</b>: az áruházában egy másik terméknek már ugyanez a vonalkódja (GTIN, UPC, EAN vagy ISBN). Párosítsa azzal a termékkel, vagy távolítsa el a vonalkódot a másik termékről a WooCommerce-ben, majd töltsön fel újra.
- <b>Az áruháza nem tudta menteni a termékképeket</b>: a WordPress feltöltési mappája nem írható. Kérje meg a tárhelyszolgáltatóját, hogy javítsa a mappa jogosultságait, majd töltsön fel újra.
- <b>Az áruházához kapcsolt fiók nem hozhat létre termékeket</b> (vagy szerkeszteni, illetve olvasni őket): a kulcsoknak nincs <b>Read/Write</b> jogosultsága. Csatlakoztassa újra a csatornát rendszergazdai fiókkal.
- <b>Az áruháza elutasította a hitelesítő adatokat</b>: a kulcsokat törölték vagy módosították a WooCommerce-ben. Nyomja meg a <b>Próbáljon meg újracsatlakozni</b> gombot a csatorna oldalán.
- <b>Ez a termék már nem létezik az áruházában</b>: a terméket törölték a WooCommerce-ben. Hozza létre újra, vagy párosítsa egy másik termékkel.
- A <b>Termékek hozzáadása</b> gomb hiányzik: az áruháza nem válaszolt, amikor legutóbb megpróbáltuk elérni, ezért szüneteltettük a csatornát. Ellenőrizze, hogy a weboldala online van-e. A gomb visszatér, miután újra elértük az áruházát.

A saját weboldalán fellépő problémákat, például ha nem elérhető, lassú vagy blokkol minket, valamint a WooCommerce-ben beállított termékszabályokat csak Ön vagy a tárhelyszolgáltatója tudja megoldani.
