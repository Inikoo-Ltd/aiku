---
title: A Manual/API csatorna
summary: Hozzon létre Manual/API csatornát, hogy saját weboldaláról, piactérről vagy alkalmazásból értékesítsen, a rendeléseket kézzel adja le, vagy az API-nkon keresztül küldje el nekünk.
date: 2027-01-02
source_date: 2027-01-02
tags: manuális, api, értékesítési csatorna, saját weboldal, api-token, integráció
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/166a397ba5387bb6c37941df5ffd6c27.mp4
---

<aside class="tldr">
Akkor használjon <b>Manual/API</b> csatornát, ha az Ön áruháza nem szerepel azon a platformokon, amelyekhez csatlakozni tudunk, vagy ha a rendeléseket maga szeretné begépelni. Lépjen a <b>Csatornák</b> menüpontba, nyomja meg az <b>Értékesítési csatorna hozzáadása</b> gombot, majd a <b>Manual/API</b> kártyán a <b>Létrehozás</b> gombot, és adjon nevet a csatornának. Ezután adja hozzá a termékeket a <b>Termékeim</b> listához, vegye fel a vevőit <b>Végügyfelek</b> közé, és hozzon létre nekik rendeléseket kézzel vagy az API-n keresztül.
</aside>

## Mikor érdemes Manual/API csatornát használni

A Manual/API csatorna nincs összekötve egyetlen áruházzal sem. Semmi sem kerül fel egy weboldalra, és a rendelések sem érkeznek meg maguktól. Akkor használja, ha:

- Saját weboldalon, olyan piactéren, amelyhez nem csatlakozunk, közösségi médiában vagy telefonon értékesít, és minden rendelést Ön szeretne elküldeni nekünk.
- Saját rendszere vagy fejlesztője van, és a rendeléseket az API-nkon keresztül szeretné elküldeni.

Ha az áruháza olyan platformon van, amely megjelenik az <b>Értékesítési csatorna hozzáadása</b> oldalon, például Shopify, WooCommerce, eBay vagy TikTok Shop, akkor inkább azt a platformot csatlakoztassa. Így a termékek feltöltése automatikus, a rendelések pedig maguktól beérkeznek.

Több Manual/API csatornája is lehet, például weboldalanként egy.

## A csatorna létrehozása

1. Nyissa meg a <b>Csatornák</b> menüpontot. Megjelenik az <b>Értékesítési csatornák</b> listája.
2. Nyomja meg az <b>Értékesítési csatorna hozzáadása</b> gombot. Az oldalon ez áll: <b>Válassza ki a létrehozni kívánt csatornát</b>.
3. A <b>Manual/API</b> kártyán nyomja meg a <b>Létrehozás</b> gombot.
4. Megnyílik a <b>Manuális platform létrehozása</b> ablak. Írja be a csatorna nevét, például a weboldala nevét. A név legfeljebb 28 karakter lehet.
5. Nyomja meg a <b>Létrehozás</b> gombot.

<!-- screenshot: the Add Sales Channel page with the Manual/API card and its Create button, and the Create platform manual window -->

Megjelenik a <b>Manuális áruháza létrejött.</b> üzenet, és megnyílik a csatorna oldala.

Minden csatornának saját névre van szüksége. Ha a nevet az Ön egy másik csatornája már használja, az ablak hibát jelez. Válasszon másik nevet.

## A csatorna oldala

A csatorna oldalának címe a csatorna neve, a fejléce pedig <b>Manuális/API rendeléskezelés</b>. Három mezőt mutat, mindegyikben egy <b>Összes megtekintése</b> hivatkozással:

- <b>Rendelések</b>: az ebben a csatornában leadott rendelések.
- <b>Végügyfelek</b>: azok, akiknek a rendeléseket küldi.
- <b>Termékek</b>: a <b>Termékeim</b> listában szereplő termékek.

A menüben, a csatorna neve alatt a következőket találja:

- <b>Kosarak</b>: a megkezdett, de még ki nem fizetett rendelések.
- <b>Termékeim</b>: az ebben a csatornában értékesített termékek. Lásd: [Termékek kezelése a Manual/API csatornán](/docs/managing-products-on-the-manual-channel).
- <b>Végügyfelek</b>: az Ön vevői. Lásd: [Végügyfelek kezelése](/docs/managing-clients).
- <b>Rendelések</b>: a leadott rendelések. Lásd: [Rendelések kézi leadása](/docs/placing-orders-manually).
- <b>API</b>: tokenek és dokumentáció a saját rendszer csatlakoztatásához. Ugyanezt az oldalt nyitja meg a csatorna oldalának tetején, az <b>Módosítás</b> mellett található <b>API</b> gomb. Ha az ablak keskeny, vagy a csevegés az oldal mellett van megnyitva, a menü csak ikonokat mutathat, nevek nélkül: használja a gombot, vagy keresse a csatlakozódugó ikont.

