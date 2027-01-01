---
title: Termékek kezelése a Manual/API csatornán
summary: Adja hozzá az értékesített termékeket a Termékeim oldalhoz egy Manual/API csatornán, importálja őket táblázatból vagy másik csatornából, töltse le a termékadatait és képeit, és távolítsa el azokat a termékeket, amelyeket már nem értékesít.
date: 2026-09-25
source_date: 2026-09-25
tags: manuális, api, termékeim, portfólió, termékek hozzáadása, importálás, csv, képek
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
A <b>Termékeim</b> azoknak a termékeknek a listája, amelyeket egy csatornán értékesít. Nyissa meg a Manual/API csatornája alatt, és nyomja meg a <b>Termékek hozzáadása</b> gombot, hogy termékeket válasszon a katalógusunkból. A Manual/API csatornán semmi nem töltődik fel sehová: a lista az Ön saját használatára és az API-hoz szolgál. A rendelések kézi leadásához nincs rá szüksége. Egy termék értékesítésének megszüntetéséhez nyomja meg a sorában az <b>X</b> gombot.
</aside>

## A Termékeim megnyitása

Lépjen a menüben a Manual/API csatornájára, és nyissa meg a <b>Termékeim</b> oldalt. Megnyomhatja az <b>Összes megtekintése</b> gombot is a csatorna oldalának <b>Termékek</b> dobozán.

Ha a lista üres, az oldal ezt mondja: <b>Nincsenek tételek a portfóliójában</b>, és megjelenít egy <b>Termék hozzáadása</b> gombot.

Minden termék sora mutatja a képet, a nevet és a kódot, a nálunk lévő készletet (<b>Készletek:</b>), a súlyt, az Ön árát (<b>Ár:</b>) és az ajánlott fogyasztói árat (<b>Ajánlott fogyasztói ár:</b>).

## Termékek hozzáadása

1. Nyomja meg a <b>Termékek hozzáadása</b> gombot.
2. Megnyílik a <b>Termékek hozzáadása a termékhez</b> ablak.
3. Válassza ki, mi alapján keres: a <b>Termék</b> a termékneveket és kódokat keresi, a <b>Kategória</b>, az <b>Alkategória</b> és a <b>Termékcsalád</b> az ilyen nevű csoportban lévő termékeket találja meg.
4. Írjon a keresőmezőbe, és jelölje be a kívánt termékeket.
5. Nyomja meg a <b>Hozzáadás … products and close</b> gombot. A szám azt jelzi, hány terméket jelölt be.

<!-- screenshot: the Add products window with the Product / Department / Sub-department / Family filter and the Add products and close button -->

Ezt látja: <b>Portfóliók sikeresen hozzáadva</b>, és a termékek megjelennek a listában.

## Sok termék hozzáadása egyszerre

### Táblázatból

1. Nyomja meg a <b>Termékek hozzáadása</b> melletti feltöltés gombot (az elemleírás: <b>Importálás xlsx fájlból</b>).
2. A <b>Tömeges portfóliók importálása</b> ablakban nyomja meg a <b>Sablon letöltése (.xlsx)</b> gombot.
3. Töltse ki a <b>sku</b> oszlopot a termékkódjainkkal, soronként eggyel. A <b>title</b> oszlop nem kötelező.
4. Töltse fel a fájlt.

A sorokat kihagyjuk, ha a kód nem létezik az áruházunkban, vagy a termék nem eladó. A feltöltési előzmények megmutatják, mi lett hozzáadva és mi nem sikerült.

### Másik csatornából

Ha már vannak termékei egy másik csatornán, átmásolhatja őket. Nyomja meg a <b>Termékek hozzáadása</b> melletti hárompontos gombot. A <b>Portfólió klónozása a csatornából:</b> alatt válassza ki a csatornát, amelyből másolni szeretne. A zárójelben lévő szám azt jelzi, hány terméke van. A másolás a háttérben fut, és az oldal újratöltődik, amikor kész.

## Termékek keresése a listában

Használja a keresőmezőt, vagy a lista fölötti szűrőgombokat:

- <b>Csak eladó</b>: termékek, amelyeket most megrendelhet.
- <b>Nem eladó</b>: termékek, amelyeket jelenleg nem értékesítünk.
- <b>Megszűnt</b>: termékek, amelyeket többé nem értékesítünk.
- <b>Nincs raktáron</b>: termékek, amelyekből jelenleg nincs készlet.

