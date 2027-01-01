---
title: Miért jelenik meg egy termék az áruházamban készlethiányosként
summary: Derítse ki, miért mutatja az áruháza készlethiányosnak azt a terméket, amely nálunk raktáron van, és javítsa ki Shopify, WooCommerce, eBay, TikTok Shop és Wix esetén.
date: 2026-09-25
source_date: 2026-09-25
tags: készlet, nincs raktáron, leltár, shopify, wix, woocommerce, ebay, tiktok, helyszín
category: troubleshooting
shops: awd, dssk, dse
---

<aside class="tldr">
Csak azoknak a termékeknek küldünk készletet az áruházába, amelyek a <b>Termékeim</b> oldalon <b>össze vannak kapcsolva</b>, és csak amíg a csatornája csatlakoztatva van. A „nincs raktáron” szokásos okai: a termék nincs összekapcsolva, nálunk valóban nincs készleten vagy nem eladó, a csatorna beállításai elrejtik az alacsony készletet, vagy (Shopify esetén) a készlet egy másik helyszínen van. Ellenőrizze őket az alábbi sorrendben, majd nyomja meg a <b>Készlet frissítése</b> gombot.
</aside>

## Hogyan jut el a készlet az áruházába

- Csak azoknak a termékeknek küldünk készletet, amelyek össze vannak kapcsolva egy áruházbeli listázással: a <b>Termékeim</b> oldal <b>Állapot</b> oszlopában zöld.
- Amikor a készletünk változik, mi magunk frissítjük az áruházát. Önnek nem kell tennie semmit.
- A nem eladó vagy megszűnt termékekre 0-t küldünk, még akkor is, ha maradt belőlük néhány darab.
- A csatorna beállításai csökkenthetik az általunk küldött számot. Lásd a 4. lépést.

## Ellenőrizze ezeket, egyenként

### 1. Csatlakoztatva van a csatorna?

Nyissa meg a <b>Csatornák</b> menüpontot, kattintson a csatornájára, és nyissa meg a <b>Termékeim</b> oldalt. Ha egy piros mező ezt írja: <b>A csatornája még nincs csatlakoztatva a platformhoz</b>, semmit sem tudunk küldeni. Először csatlakoztassa újra a csatornát. Shopify esetén győződjön meg arról, hogy a Shopify-ban megnyomta az <b>Install</b> gombot a csatlakozás befejezéséhez.

### 2. Össze van kapcsolva a termék?

Keresse meg a terméket a <b>Termékeim</b> oldalon. Shopify esetén az állapotnak a zöld kézfogásnak kell lennie (<b>Termék csatlakoztatva a Shopify-hoz</b>). Más platformokon mindhárom pipának zöldnek kell lennie.

Ha piros, az áruházában lévő listázás tudomásunk szerint nem a mi termékünk, ezért soha nem frissítjük a készletét. Ez gyakran előfordul, ha a terméket Ön hozta létre, vagy másik alkalmazásból importálta. Kapcsolja össze az <b>Egyezik ezzel a termékkel</b> gombbal, vagy az összeset egyszerre a <b>Mind párosítása az alapértelmezett termékkel</b> gombbal. Lásd: [A Termékeim használata](/docs/my-products).

### 3. Nálunk van készleten?

Nézze meg a sorban a <b>Készletek</b> oszlopot (Shopify esetén a <b>Készlet</b> oszlopot). A Shopify kivételével használhatja a <b>Nincs raktáron</b> szűrőt, hogy kilistázza az összes készlet nélküli terméket. Az áthúzott dollárjel ezt jelenti: <b>Ez a termékcsalád jelenleg nem eladó</b>, az áthúzott doboz pedig azt, hogy a termék megszűnt. Mindezekben az esetekben az áruháza joggal mutatja „nincs raktáron” állapotúnak.

Ha értesítést szeretne kapni arról, hogy egy termék újra kapható, használja a termék melletti boríték gombot a weboldalunkon. Az emlékeztetői a menüben az <b>Emlékeztetők a raktáron lévő termékekről</b> menüpont alatt vannak.

### 4. Ellenőrizze a csatorna készletbeállításait

A csatorna oldalán nyomja meg az <b>Értékesítési csatorna kezelése</b> gombot (vagy a <b>Módosítás</b> gombot). A <b>Készletkezelés</b> alatt:

- <b>Készletfrissítés</b>: ha ki van kapcsolva, a készletet nem frissítjük automatikusan. Hagyja bekapcsolva.
- <b>Készletküszöb</b>: ha a készletünk erre a számra vagy az alá csökken, 0-t küldünk. Például 10-es küszöb mellett egy 8 darabos termék készlethiányosként jelenik meg. Hagyja üresen, hogy a valós készletet küldjük.
- <b>Maximális hirdetési mennyiség</b>: a legtöbb, amit megjelenítünk, még ha több is van. Hagyja üresen, ha nem szeretne felső korlátot.