A megszokott munkamenet:

1. Adja hozzá az értékesített termékeket a <b>Termékeim</b> listához a <b>Termékek hozzáadása</b> gombbal. Az API-hoz ez szükséges. A saját kezűleg begépelt rendeléseknél nem kötelező: a kosárban bármelyik termékünket kiválaszthatja.
2. Amikor rendelést kap, nyissa meg a <b>Végügyfelek</b> oldalt, keresse meg a vevőjét, vagy vegye fel újként.
3. A végügyfél oldalán nyomja meg a <b>Rendelés létrehozása</b> gombot, adja hozzá a termékeket és a mennyiségeket, majd fizesse ki.

## A név módosítása vagy a csatorna bezárása

A csatorna átnevezéséhez nyomja meg a <b>Módosítás</b> gombot a csatorna oldalán, és írja át a <b>Áruház neve</b> mezőt.

A csatorna bezárásához lépjen a <b>Csatornák</b> oldalra, és nyomja meg a bezárás gombot a <b>Művelet</b> oszlopban (az elemleírás: <b>Csatorna bezárása</b>). A <b>Lezárja ezt a csatornát?</b> ablak leírja, mit jelent a bezárás; írja be a csatorna nevét, és nyomja meg a <b>Csatorna bezárása</b> gombot. A bezárt csatorna eltűnik a menüből. A korábbi rendelések és számlák megmaradnak.

## Saját rendszer csatlakoztatása az API-val

Az API lehetővé teszi, hogy weboldala vagy alkalmazása önállóan elvégezze azt, amit Ön a csatorna oldalain: lekérdezze a termékkatalógusunkat élő árakkal, termékeket adjon hozzá a <b>Termékeim</b> listához, végügyfeleket hozzon létre és módosítson, rendeléseket hozzon létre, termékeket adjon hozzájuk, beküldje, és nyomon kövesse őket. A <b>Termékeim</b> listát CSV- vagy JSON-hírfolyamként is letöltheti, hogy a termékeket betöltse a saját weboldalára. Mindkét hírfolyam tartalmazza az egyes termékek biztonsági adatait is: uniós felelős személy, gyártó, figyelmeztetések, használati útmutató és hivatkozások a biztonsági dokumentumokra. Lásd: [Termékadatok és képek exportálása](/docs/exporting-product-data).

Nyissa meg az <b>API</b> menüpontot a csatornája alatt. Az oldalon ezek a fülek vannak:

- <b>Áttekintés</b>: a csatlakozás menete, az API alapcíme és az <b>API-dokumentáció</b> gomb. A dokumentáció minden végpontot példákkal együtt felsorol.
- <b>API-tokenek</b>: az ehhez a csatornához tartozó tokenek.
- <b>API-hívások</b>: a rendszere által küldött kérések.
- <b>Előzmények</b>: a fiókján végrehajtott módosítások.

Kezdje a végügyfelekkel: minden API-n keresztül leadott rendelés egy végügyfélhez tartozik, ezért a rendszere először a végügyfelet hozza létre. A [Végügyfelek létrehozása az API-val](/docs/creating-clients-with-the-api) című útmutatóban teljes példakérést és -választ, az összes mezőt, és az egyes hibák jelentését is megtalálja.

### Token igénylése

1. Nyomja meg az <b>API-token generálása</b> gombot.
2. Ha a token csak adatok olvasására szolgál, jelölje be a <b>Csak olvasható (rendelések nem hozhatók létre, nem módosíthatók és nem küldhetők be)</b> négyzetet.
3. Nyomja meg a <b>Kattintson a generáláshoz</b> gombot.
4. Másolja ki a tokent a másolás ikonnal, és tárolja biztonságos helyen. Az ablakban ez áll: <b>Tárolja ezt a tokent biztonságos helyen, később már nem fogja látni.</b> A tokenlistában látható rövid címke csak név, nem maga a token.

A tokent minden kéréssel küldje el az <b>Authorization: Bearer</b> fejlécben, utána a tokenjével. Minden token egy csatornához tartozik: a rendszere által létrehozott termékek, végügyfelek és rendelések ebbe a csatornába kerülnek. Ha azt szeretné, hogy egy token ne működjön tovább, törölje az <b>API-tokenek</b> fülön.

