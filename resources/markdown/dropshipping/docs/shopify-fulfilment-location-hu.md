---
title: Az AW teljesítési helyszín a Shopify-ban
summary: Mit csinál az aiku- helyszín és az AW Connect shipping szállítási profil a Shopify-áruházában, milyen szállítási díjakat látnak a vevői a termékeinkre, és mit tegyen, ha a termékek elfogyottként jelennek meg, vagy a rendelések nem érkeznek meg hozzánk.
date: 2026-11-02
source_date: 2026-11-02
tags: shopify, teljesítési helyszín, szállítási profil, szállítási díjak, piacok, készlet, elfogyott, visszáru, rendelések irányítása
category: sales-channels
series: shopify
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Amikor telepíti az alkalmazásunkat, hozzáadunk egy teljesítési helyszínt a Shopify-áruházához <b>aiku-</b> néven, és beállítjuk a termékeink szállítását. Az az áruház, amely még szállítási profilokat használ, megtartja a saját szállítási díjait. A piaconkénti szállításra átállt áruház kap egy <b>AW Connect shipping</b> nevű szállítási profilt a mi szállítási áraink alapján: a pénztárban a vevői a termékeinkre <b>AW Standard</b> szállítást látnak. Általában nem kell tennie semmit.
</aside>

## Mire szolgál a helyszín

A Shopify a készletet helyszínenként tartja nyilván. A termékeinket a raktárunkból küldjük, ezért a raktárunkat teljesítési helyszínként hozzáadjuk az áruházához.

- A neve <b>aiku-</b>, utána a weboldalunk kódja, majd zárójelben az Ön csatornájának kódja. Például <b>aiku-awd (sho-ab12cd-3e)</b>.
- Az Ön által csatlakoztatott minden termék készlete ezen a helyszínen van. Mi frissítjük Ön helyett.
- Amikor egy vevő megvásárol egy ilyen terméket, a Shopify teljesítési kérést küld nekünk erről a helyszínről. Így jut el hozzánk a rendelés.

Ne törölje ezt a helyszínt, és ne helyezze át a termékeinket másik helyszínre. Ha megteszi, a készlet frissítése leáll, és a rendelések nem érkeznek meg hozzánk.

## Az Ön számára beállított szállítás

Ha az áruháza még szállítási profilokat használ, hozzáadjuk az <b>aiku-</b> helyszínt az alapértelmezett szállítási profiljához, és a vevői a termékeinkre az Ön saját díjait fizetik. Amikor a Shopify átállítja az áruházát a piaconkénti szállításra, helyette hozzáadjuk a saját szállítási profilunkat. A neve <b>AW Connect shipping</b>, utána zárójelben az Ön csatornájának kódja, például <b>AW Connect shipping (sho-ab12cd-3e)</b>. Az az áruház, amelyben már megvan ez a profil, megtartja.

- Csak az <b>aiku-</b> helyszínről szállít.
- Tartalmaz minden általunk csatlakoztatott terméket. Az új termékeket hozzáadjuk, az eltávolítottakat kivesszük Ön helyett, általában tíz percen belül.
- A díjai a mi szállítási áraink, országonként és csomagsúly szerint, az áruháza pénznemében. A pénztárban <b>AW Standard</b> néven jelennek meg. Amikor módosítjuk az áraink, a profil egy napon belül követi.
- Ahol a szállítást kézzel árazzuk (nagyon nehéz csomagok, a zónáinkon kívüli országok), a profilban nincs díj, ezért a pénztár ott nem kínál szállítást a termékeinkre, hacsak nem ad hozzá saját díjat (lásd lent). Ahol egy ország egyes irányítószámai többe kerülnek (például Észak-Írország vagy a skót felföld), a pénztár azt a díjat mutatja, amelyet az ország nagy része fizet. Az ezekre az irányítószámokra szóló rendelésekért továbbra is a magasabb árat számláljuk Önnek, így Ön többet fizet a szállításért, mint amennyit a vevője a pénztárban fizetett.
- A Shopify nem engedi ezeket a díjakat szerkeszteni. Kikapcsolhatja őket, de akkor a vevői nem látnak szállítást a termékeinkre, hacsak az Ön egyik saját díja nem az <b>aiku-</b> helyszínről szállít.