<!-- screenshot: Manage Stock section of the channel settings with Stock Update, Max Quantity To Advertise and Stock Threshold -->

### 5. Küldje el most a készletet

A <b>Termékeim</b> oldalon nyomja meg a <b>Készlet frissítése</b> gombot (Shopify, WooCommerce, eBay, TikTok Shop és Wix). Megjelenik: <b>A készletfrissítés elindult</b>. Eltarthat néhány percig. Utána nyissa meg a <b>Naplók</b> fület: az <b>update-stock</b> típusú sorok <b>Kész</b> vagy <b>Sikertelen</b> állapotot mutatnak a platform válaszával.

Ha ezt írja: <b>Nincs mit frissíteni</b>, egyik terméke sincs még összekapcsolva. Térjen vissza a 2. lépéshez.

## Shopify

Shopify-on a készletünk saját teljesítési helyszínünkön van, amelynek neve <b>aiku-</b>, utána a mi áruházkódunk és zárójelben az Ön csatornakódja, például <b>aiku-awd (my-store)</b>.

1. A Shopify-ban nyissa meg a <b>Termékek</b> menüpontot és azt a terméket, amely készlethiányosként jelenik meg.
2. A <b>Készlet</b> szakaszban ellenőrizze, hogy a mi helyszínünk szerepel-e a listán, és van-e rajta készlet.
3. Ha a készlet egy másik helyszínen van (például az Ön saját áruházi címén) 0-val, akkor ezt a számot mutatja a Shopify arra a helyszínre. A mi készletünk mindig csak a mi helyszínünkön van.

Ha a Shopify azt válaszolja, hogy a termék nincs raktáron a mi helyszínünkön, mi magunk hozzáadjuk a termékünket a helyszínünkhöz, hogy a következő készletfrissítés átmenjen. Ha a <b>Naplók</b> fül ezt írja: <b>No variant on Shopify matches this sku</b>, a Shopify-változat SKU-ja nem a mi termékkódunk. Módosítsa a SKU-t a Shopify-ban a mi kódunkra, vagy kapcsolja össze újra a terméket a <b>Kapcsolódjon más termékhez</b> gombbal.

## Wix

Soha nem küldünk készletet olyan Wix-termékre, amely nincs összekapcsolva. Ha a Wix szerint az összes termék készlethiányos, a termékeket valószínűleg közvetlenül a Wixben adta hozzá, vagy nem lettek párosítva. A <b>Termékeim</b> oldalon használja a <b>Mind párosítása az alapértelmezett termékkel</b> gombot, hogy SKU alapján összekapcsolja őket, vagy az <b>Új termék létrehozása</b> gombot, hogy mi hozzuk létre őket. Ezután nyomja meg a <b>Készlet frissítése</b> gombot.

## eBay

Amikor 0-t küldünk, az eBay a listázást készlethiányosként mutatja. Ha az eBay-fiókja nem használja az eBay készlethiány-opcióját, az eBay lezárhatja a listázást. Kapcsolja be az opciót az eBay értékesítési beállításaiban, hogy a listázások megmaradjanak, és visszatérjenek, amikor van készletünk.

## WooCommerce és TikTok Shop

Nézze meg a <b>Naplók</b> fület. WooCommerce esetén a „503”, „timed out” vagy „The store answered with a web page instead of data” üzenetű <b>Sikertelen</b> készletfrissítés azt jelenti, hogy a weboldala nem engedett be minket. Ellenőrizze, hogy az oldala elérhető-e, és hogy a tárhelye vagy a biztonsági bővítménye nem blokkol-e minket, majd nyomja meg újra a <b>Készlet frissítése</b> gombot.

## Ha valami nem működik

- **„A készletfrissítés sikertelen. Ez a csatorna nincs csatlakoztatva a platformhoz, ezért a készlet nem frissíthető.”** Csatlakoztassa újra a csatornát, majd próbálja újra.
- **„Nincs mit frissíteni”.** Egyik terméke sincs összekapcsolva. Először kapcsolja össze őket (2. lépés).
- **A készlet a Termékeim oldalon helyes, de az áruházamban hibás, és a Naplók Kész állapotot mutatnak.** Lehet, hogy az áruháza a saját helyszíneiről vagy alkalmazásaiból készletet ad hozzá. Ellenőrizze, hogy nincs-e más alkalmazás vagy helyszín, amely módosítja annak a terméknek a készletét.
- **A termék újra raktáron van, de az áruházam még mindig 0-t mutat.** Nyomja meg a <b>Készlet frissítése</b> gombot, és nézze meg a <b>Naplók</b> fület. Ha a frissítés <b>Sikertelen</b>, az ott lévő üzenet megmondja az okát.
