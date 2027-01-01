---
title: Bankkártyák és fizetési lehetőségek
summary: Hogyan fizeti ki a rendeléseket, mely fizetési módokat kínálja a pénztár, és hogyan mentsen el egy kártyát, hogy a csatlakoztatott áruházaiból érkező rendelések automatikusan kifizetésre kerüljenek.
date: 2026-09-25
source_date: 2026-09-25
tags: fizetés, kártya, mentett kártyák, pénztár, paypal, apple pay, google pay, automatikus fizetés
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Mindig az egyenlegét használjuk először. Amit az egyenleg nem fedez, azt a pénztárban fizeti az <b>Online fizetések</b> alatt: bankkártyával, Apple Pay-jel, Google Pay-jel, PayPallal és más módokon, az országától és az eszközétől függően. A csatlakoztatott áruházaiból érkező rendeléseket az Ön közreműködése nélkül fizetjük ki: először az egyenlegéből, majd a <b>Mentett kártyák</b> alatt elmentett kártyáról. Mentsen el egy kártyát, vagy tartsa feltöltve az egyenlegét, hogy ezek a rendelések ne maradjanak kifizetetlenül.
</aside>

## A rendelések kétféle kifizetése

- <b>Az Ön által létrehozott rendelések</b> (manuális rendelések): a pénztárban fizet, miközben jelen van.
- <b>A csatlakoztatott áruházaiból érkező rendelések</b> (Shopify, WooCommerce, eBay, TikTok és a többi, illetve az API-n keresztül): senki sincs a pénztárnál, ezért a pénzt mi vesszük le. Először az egyenlegét használjuk, utána a mentett kártyáit. Lásd: [Egyenleg feltöltése és fizetés egyenleggel](/docs/topping-up-and-paying-with-balance).

## Fizetés a pénztárban

1. Az <b>Irányítópult</b> oldalon, a <b>Gyorslinkek (parancsikonok)</b> alatt nyomja meg a <b>Manuális rendelés létrehozása</b> gombot.
2. A <b>Végügyfél kiválasztása</b> alatt válassza ki azt, akinek küldi, vagy nyomja meg az <b>Új végügyfél létrehozása itt</b> gombot. Nyomja meg a <b>Rendelés létrehozása</b> gombot.
3. Adjon termékeket a kosárhoz, ellenőrizze a címet, és nyomja meg a <b>Tovább a pénztárhoz</b> gombot. Ha az egyenlege fedezi a teljes rendelést, a kosárban ehelyett a <b>Rendelés leadása</b> gomb jelenik meg: nyomja meg, és a rendelés az egyenlegéből kerül kifizetésre.
4. A pénztár megmutatja a <b>Rendelési szám</b>ot és az összesítést. Ha van pénz az egyenlegén, azt használjuk először: látja, mennyit fizetünk egyenlegből, és ezt a szöveget: <b>Kérjük, a fennmaradó összeget az alábbi, Önnek megfelelő fizetési móddal fizesse:</b>.
5. Az <b>Online fizetések</b> alatt válassza ki, hogyan fizeti a maradékot, és kövesse a lépéseket. Előfordulhat, hogy a bankja kéri, hogy a fizetést az alkalmazásában vagy egy kóddal erősítse meg.
6. A fizetés után ezt látja: <b>Fizetés megtörtént. Várjuk a visszaigazolást...</b>. Amikor a fizetés megerősítést nyer, a rendelés a raktárunkba kerül.

Ha az egyenlege fedezi a teljes rendelést, nincs fizetési űrlap: csak a <b>Rendelés leadása</b> gombot látja.

<!-- screenshot: the checkout page with the order summary and the Online payments form showing card, Apple Pay and PayPal -->

## Milyen fizetési módokat használhat

Az <b>Online fizetések</b> űrlap azokat a módokat mutatja, amelyek az Ön országában, pénznemében és eszközén működnek. Az ügyfelek ezeket használják:

- Betéti és hitelkártyák
- Apple Pay (Apple-eszközökön) és Google Pay
- PayPal
- Klarna
- Egyes európai országokban: iDEAL, Przelewy24 és Bancontact

Ha nem lát egy várt módot, az az Ön országában, pénznemében vagy eszközén nem érhető el. Banki átutalás és utánvét a dropshipping pénztárban nem kapható.

## Kártya mentése automatikus fizetéshez