A többi termékének megmarad a saját szállítási beállítása és díjai. Azokat nem módosítjuk.

## Piaconkénti szállítást használó áruházak

A Shopify minden áruházat áthelyez a szállítási profilokról a piaconkénti szállításra. Az ilyen áruház a <b>Beállítások</b> oldalon, a <b>Shipping and delivery</b> alatt ezt mutatja: <b>Shipping has moved to Markets</b>. A profilunk minden piacon az alkalmazásunk szolgáltatásaként jelenik meg, az Ön saját díjai mellett.

Az Ön saját piaci díja, amely az <b>aiku-</b> helyszínről szállít, a termékeinkre is érvényes, és a vevői azt is látják az <b>AW Standard</b> mellett.

Adjon hozzá egyet ott, ahol a profilunkban nincs díj, hogy a vevői ott is megvásárolhassák a termékeinket: egy zónáinkon kívüli országban, vagy olyan csomagoknál, amelyek nehezebbek, mint a legnehezebb súly, amelyet egy országra árazunk. Ön választja meg, mekkora árat fizetnek a vevői. Ezeknek a rendeléseknek a szállítását továbbra is kézzel árazzuk, ezért az Ön díja nem változtatja meg, hogy mennyit számlázunk Önnek.

1. A Shopify-adminban nyissa meg a <b>Markets</b> oldalt, és nyissa meg az adott ország piacát.
2. A <b>Szállítás</b> alatt adjon hozzá egy díjat. A <b>Ships from</b> mezőben válassza ki az <b>aiku-</b> helyszínt.
3. Ha az országot árazzuk, de a nehéz csomagjait nem, adjon hozzá súlyfeltételt, hogy az Ön díja csak a mi legnagyobb súlyunk fölött jelenjen meg. Mentse.

Az Ön olyan díja, amely az <b>aiku-</b> helyszínről szállít egy olyan országban, amelyet már mi árazunk, a miénk mellett jelenik meg, például azért, mert kézzel adta hozzá, ahogy ennek az útmutatónak egy régebbi változata írta. Ha ott csak a miénket szeretné megjeleníteni, nyomja meg a <b>...</b> gombot a díj mellett, válassza a <b>Módosítás</b> lehetőséget, távolítsa el az <b>aiku-</b> helyszínt a <b>Ships from</b> mezőből, és mentse.

A termékeinket csak azokba az országokba értékesítjük, amelyeket az Ön piacai tartalmaznak. Az az ország, amelyet egyik piaca sem fed le, a vevő számára elfogyottként jeleníti meg őket.

## Saját szállítási díjak használata

A vevői az <b>AW Standard</b> helyett az Ön saját szállítási díját is fizethetik a termékeinkre, például ha egy rendelési érték fölött ingyenes szállítást kínál.

1. A Shopify-adminban nyissa meg a <b>Markets</b> oldalt, majd minden piacot, amelyre értékesít, majd a <b>Szállítás</b> menüpontot. Módosítsa mindegyik díját, és győződjön meg arról, hogy a <b>Ships from</b> tartalmazza az <b>aiku-</b> helyszínt. Enélkül a vevői nem látnak szállítást a termékeinkre.
2. A csatornája <b>Beállítások</b> oldalán, a <b>Szállítás</b> alatt kapcsolja be a <b>Saját szállítási díjak használata</b> lehetőséget. Néhány percen belül kikapcsoljuk az <b>AW Connect shipping</b> profil minden <b>AW Standard</b> díját, és kikapcsolva tartjuk őket, amikor az áraink változnak.
3. Adjon le egy tesztrendelést az egyik termékünkkel, hogy a pénztárban csak az Ön díjait lássa.

