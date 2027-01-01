---
title: Rendelések kézi leadása
summary: Hozzon létre rendelést egy végügyfélnek egy Manual/API csatornán, adjon hozzá termékeket, válassza ki a szállítási lehetőségeket, fizessen a pénztárban, és kövesse a rendelést a feladásig.
date: 2026-09-25
source_date: 2026-09-25
tags: manuális, rendelések, kosár, pénztár, fizetés, egyenleg, átvétel, feladás
category: orders
series: manual
order: 4
shops: awd, dssk, dse
videos: https://v.awreels.com/v/efe14100c3a8837fd1b0b1ad777795b9.mp4
---

<aside class="tldr">
Nyissa meg a végügyfelet a Manual/API csatornájában, és nyomja meg a <b>Rendelés létrehozása</b> gombot. Megnyílik egy kosár: adjon hozzá termékeket a <b>Termékek hozzáadása</b> gombbal, válassza ki a szállítási lehetőségeket, és nyomja meg a <b>Tovább a pénztárhoz</b> gombot. Először a fiókja egyenlegét használjuk, a maradékot pedig bankkártyával fizeti. Ha a rendelés ki van fizetve, a raktárba kerül, és a <b>Rendelések</b> alatt követheti.
</aside>

## Mielőtt elkezdi

- Szüksége van egy Manual/API csatornára. Lásd: [A Manual/API csatorna](/docs/manual-and-api-channel).
- Annak, akinek küldi, a csatorna végügyfelének kell lennie. Lásd: [Végügyfelek kezelése](/docs/managing-clients).

## A rendelés létrehozása

1. Nyissa meg a Manual/API csatornáját, majd a <b>Végügyfelek</b> oldalt.
2. Kattintson a végügyfél nevére. Megnyílik a végügyfél oldala.
3. Nyomja meg a <b>Rendelés létrehozása</b> gombot.

Megnyílik az új rendelés kosara. Felül megmutatja a végügyfelet, az elérhetőségeit és a szállítási címet. Mielőtt továbblép, ellenőrizze a nevet és a címet.

## Termékek hozzáadása

- A <b>Termékek hozzáadása</b> megnyit egy <b>Termékek hozzáadása a rendeléshez</b> ablakot. Keressen a termék neve vagy kódja alapján, írja be a mennyiséget, és adja hozzá a termékeket. Bármelyik termékünket kiválaszthatja, nem csak a <b>Termékeim</b> listában szereplőket.
- A <b>Termékek feltöltése</b> sok terméket ad hozzá egy táblázatból. Töltse le a sablont (.xlsx) az ablakban, töltse ki a <b>code</b> és a <b>quantity</b> oszlopot, és töltse fel.

A termékek megjelennek a listában. Ott módosíthatja a mennyiségeket, vagy eltávolíthat egy sort. A csomag becsült súlya a cím mellett látható.

<!-- screenshot: a basket with the client and address at the top, products in the list, the delivery options and the Continue to Checkout button -->

## Szállítási lehetőségek kiválasztása

- <b>Személyes átvétel</b>: kapcsolja be, ha Ön vagy egy Ön által rendelt futár viszi el a rendelést a raktárunkból, ahelyett, hogy mi küldenénk. Külön díja van. Ha ki van kapcsolva, a rendelést a megjelenített címre küldjük. A cím erre a rendelésre vonatkozó módosításához nyomja meg a cím alatt a <b>Módosítás</b> gombot.
- Gyorsabb feladás: az AW Dropship UK-n a lehetőség neve <b>Same Day Dispatch</b>, az AW Dropship Europe-on <b>Premium Dispatch</b>, az AW Dropship España-n pedig <b>Envío Premium</b>. Külön díja van. A feltételekért olvassa el a mellette lévő információs ikont.
- <b>Extra protective packing for fragile items</b> (csak AW Dropship UK): extra csomagolás törékeny termékekhez. Külön díja van.
- <b>Kiszállítási utasítások</b>: megjegyzés a futárnak. <b>Ez az üzenet rákerül a szállítási címkére</b>, ezért a futárnak írja, ne nekünk.
- <b>Egyéb utasítások</b>: megjegyzés a csapatunknak.

A díjak és a rendelés összege frissül, amikor átkapcsol egy lehetőséget.

Ezek az extra díjak ezen a weboldalon:

{order_charges}

## Fizetés

Ha a fiókja egyenlege fedezi a teljes rendelést, a kosárban a <b>Tovább a pénztárhoz</b> helyett a <b>Rendelés leadása</b> gomb látható. Nyomja meg, és a rendelés az egyenlegéből kerül kifizetésre. A megjegyzés ezt írja: <b>Ez a végső visszaigazolás. A teljes összeget a jelenlegi egyenlegéből fizetheti ki.</b>

Egyébként:

1. Nyomja meg a <b>Tovább a pénztárhoz</b> gombot.
2. A pénztár megmutatja a rendelésszámot. Ha van egyenlege, megmondja, mennyit fizetünk egyenlegből, és kéri, hogy a maradékot fizesse ki.
3. Az <b>Online fizetések</b> részben adja meg a kártyaadatait, és erősítse meg. Előfordulhat, hogy a bankja kéri, hogy a fizetést az alkalmazásában vagy egy kóddal hagyja jóvá.
4. Amikor a fizetés megtörtént, az oldal ezt írja: <b>Fizetés megtörtént. Várjuk a visszaigazolást...</b>, majd megnyílik a rendelés.