A mentett kártyákkal a csatlakoztatott áruházaiból érkező rendeléseket fizetjük, ha az egyenlege nem elegendő.

A <b>Mentett kártyák</b> menüpont a bal oldali menüben akkor jelenik meg, ha csatlakoztatott egy áruházat, létrehozott egy API-tokent vagy elmentett egy kártyát. A rajta lévő kis pont azt jelenti, hogy még nincs mentett kártyája.

Kártya mentése:

1. Nyomja meg a bal oldali menüben a <b>Mentett kártyák</b> menüpontot. Az oldal neve <b>Hitelkártya-irányítópult</b>.
2. Nyomja meg felül a <b>Hitelkártya mentése</b> gombot (vagy a kártyalista felett a <b>Hitelkártya hozzáadása</b> gombot).
3. Adja meg a kártyaadatait. A bankja megerősítést fog kérni. Erre azért van szükség, hogy később az Ön közreműködése nélkül is terhelhessük a kártyát.
4. A kártya megjelenik a listában, amely mutatja a <b>Kártya típusa</b>, a <b>Lejárt</b> állapotot, az <b>Utolsó 4 számjegy</b> és a <b>Hozzáadott dátum</b> adatokat.

Itt csak kártyák menthetők. Az Apple Pay, a Google Pay és a PayPal nem menthető automatikus fizetéshez.

<!-- screenshot: the Credit Card Dashboard with one saved card marked as default and the Set as default and Unlink buttons -->

## Több kártya

- Az alapértelmezett kártyán zöld pipa van. Nyomja meg egy másik kártyán az <b>Állítsd be alapértelmezettként</b> gombot, hogy azt használjuk először.
- Amikor egy rendelést ki kell fizetnünk, először az alapértelmezett kártyával próbálkozunk, majd a többi kártyájával, egyenként, amíg egy nem működik.
- Kártya eltávolításához nyomja meg a <b>Leválasztás</b> gombot, és erősítse meg.

Ellenőrizze a kártyái lejárati dátumát. Amikor egy kártya lejár, mentse el az újat, és válassza le a régit.

## Ha valami nem működik

- <b>Valami hiba történt</b> / <b>Nem sikerült kommunikálni a fizetési szolgáltatással.</b>: a fizetés nem indult el. Frissítse a pénztár oldalát, és próbálja újra, vagy válasszon másik módot.
- <b>A fizetés feldolgozása még folyamatban van</b> / <b>Rendelését a fizetés megerősítése után automatikusan leadjuk.</b>: a bankja még nem erősítette meg. Ne fizessen újra. Néhány perc múlva ellenőrizze a rendelést.
- <b>A rendelés már leadva</b> / <b>Ez a rendelés már leadásra került, ezért nem fizethető újra.</b>: a rendelés már ki van fizetve. A rendelés oldalára kerül.
- <b>Az online fizetés átmenetileg nem érhető el</b>: a fizetési szolgáltatás nem válaszol. Próbálja később újra, vagy töltse fel az egyenlegét, és abból fizessen.
- <b>Hiányzó betétlapfájl</b>: a rendelésében lévő betétlaphoz nincs fájl. Térjen vissza a kosárhoz, és a pénztár előtt töltse fel a fájlt.
- <b>Nem tudunk szállítani ide: …</b> vagy <b>Jelenlegi számlázási címe (…) nem engedélyezett</b>: erre a címre nem tudunk fizetést elfogadni. Módosítsa a címet, vagy kérdezzen minket a weboldalunkon lévő chatben.
- Az áruházából érkező rendelés <b>Nem fizetett</b> állapotú, és e-mailt kapott arról, hogy függőben van: az egyenlege nem volt elegendő, és egyik mentett kártya sem működött. Töltse fel az egyenlegét, és nyomja meg a rendelésnél a <b>Fizessen … egyenleggel</b> gombot. Lásd: [Egyenleg feltöltése és fizetés egyenleggel](/docs/topping-up-and-paying-with-balance).
- Az automatikus fizetésnél a kártyáját elutasították: a bankja visszautasította a terhelést. Ellenőrizze a <b>Mentett kártyák</b> alatt — lehet, hogy elutasították vagy lejárt —, majd töltse fel az egyenlegét, és abból fizessen, vagy mentsen el másik kártyát, és állítsa be alapértelmezettnek.
