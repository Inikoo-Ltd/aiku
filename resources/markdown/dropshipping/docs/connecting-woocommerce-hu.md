---
title: A WooCommerce-áruház csatlakoztatása
summary: Kapcsolja össze a WooCommerce-áruházát a dropshipping fiókjával, javítsa ki a csatlakozás közben látható üzeneteket, és csatlakoztasson újra egy olyan áruházat, amely nem válaszol.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, wordpress, értékesítési csatorna, csatlakozás, api-kulcsok
category: sales-channels
series: woocommerce
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/04e74bbae1750bef3e60a615e44bc096.mp4
---

<aside class="tldr">
Lépjen a <b>Csatornák</b> pontra, nyomja meg az <b>Értékesítési csatorna hozzáadása</b> gombot, majd a Woocommerce kártyán a <b>Csatlakozás</b> gombot. Írjon be egy nevet az áruházának, és nyomja meg a <b>Következő</b> gombot. Írja be az áruháza címét, nyomja meg az <b>Áruház engedélyezése</b> gombot, hagyja jóvá alkalmazásunkat a WooCommerce-ben, térjen vissza, és nyomja meg a <b>Következő</b> gombot. Ha a tárhelye blokkolja az automatikus kulcsokat, a kulcsokat létrehozhatja a WooCommerce-ben, és saját maga is beillesztheti.
</aside>

## Mielőtt elkezdi

Ezeket ellenőrizze előbb a WordPress-oldalán. A sikertelen csatlakozások többsége ezek egyikéből ered.

- A WooCommerce telepítve és aktív.
- Az áruháza címe <b>https://</b> előtaggal kezdődik. Érvényes SSL-tanúsítvány nélküli áruházakhoz nem csatlakozunk.
- A WordPressben a <b>Settings</b>, <b>Permalinks</b> nincs <b>Plain</b> értékre állítva. Plain permalinkek esetén a WooCommerce API nem található.
- A biztonsági bővítménye, tűzfala vagy a Cloudflare nem blokkolja a <b>/wp-json/</b> címre irányuló kéréseket. Ezen a címen keresztül kommunikálunk az áruházával.
- Be tud jelentkezni a WordPress-adminba rendszergazdaként. Erre szüksége van a kapcsolat jóváhagyásához.
- Nem kötelező, de hasznos: csatlakozás előtt állítsa be a kívánt súlymértékegységet a WooCommerce-ben (<b>Settings</b>, <b>Products</b>). Csatlakozáskor beolvassuk, és a termékek súlyát ebben a mértékegységben küldjük.

A WooCommerce az összes dropshipping weboldalunkon elérhető. Azon a weboldalon csatlakoztassa, ahol a dropshipping fiókja van.

## Az áruház csatlakoztatása

1. Nyissa meg a menüben a <b>Csatornák</b> pontot. Az <b>Értékesítési csatornák</b> oldal felsorolja a már meglévő csatornáit.
2. Nyomja meg az <b>Értékesítési csatorna hozzáadása</b> gombot.
3. Keresse meg a <b>Woocommerce</b> kártyát, és nyomja meg a <b>Csatlakozás</b> gombot. Megnyílik egy ablak.
4. A <b>WooCommerce-fiók neve</b> mezőbe írjon be egy nevet az áruházának, például az üzlete nevét. A név kötelező, és ezt a nevet látja majd a csatornalistában. Nyomja meg a <b>Következő</b> gombot.
5. A <b>Hitelesítési beállítások</b> alatt írja be az áruháza teljes címét, például <b>https://mystore.com</b>. Nyomja meg az <b>Áruház engedélyezése</b> gombot.
6. Először ellenőrizzük, hogy az áruháza válaszol-e. Ha igen, új lap nyílik a WordPress-oldalán. Ha a WordPress kéri, jelentkezzen be.
7. A WooCommerce megmutatja, hogy az <b>AW Connect</b> <b>Read/Write</b> hozzáférést kér. Ellenőrizze, hogy a megfelelő áruházba van-e bejelentkezve, majd nyomja meg a <b>Jóváhagyás</b> gombot.
8. A lap rövid üzenetet mutat, és magától bezárul. Térjen vissza a dropshipping fiókjában lévő ablakhoz, és nyomja meg a <b>Következő</b> gombot.
9. Ezt látja: <b>Csatlakozva!</b> Nyomja meg az <b>OK</b> gombot.

<!-- screenshot: the Woocommerce connect window, Authentication Settings step with the store address box and the Auth Store button -->

<!-- screenshot: the WooCommerce approval page with AW Connect asking for Read/Write access and the Approve button -->

Minden lépést fejezzen be egy órán belül. Ezután elfelejtjük a névet és a kulcsokat, amelyekkel elkezdte, és a <b>Csatlakozás</b> gombtól újra kell kezdenie.