<!-- screenshot: the API page Overview tab with the API documentation and Generate API token buttons -->

### Először próbálja ki a tesztkörnyezetben

Az <b>Áttekintés</b> fülön található a <b>Staging tükör megnyitása</b> gomb is. A staging az oldal különálló másolata, ahol valódi rendelések és fizetések nélkül tesztelhet. Jelentkezzen be ugyanazzal az e-mail-címmel és jelszóval. A staging minden vasárnap 03:00 UTC-kor friss másolattal áll vissza, ami törli az ott létrehozott adatokat. Az éles oldal tokenjei a stagingen nem működnek: a stagingen generáljon külön tokent, és minden visszaállítás után újat. A staging alapcíme az <b>Áttekintés</b> fülön látható.

Ha valódi pénz nélkül szeretné kifizetni a staging rendeléseket, töltsön fel tesztegyenleget: a stagingen nyissa meg a <b>Feltöltés</b> menüpontot, adjon meg egy összeget, és fizessen a fizetési oldalon látható tesztkártyával. Ott soha ne használjon valódi kártyát. Nem történik pénzlevonás, az egyenleg csak a stagingen létezik, és a valódi egyenlege nem változik. Az ezután a staging API-n keresztül beküldött rendeléseket a rendszer ebből az egyenlegből fizeti ki. A visszaállítás törli a tesztegyenleget, ezért minden visszaállítás után töltse fel újra.

A stagingen leadott rendeléseket a raktár nem válogatja össze és nem küldi el. Ha ki szeretné próbálni, hogyan adja vissza az API a feladott rendelést a követési adataival, fizessen ki egy staging rendelést, várja meg, amíg a státusza <b>Raktárban</b> lesz, majd küldje el a <code>PATCH dropshipping/order/{id}/dispatch-test</code> kérést a staging alapcímére a staging tokenjével. A rendelés végigmegy a válogatáson és a csomagoláson, és <b>Feladva</b> állapotban tér vissza a <code>TEST-</code> és a rendelésszám alkotta tesztkövetési számmal. Semmi sem kerül kiszállításra, nem hívunk fuvarozót, az éles oldalon semmi sem változik, és ez a hívás csak a stagingen működik. Próbálja ki a következő visszaállítás előtt, mert az törli. Az élő oldalon lévő chatben írja meg nekünk, mi működött, és mi hiányzott: a chat az éles oldalon van, így a visszajelzése a visszaállítás után is megmarad.

A többi végkimenetel kipróbálásához küldje el a <code>{"outcome": "partial"}</code> vagy a <code>{"outcome": "cancelled"}</code> értéket ugyanennek a hívásnak a törzsében. A <code>partial</code> az első tételt hiányzónak jelöli, a többit pedig feladja, ezért a rendelésnek legalább két tételsorból kell állnia. A <code>cancelled</code> törli a rendelést, és a kifizetett összeget visszateszi a staging egyenlegére. <code>outcome</code> nélkül a teljes rendelés feladásra kerül.

Amit az API egy rendelésről visszaad:

- <code>state</code>: <code>creating</code> (még nincs beküldve), <code>submitted</code>, <code>in_warehouse</code> (válogatásra vár), <code>handling</code> (válogatás alatt), <code>handling_blocked</code> (a válogatás egy hiányzó tétel miatt megállt: csapatunk felveszi Önnel a kapcsolatot vagy pótolja, utána a válogatás folytatódik), <code>picked</code>, <code>packing</code>, <code>packed</code>, <code>finalised</code> (számlázva, indulásra kész), <code>dispatched</code> vagy <code>cancelled</code>. Külön „felfüggesztve” állapot nincs: ehhez a <code>handling_blocked</code> áll a legközelebb, a ki nem fizetett rendelés pedig <code>submitted</code> marad.
- <code>pay_status</code>: <code>unpaid</code>, <code>paid</code>, <code>no_need</code> (nincs mit fizetni) vagy <code>unknown</code>.
- A <code>transactions</code> minden sora: <code>quantity_ordered</code>, majd a rendelés feladása után <code>quantity_dispatched</code>. Az a sor, amelyet nem tudtunk elküldeni, a rendeltnél kisebb mennyiséggel kerül feladásra: a különbség az, ami nem volt raktáron. A <code>quantity_cancelled</code> akkor kerül beállításra, ha a teljes rendelést töröljük. Ha a rendelés beküldése után módosítunk egy sort, a <code>quantity_ordered</code> az új mennyiséget mutatja. A <code>quantity_fail</code> értéke az API-n keresztül leadott rendeléseknél 0.
- <code>shipments</code>: szállítmányonként egy bejegyzés, a <code>shipper_label</code> (a fuvarozó), a <code>tracking_number</code>, a <code>trackings</code> és a <code>tracking_urls</code> mezőkkel. A rendelés egyszer kerül feladásra, ezért egy későbbi résznek nincs második szállítmánya.