Az, amit minden rendelésért számlázunk Önnek, nem változik: továbbra is a saját szállítási díjunkat számláljuk. Kapcsolja ki a beállítást, hogy az <b>AW Standard</b> újra megjelenjen.

## Az Ön saját készlete a termékeinkből

A szállítási profilunkban lévő termékek csak az <b>aiku-</b> helyszínről szállítanak, ezért a Shopify nem küldi őket az Ön saját helyszíneiről. Ha a termékeink közül tart készleten Ön is, például egy vevő által Önnek visszaküldött, nem használt tételt, listázza őket az áruházában külön termékként, és az ilyen rendeléseket maga küldje.

## Ellenőrizze maga

Tegye ezt, ha a termékeink elfogyottként jelennek meg az áruházában, vagy a pénztár nem mutat rájuk szállítási díjat.

1. A Shopify-adminban nyissa meg a <b>Beállítások</b> oldalt.
2. Nyissa meg a <b>Shipping and delivery</b> oldalt.
3. Keresse meg az <b>AW Connect shipping</b> profilt az alkalmazásunk alatt. Az <b>aiku-</b> helyszínről kell szállítania, és fel kell sorolnia a termékeinket.
4. Ha hiányzik, vagy egy termék nincs benne, várjon egy napot: minden áruházat minden éjjel ellenőrzünk. Ha nem jön vissza, vegye fel velünk a kapcsolatot.

<!-- screenshot: Shopify Shipping and delivery, the AW Connect shipping profile under the app, with the aiku-awd location -->

A Shopify időnként módosítja a menüit, ezért a nevek kissé eltérhetnek az Ön adminjában.

## Ha valami nem működik

**A termékeink elfogyottként jelennek meg a Shopify-ban.** Ellenőrizze az <b>AW Connect shipping</b> profilt a fentiek szerint, és azt, hogy a vevő országa szerepel-e valamelyik piacán. Azt is ellenőrizze, hogy a termék csatlakoztatva van-e: a <b>Termékeim</b> oldalon zöld kézfogást kell mutatnia. Lásd: [Termékek kezelése a Shopify-on](/docs/managing-products-on-shopify).

**Feltöltési hiba: „No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent”.** Hiányzik az <b>aiku-</b> helyszín. Nyissa meg a csatornát. Ha látja a <b>Kattintson ide a telepítéshez</b> gombot, nyomja meg, és telepítse az alkalmazást a Shopify-ban. Ha a csatorna a <b>Csatorna visszaállítása</b> gombot mutatja, használja azt a helyszín újbóli létrehozásához.

**Naplóüzenet: „The specified inventory item is not stocked at the location”.** A Shopify-beli termék nincs raktáron az <b>aiku-</b> helyszínen, például mert a Shopify-ban egy másik helyszínre helyezték át. Kapcsolja össze újra a terméket a <b>Termékeim</b> oldalon a <b>Kapcsolódjon más termékhez</b> gombbal.

**A rendelések nem érkeznek meg hozzánk.** A Shopify csak az <b>aiku-</b> helyszínen készletezett tételekre küld nekünk rendeléseket. Ha a termék az Ön saját helyszínén volt készleten, a Shopify azt várja, hogy Ön küldi el. Lásd: [A Shopify-rendelései és azok állapota](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Hová kattintson</strong>
<ul>
<li><b>A szállítási profilunk ellenőrzése:</b> Shopify-admin → <b>Beállítások</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Piaconkénti szállítás:</b> Shopify-admin → <b>Markets</b> → az Ön piaca → <b>Szállítás</b>.</li>
<li><b>A csatorna ellenőrzése:</b> <b>Csatornák</b> → a Shopify-áruháza → a neve mellett lévő három ikon.</li>
</ul>
</aside>