Ha a böngészője blokkolja az új lapot, a jóváhagyó oldal ugyanabban a lapon nyílik meg, és elhagyja a csatlakozási ablakot. Engedélyezze a felugró ablakokat weboldalunkon, majd kezdje újra a <b>Csatlakozás</b> gombtól.

## Ha az áruháza nem tudta elküldeni a kulcsokat

Jóváhagyáskor a WooCommerce a tárhelyéről elküldi az új kulcsokat a szervereinknek. Néhány tárhelyszolgáltató ezt blokkolja. Ilyenkor ezt látja: <b>Az üzlete jóváhagyta a csatlakozást, de nem tudta elküldeni nekünk a kulcsokat</b>, a <b>Következő</b> pedig ezt mondja: <b>Még nem csatlakoztál</b>.

Még mindig csatlakozhat a kulcsok saját kezű beillesztésével:

1. A WordPressben lépjen a <b>WooCommerce</b>, <b>Settings</b>, <b>Advanced</b>, <b>REST API</b> pontra.
2. Adjon hozzá egy kulcsot. Adjon neki tetszőleges leírást, válassza ki a rendszergazda felhasználóját, és állítsa a <b>Permissions</b> értékét <b>Read/Write</b> értékre. Generálja a kulcsot.
3. Másolja ki a <b>Consumer key</b> értékét (ck_ előtaggal kezdődik) és a <b>Consumer secret</b> értékét (cs_ előtaggal kezdődik). A WooCommerce a titkos kulcsot csak egyszer mutatja meg.
4. A dropshipping fiókjában lévő Woocommerce ablakban győződjön meg arról, hogy az áruháza címe még ott van a címmezőben.
5. Nyomja meg az <b>Az üzletem nem tudta elküldeni a kulcsokat, beillesztem őket</b> gombot.
6. Illessze be a kulcsot és a titkos kulcsot, és nyomja meg a <b>Kulcsok használata</b> gombot.

<!-- screenshot: the Authentication Settings step with the manual keys section open, showing the ck_ and cs_ boxes and the Use these keys button -->

## Csatlakozás után

Az áruháza most megjelenik az <b>Értékesítési csatornák</b> oldalon. Kattintson a nevére a csatorna irányítópultjának megnyitásához. Itt látja a <b>Rendelések</b>, a <b>Végügyfelek</b> és a <b>Termékek</b> dobozt. Termékek hozzáadásához nyomja meg az <b>Összes megtekintése</b> gombot a <b>Termékek</b> alatt. Lásd: [Termékek kezelése a WooCommerce-ben](managing-products-on-woocommerce).

Csatlakozáskor két webhookot is hozzáadunk az áruházához: egyet az új rendelésekhez és egyet a törölt termékekhez. Ne törölje őket a WooCommerce-ben, a <b>Settings</b>, <b>Advanced</b>, <b>Webhooks</b> alatt. Nélkülük az új rendelések nem érkeznek meg azonnal hozzánk.

Azokat a rendeléseket importáljuk, amelyek ki vannak fizetve, a WooCommerce-ben <b>Feldolgozás</b> állapotúak, és van szállítási országuk. Ha egy rendelés hiányzik, nyomja meg a <b>Rendelések lekérése</b> gombot a csatorna irányítópultján. Ellenőrzi az áruházát az elmúlt 14 nap azon rendeléseire, amelyek még nem érkeztek meg hozzánk.

Az <b>Értékesítési csatorna kezelése</b> gombbal módosíthatja az áruház nevét, a készletbeállításait és az új termékekre vonatkozó árszabályát.

## Ugyanazon áruház újracsatlakoztatása

Ha törli a WooCommerce-csatornáját, majd később ugyanazt az áruházcímet újra csatlakoztatja, ugyanazt a csatornát hozzuk vissza a termékeivel és rendeléseivel együtt. Nem nulláról indul.

## Ha az áruháza nem válaszol

Rendszeresen ellenőrizzük a csatlakoztatott áruházát. Ha az áruháza nem válaszol, vagy a kulcsok nem működnek tovább, a csatorna ezt mutatja: <b>A csatornája még nincs csatlakoztatva a platformhoz</b>. Fölötte láthatja az áruháza által küldött hibaüzenetet. Amíg ez látszik, a terméklistája el van rejtve, és nem tölthet fel termékeket az áruházába.

A javításhoz:

1. Győződjön meg arról, hogy a weboldala elérhető, és meg tudja nyitni a böngészőjében.
2. A csatorna oldalán nyomja meg a <b>Próbáljon meg újracsatlakozni</b> gombot. Megnyílik a WordPress-oldala. Jelentkezzen be rendszergazdaként, és nyomja meg újra a <b>Jóváhagyás</b> gombot. Ez új kulcsokat hoz létre.
3. Ha még mindig nem működik, nyomja meg a <b>Tesztkapcsolat</b> gombot a kapcsolat újbóli ellenőrzéséhez.
4. Végső lépésként nyomja meg a <b>Törlés</b> gombot, és csatlakoztassa újra az áruházat. A termékei és rendelései visszatérnek, ha ugyanazt az áruházcímet használja.