### Hogyan fizetjük az API-rendeléseket

Amikor a rendszere beküld egy rendelést, először a fiókja egyenlegéből, majd a mentett kártyáiból fizetjük ki. Kezdés előtt adjon hozzá egy kártyát. Ha már van tokenje, a menüben megjelenik a <b>Mentett kártyák</b> menüpont. Amíg nincs mentett kártya, az API oldalon ez áll: <b>Még nincsenek mentett kártyái.</b>, mellette a <b>Kártya hozzáadása</b> gombbal.

Ha sem az egyenlege, sem a kártyái nem fedezik a rendelést, a rendelés <b>Nem fizetett</b> jelölést kap, és nem kerül a raktárba. Töltse fel az egyenlegét a <b>Feltöltés</b> gombbal, nyissa meg a rendelést, és nyomja meg a <b>Fizessen … egyenleggel</b> gombot. A gomb akkor jelenik meg, ha az egyenlege fedezi a fizetendő összeget.

## Ha valami nem működik

- <b>A név már foglalt, amikor létrehozom a csatornát.</b> Egy másik nyitott csatornája már ezt a nevet használja. Írjon be másik nevet. A bezárt csatorna neve újra felhasználható.
- <b>A rendeléseim nem érkeznek meg maguktól.</b> A Manual/API csatorna soha nem gyűjt rendeléseket egy weboldalról. Hozza létre őket a végügyfél oldalán, vagy küldje el a rendszeréből az API-n keresztül. Ha olyan platformon értékesít, amely megjelenik az <b>Értékesítési csatorna hozzáadása</b> oldalon, csatlakoztassa azt a platformot önálló csatornaként.
- <b>A termékeim nincsenek fenn a weboldalamon.</b> A Manual/API csatornáról semmit sem töltünk fel. Töltse be őket Ön a weboldalára a <b>Termékeim</b> oldalon található CSV-letöltéssel vagy az API-n keresztül.
- <b>Elvesztettem az API-tokenemet.</b> Nem jeleníthető meg újra. Generáljon új tokent, állítsa be a rendszerében, és törölje a régit.
- <b>Az API nem hajlandó végügyfelet létrehozni.</b> A címet egy <b>address</b> objektumban küldje el, az országot pedig ISO-kódként a <b>country_code</b> mezőben, például <b>GB</b>. Lásd: [Végügyfelek létrehozása az API-val](/docs/creating-clients-with-the-api).
- <b>Az API azt válaszolja, hogy nem hozhatok létre és nem módosíthatok rendeléseket.</b> A token csak olvasható. Generáljon olyan tokent, amelynél a <b>Csak olvasható</b> nincs bejelölve.
- <b>Az API rövid időre elutasítja a kéréseimet.</b> Minden token percenként legfeljebb 120 kérést küldhet. Lassítsa a rendszerét, és egy perc múlva próbálja újra.
- <b>Az API ezt mondja: „This order has no products yet”.</b> Adjon legalább egy terméket a rendeléshez, mielőtt beküldi.
- <b>Az API ezt mondja: „Unable to find related portfolio item”.</b> Az API-n keresztül a rendeléshez a terméket a <b>Termékeim</b> listabeli tétele alapján adja hozzá, nem magával a termékkel. Először adja hozzá a terméket a <b>Termékeim</b> listához, és annak a tételnek az azonosítóját használja.
- <b>Az API azt mondja, hogy ugyanezzel a termékkel már létezik másik tranzakció.</b> A termék már szerepel a rendelésen. Ahelyett, hogy újra hozzáadná, módosítsa annak a sornak a mennyiségét.
- <b>Az API azt mondja, hogy a rendelés „is already in the 'submitted' state and cannot be updated”.</b> A beküldött rendeléseket az API-n keresztül nem lehet módosítani vagy törölni. Ha a rendelést meg kell változtatni, kérdezzen minket a weboldalunkon lévő chatben.
- <b>Az API-n leadott rendelésem Nem fizetett állapotú.</b> Az egyenlege és a mentett kártyái nem fedezték. Töltse fel az egyenlegét, nyissa meg a rendelést, és nyomja meg a <b>Fizessen … egyenleggel</b> gombot, valamint ellenőrizze, hogy a mentett kártyája még érvényes-e.