Az áthúzott doboz ikon azt jelenti, hogy a termék megszűnt. Az elemleírása ezt mondja: <b>Ez a termékcsalád megszűnt. Kérjük, távolítsa el ezt a tételt.</b> Az áthúzott pénz ikon azt jelenti: <b>Ez a termékcsalád jelenleg nem eladó</b>. Vegye le ezeket a termékeket a saját weboldaláról, hogy a vevői ne tudják megrendelni őket.

## Termékadatok és képek a weboldalához

A Manual/API csatornán nem töltünk fel termékeket a weboldalára. Az adatokat innen szerezheti meg:

- <b>CSV-fájl</b>: letölti a terméklistáját az árakkal, készlettel és leírásokkal.
- A <b>CSV-fájl</b> melletti hárompontos gomb megnyitja az <b>Exportálási beállítások</b> ablakot. Válassza ki az oszlopokat, a <b>Termék állapota</b> és a <b>Termék eladási állapota</b> értékét, majd nyomja meg a <b>Bővített tulajdonságok exportálása</b> gombot. Jelölje be a <b>Csomagok belefoglalása</b> lehetőséget a csomagjai hozzáadásához.
- <b>Képek</b>: előkészíti a termékei képeinek letöltését. Amikor elkészült, nyomja meg a <b>Képek letöltése</b> gombot. A hivatkozás csak korlátozott ideig működik, amelyet a gomb elemleírása mutat.
- Az API-n keresztül a rendszere ugyanezt a listát olvashatja, és CSV- vagy JSON-adatfolyamként letöltheti. Lásd: [A Manual/API csatorna](/docs/manual-and-api-channel).

A készlet és az árak változnak. Töltse le újra a listát, vagy olvassa az API-n keresztül, elég gyakran ahhoz, hogy a weboldala naprakész legyen.

## Termék eltávolítása

Nyomja meg a termék sorában az <b>X</b> gombot (az elemleírás: <b>Termék eltávolítása a listából</b>). A termék kikerül a listájából. A már leadott rendelések nem változnak. Később a <b>Termékek hozzáadása</b> gombbal újra hozzáadhatja.

## Ha valami nem működik

- <b>Nem találok egy terméket a Termékek hozzáadása ablakban.</b> Ellenőrizze, hogy a megfelelő lapon keres-e: a <b>Termék</b> termékneveket és kódokat keres, a <b>Termékcsalád</b> és a <b>Kategória</b> csoportneveket. Az ablak nem mutatja azokat a termékeket, amelyek már a listájában vannak, a nem eladó termékeket és a megszűnt termékeket.
- <b>A táblázat feltöltése kihagyott sorokat "Az SKU nem található ebben a boltban" üzenettel.</b> A <b>sku</b> oszlopban lévő kód nem egyike a termékkódjainknak ezen a weboldalon. Másolja a kódot pontosan úgy, ahogyan a terméken látszik.
- <b>A táblázat feltöltése kihagyott sorokat "A termék nem eladó" üzenettel.</b> Ezt a terméket jelenleg nem értékesítjük. Hagyja ki.
- <b>Egy termék megszűntként vagy nem eladóként jelenik meg.</b> Nem rendelhető meg. Távolítsa el a saját weboldaláról és a <b>Termékeim</b> közül.
- <b>Egy termék elfogyott.</b> A listájában marad. Az <b>Nincs raktáron</b> szűrővel megtalálhatja ezeket a termékeket, és elrejtheti őket a weboldalán, amíg vissza nem térnek.
- <b>A képletöltési hivatkozás már nem működik.</b> A hivatkozás lejár. Nyomja meg újra a <b>Képek</b> gombot egy új készítéséhez.
- <b>A termékeim nincsenek a weboldalamon.</b> A Manual/API csatornáról soha nem töltünk fel. Töltse be őket saját maga a CSV-letöltéssel vagy az API-val. Ha az <b>Értékesítési csatorna hozzáadása</b> oldalon látható platformon értékesít, például Shopifyon, WooCommerce-en, eBay-en vagy TikTok Shopon, csatlakoztassa azt a platformot önálló csatornaként, és a termékeket feltöltjük Ön helyett.