Ha a fizetés előtt módosítani szeretné a rendelést, nyomja meg a pénztár oldalon a <b>Vissza a kosárba</b> gombot.

## Befejezetlen rendelések: Kosarak

Az a rendelés, amelyet létrehozott, de nem fizetett ki, a csatornája alatti <b>Kosarak</b> között marad. A menüben a <b>Kosarak</b> mellett lévő szám mutatja, hány van. Nyisson meg egyet a befejezéséhez, vagy nyomja meg a sorában a <b>Törlés</b> gombot (az elemleírás: <b>Kosár törlése</b>) az eltávolításához. A kosár addig nem kerül a raktárba, amíg ki nem fizetik.

## A rendelések követése

Nyissa meg a <b>Rendelések</b> oldalt a csatornája alatt. A lista mutatja az <b>Állapot</b>ot, a <b>Referenció</b>t, a végügyfelet, a <b>Dátum</b>ot, a tételeket és az összeget. Egy rendelésre kattintva láthatja a termékeit, a szállítólevelét, a szállítmányait a követési hivatkozásokkal és a számláit.

Az állapot ikonja megmutatja, hol tart a rendelés. Vigye fölé az egeret a név megjelenítéséhez:

- <b>Beküldve</b>: megkaptuk a rendelést.
- <b>Raktárban</b>, <b>Válogatás</b>, <b>Összeválogatott</b>, <b>Csomagolás</b>, <b>Csomagolt</b>: a csapatunk készíti elő.
- <b>Várakozás</b>: a raktárban függőben van.
- <b>Véglegesítve</b>: indulásra kész.
- <b>Feladva</b>: elküldve. A követési hivatkozás a rendelésen található.
- <b>Törölve</b>: a rendelést törölték.

A rendelés tetején lévő ikonok a kiválasztott lehetőségeket mutatják: csillag a <b>Prémium kiszállítás</b>hoz, doboz az <b>Extra csomagolás</b>hoz.

Ha néhány tételt nem tudunk elküldeni, a rendelésen ez látható: <b>Néhány tételt nem küldünk el</b>. Ezeknek a tételeknek az árát automatikusan visszatérítjük.

A rendelés oldala letöltés gombbal listázza a számláit. Az összes számláját a menüben a <b>Számlák</b> alatt is megtalálja.

## Ha valami nem működik

- <b>Nem látom a Rendelés létrehozása gombot a végügyfél oldalán.</b> A gomb csak a Manual/API csatorna végügyfelein van. A csatlakoztatott csatornákon a rendelések az áruházából érkeznek.
- <b>A kosár ezt írja: „Nem tudunk szállítani ide: …”.</b> Ebbe az országba nem szállítunk. Módosítsa a szállítási címet, vagy kapcsolja be a <b>Személyes átvétel</b> lehetőséget, ha a szállítást Ön szervezi.
- <b>A kosár azt írja, hogy a számlázási címe tiltottként van megjelölve.</b> Frissítse a számlázási címet a fiókjában, vagy kérdezzen minket a weboldalunkon lévő chatben.
- <b>A Tovább a pénztárhoz szürke, és fájl feltöltését kéri.</b> Olyan nyomtatott betétlapot választott, amelyhez az Ön grafikája kell. Töltse fel hozzá a fájlt, vagy távolítsa el a betétlapot, mielőtt a pénztárhoz lép.
- <b>A kártyás fizetés nem sikerült.</b> A pénztár ezt írja: <b>Valami hiba történt</b>. Ellenőrizze a kártyaadatokat, és hogy a bankja jóváhagyta-e a fizetést, majd próbálja újra. Az egyenlegét is feltöltheti, és abból fizethet.
- <b>A pénztár ezt írja: „A fizetés feldolgozása még folyamatban van”.</b> Ne fizessen újra. A rendelés automatikusan leadásra kerül, amint a fizetés megerősítést nyer.
- <b>A pénztár ezt írja: „A rendelés már leadva”.</b> A rendelés már ki van fizetve. Nyissa meg a <b>Rendelések</b> alatt.
- <b>A rendelésem Nem fizetett állapotú.</b> A fizetés nem fedezte a rendelést. Töltse fel az egyenlegét a <b>Feltöltés</b> gombbal, nyissa meg a rendelést, és nyomja meg a <b>Fizessen … egyenleggel</b> gombot. A gomb akkor jelenik meg, ha az egyenlege fedezi a fizetendő összeget. Ezután a rendelés a raktárba kerül.
- <b>Módosítanom vagy törölnöm kell egy már kifizetett rendelést.</b> Nincs törlés gomb. Kérdezzen minket a weboldalunkon lévő chatben, amilyen hamar csak lehet. Csak a feladás előtt tudjuk törölni vagy módosítani. A becsomagolás után lehet, hogy már késő.
