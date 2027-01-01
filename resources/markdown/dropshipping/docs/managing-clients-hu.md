---
title: Végügyfelek kezelése
summary: Adja hozzá azokat a vevőket, akiknek szállít, végügyfélként egy Manual/API csatornához, egyenként vagy táblázatból, és később szerkessze vagy deaktiválja őket.
date: 2026-09-25
source_date: 2026-09-25
tags: manuális, api, végügyfelek, vevők, szállítási cím, importálás
category: orders
series: manual
order: 3
shops: awd, dssk, dse
videos: https://v.awreels.com/v/700042737fbd9873bef6608bee6b8079.mp4
---

<aside class="tldr">
A végügyfél az a személy, akinek értékesít: a csomagot a végügyfél címére küldjük. Egy Manual/API csatornában nyissa meg a <b>Végügyfelek</b> oldalt, és nyomja meg a <b>Végügyfél létrehozása</b> gombot egy hozzáadásához, vagy a <b>Fájl feltöltése</b> gombot sok hozzáadásához táblázatból. A Manual/API csatorna minden rendelése egy végügyfél oldaláról jön létre.
</aside>

## Hol találhatók a végügyfelek

A végügyfelek egy csatornához tartoznak. Nyissa meg a menüben a Manual/API csatornáját, majd a <b>Végügyfelek</b> pontot, vagy nyomja meg az <b>Összes megtekintése</b> gombot a csatorna oldalának <b>Végügyfelek</b> dobozán.

A lista a következőket mutatja: <b>Név</b>, <b>E-mail</b>, <b>telefon</b>, <b>raktárhely</b> és <b>óta</b> (mikor adta hozzá őket). Két lapja van:

- <b>Aktív</b>: a jelenlegi végügyfelei.
- <b>Inaktív</b>: a kikapcsolt végügyfelek.

Csak a Manual/API csatornáknak van <b>Végügyfelek</b> oldaluk. A csatlakoztatott csatornákon a vevő adatai az áruházából érkező minden rendeléssel együtt jönnek.

## Végügyfél hozzáadása

1. A <b>Végügyfelek</b> oldalon nyomja meg a <b>Végügyfél létrehozása</b> gombot.
2. Megnyílik az <b>Új végügyfél</b> űrlap. Töltse ki:
   - <b>Vállalat</b>: ha a vevője vállalkozás.
   - <b>Kapcsolattartó neve</b>: a szállítócímkén szereplő név.
   - <b>E-mail</b>
   - <b>telefon</b>: legalább 6 karakter, ha kitölti.
   - <b>Cím</b>: a szállítási cím. Az ország kezdetben az áruházunk országa. Módosítsa, ha a vevője máshol lakik.
3. Nyomja meg a <b>Mentés</b> gombot.

<!-- screenshot: the New client form with Company, Contact name, Email, phone and Address -->

Megnyílik a végügyfél oldala. Innen megnyomhatja a <b>Rendelés létrehozása</b> gombot. Lásd: [Rendelések kézi leadása](/docs/placing-orders-manually).

A címnek teljesnek kell lennie a választott országhoz. Az űrlap megmondja, mi hiányzik, például <b>A cím megadása kötelező</b>, <b>A település megadása kötelező</b>, <b>Az irányítószám megadása kötelező</b> vagy <b>A tartomány megadása kötelező</b>. Egyes országokban nincs irányítószám vagy város, és ilyenkor az űrlap nem kéri őket.

## Sok végügyfél hozzáadása táblázatból

1. A <b>Végügyfelek</b> oldalon nyomja meg a <b>Fájl feltöltése</b> gombot.
2. Az <b>Importálja végügyfeleit</b> ablakban töltse le a sablont.
3. Soronként egy végügyfelet töltsön ki, ezekkel az oszlopokkal: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Az address_line_2 kivételével minden oszlopot ki kell tölteni, és az e-mailnek érvényes e-mail-címnek kell lennie.
4. A country_code mezőhöz a kétbetűs országkódot használja, például GB, ES, DE vagy FR.
5. Töltse fel a fájlt.

## Végügyfél módosítása

Nyissa meg a végügyfelet, és nyomja meg a <b>Módosítás</b> gombot. A <b>Végügyfél szerkesztése</b> oldalon módosíthatja a <b>Vállalat</b>, <b>Kapcsolattartó neve</b>, <b>E-mail</b>, <b>telefon</b> és <b>Szállítási cím</b> mezőket.

Az új címet az új rendeléseknél használjuk. Egy még kosárban lévő rendelésnél a szállítási címet a kosár oldalán is módosíthatja a cím alatti <b>Módosítás</b> gombbal.

## Végügyfél deaktiválása

A <b>Végügyfél szerkesztése</b> oldalon kapcsolja ki az <b>állapot</b> kapcsolót. A végügyfél átkerül az <b>Inaktív</b> lapra. A korábbi rendelései megmaradnak. Kapcsolja vissza az <b>állapot</b> kapcsolót, hogy újra használhassa.

## Végügyfelek az API-n keresztül

A saját rendszere az API-n keresztül listázhat, létrehozhat, módosíthat és deaktiválhat végügyfeleket, és rendeléseket hozhat létre nekik. Lásd: [A Manual/API csatorna](/docs/manual-and-api-channel).

## Ha valami nem működik

- <b>Nem találom a Végügyfél létrehozása gombot.</b> A gomb csak a Manual/API csatornákon van, és csak amíg a csatorna nyitva van. A többi csatornának nincs <b>Végügyfelek</b> oldala.
- <b>Az űrlap azt mondja, hogy a város, az irányítószám vagy a tartomány kötelező.</b> A cím nem teljes az adott országhoz. Töltse ki a megnevezett mezőt. Ellenőrizze, hogy az ország helyes-e.
- <b>Az űrlap azt mondja, hogy az e-mail nem érvényes.</b> Ellenőrizze, nincs-e szóköz, és nem hiányzik-e a @ vagy a pont. Az e-mailt üresen is hagyhatja.
- <b>A végügyfelem nincs a listában.</b> Nézze meg az <b>Inaktív</b> lapon. Ellenőrizze azt is, hogy a megfelelő csatornában van-e: az egyik csatorna végügyfelei nem jelennek meg egy másikban.
- <b>A táblázat feltöltése néhány sornál sikertelen volt.</b> Ellenőrizze, hogy minden kötelező oszlop ki van-e töltve (csak az address_line_2 lehet üres), az e-mail érvényes-e, a country_code kétbetűs kód-e, és a címben megvannak-e az országhoz szükséges mezők.