Ha az áruháza új webcímre költözött, a <b>Próbáljon meg újracsatlakozni</b> gomb megnyomása előtt írja be az új címet az alatta lévő mezőbe. Hagyja jóvá az áruházában az új címen. A csatornája megtartja a termékeit és rendeléseit, és ettől kezdve az új címet használjuk. Ne törölje a csatornát, és ne csatlakoztassa az új címet új áruházként: ez üres csatornát indít.

Ha az áruháza hosszú ideig folyamatosan hibázik, leállítjuk az ellenőrzését. Újra működni kezd, amikor újracsatlakoztatja.

<!-- screenshot: the not connected warning on a WooCommerce channel with the Try to reconnect, Test Connection and Delete buttons -->

## Ha valami nem működik

Ezek az üzenetek jelenhetnek meg, amikor megnyomja az <b>Áruház engedélyezése</b> gombot, és ezt tehet.

- <b>Nem sikerült feloldani az áruház domainjét</b>: a cím elgépelt, vagy a domain nem él. Másolja ki a címet a böngészőjéből, amikor az áruháza meg van nyitva.
- <b>Áruházának SSL-tanúsítványa nem ellenőrizhető</b>: a tanúsítványa lejárt, önaláírt vagy hiányos. Kérje meg a tárhelyszolgáltatóját, hogy újítsa meg vagy javítsa ki.
- <b>Áruháza elutasította a kapcsolódásunkat</b> vagy <b>Az áruháza 2 percen belül nem válaszolt</b>: a tárhelye vagy a tűzfala blokkolja a szervereinket. Az üzenet felsorolja az IP-címeinket. Küldje el őket a tárhelyszolgáltatójának, és kérje, hogy engedélyezze őket.
- <b>Az Ön áruháza átirányít ide: ...</b>: az áruháza másik címen található, például www-vel vagy anélkül. Adja meg az üzenetben megnevezett címet.
- <b>Az Ön áruházának URL-je végtelen átirányítási hurkot okoz</b>: adja meg az áruháza végleges címét, azt, amelyet a böngészőben lát az oldal betöltődése után.
- <b>Nem találtuk a WooCommerce API-t ezen az áruházon</b>: a WooCommerce nem aktív, a REST API-ja ki van kapcsolva, vagy a permalinkek <b>Plain</b> értékre vannak állítva. Módosítsa a permalinkeket a WordPressben, a <b>Settings</b>, <b>Permalinks</b> alatt.
- <b>Az Ön áruháza 401</b> vagy <b>403</b> <b>kóddal válaszolt, és blokkolta a kérésünket</b>: egy biztonsági bővítmény, tűzfal vagy a Cloudflare blokkol minket. Engedélyezze a <b>/wp-json/</b> címre irányuló kéréseket abban az eszközben.
- <b>Az Ön WooCommerce-áruháza 500 hibakódot adott vissza</b> (vagy másik, 5-tel kezdődő szám): a weboldalán hiba van. Ellenőrizze a tárhelye hibanaplóját, vagy kérdezze a tárhelyszolgáltatóját, majd próbálja újra.
- <b>Az Ön áruháza ... kóddal válaszolt, de nem adta vissza a WooCommerce REST API-t</b>: a cím nem a WordPress-oldalára mutat. Ellenőrizze, hogy magát az áruházat adta-e meg, nem egy nyitóoldalt vagy másik oldalt.
- <b>Még nem csatlakoztál, kattints az „Áruház engedélyezése” gombra a csatlakozáshoz, és kövesd az utasításokat</b>: a <b>Következő</b> gombot a WooCommerce-ben történő jóváhagyás előtt nyomta meg, a jóváhagyás nem érkezett meg hozzánk, vagy több mint egy óra telt el. Nyomja meg újra az <b>Áruház engedélyezése</b> gombot, vagy illessze be a kulcsokat saját maga a fent bemutatott módon.
- <b>Nem tudjuk elérni az áruházát, győződjön meg róla, hogy a megfelelő áruház URL-t adta meg</b>: megkaptuk a kulcsokat, de nem tudtuk használni őket azon a címen. Ellenőrizze a címet, és azt, hogy a kulcsok <b>Read/Write</b> jogosultsággal rendelkeznek-e.

A saját weboldalán fellépő problémákat, például ha az áruháza nem elérhető, lassú vagy blokkol minket, csak Ön vagy a tárhelyszolgáltatója tudja megoldani. A weboldala beállításait mi nem tudjuk módosítani.
