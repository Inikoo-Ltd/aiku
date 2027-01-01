---
title: Országok, ahová nem tudunk szállítani
summary: Mit jelent a "We cannot deliver to" üzenet egy kosárban vagy rendelésen, és hogyan javítsa ki azokat a Shopify-pénztárakat, amelyek megtagadják termékeink szállítását egy országba.
date: 2026-10-28
source_date: 2026-10-28
tags: szállítás, országok, kiszállítás, shopify, szállítási profil, tiltott cím
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Mindegyik weboldalunknak van egy listája azokról az országokról, ahová nem szállít. Ha egy rendelés szállítási címe ezek egyikében van, ezt látja: <b>Nem tudunk szállítani ide: ...</b>, nem tud fizetni, és a rendelés nem kerül a raktárba. Az ilyen országba szóló Shopify-rendelést a Shopify elutasítja, és az áruházában marad. A címet akkor módosítsa, amíg a rendelés még kosár, vagy kérdezzen minket a weboldalunkon lévő chatben. Más probléma az, ha egy Shopify-pénztár nem szállítja termékeinket egy országba: ez a Shopify-áruházának szállítási beállítása.
</aside>

## "We cannot deliver to ..." a kosarán vagy rendelésén

Ha a szállítási cím olyan országban van, ahová a weboldal nem szállít, ezt látja pirossal:

<b>Nem tudunk szállítani ide: (ország). Kérjük, frissítse a címet, vagy vegye fel a kapcsolatot az ügyfélszolgálattal.</b>

Ekkor ez történik:

- Egy kosárban a <b>Tovább a pénztárhoz</b> és a <b>Rendelés leadása</b> gomb el van rejtve.
- **Shopify**: a teljesítési kérést elutasítjuk a Shopifyban ezzel az üzenettel: <b>Ide nem szállítunk: (ország).</b> A rendelés a Shopify-áruházában marad, így Ön dönti el, mit mond a vevőjének. Itt <b>Törölve</b> rendelésként jelenik meg ugyanazzal az indokkal.
- **Más áruházak** (WooCommerce, eBay, Wix, TikTok Shop és a többi): a rendelés nincs kifizetve, és <b>Beküldve</b> állapotban marad, a megjegyzései között ezzel: <b>Visszatartva: Ide nem szállítunk: (ország).</b> Nem kerül a raktárba, és e-mailben értesítjük, hogy várakoztatva van.
- A rendelés oldalán a feltöltésre felszólító sárga doboz és a <b>Fizessen ... egyenleggel</b> gomb el van rejtve, mert a rendelés nem küldhető el. A rendelés továbbra is <b>Nem fizetett</b> állapotú.

Mit tegyen:

- **Kosár (Manual/API csatorna)**: kattintson a <b>Módosítás</b> gombra a szállítási cím mellett, és módosítsa, ha a cím hibás volt.
- **Shopify-rendelés**: ha a cím hibás volt, javítsa a Shopifyban, és kérje újra a teljesítést. Az új kérés itt felváltja a törölt rendelést.
- **Másik áruházból érkezett rendelés**: a rendelés címét nem módosíthatja. Tájékoztassa a vevőjét, és mondja le a rendelést az áruházában, vagy kérdezzen minket a weboldalunkon lévő chatben a rendelés hivatkozási számával.

Egyes országok csak részben vannak blokkolva, irányítószám szerint. Ugyanez az üzenet jelenik meg.

A lista weboldalanként más. Ez a weboldal a következő országokba nem szállít:

{blocked_delivery_countries}

## "Your current billing address is marked as forbidden"

Ez az üzenet az Ön saját számlázási címéről szól, nem a vevőjéről. Frissítse a címet a fiókjában, vagy kérdezzen minket a weboldalunkon lévő chatben.

## Shopify: "unable to deliver" az áruháza pénztárában

Ez az Ön Shopify-áruházában történik, mielőtt a rendelés elérne hozzánk. A Shopify blokkolja a pénztárat, ha nincs szállítási díj a termék helyétől a vevő országáig. Az Ön által készített termékek még működhetnek, mert más helyet használnak.

Termékeink a Shopifyban a teljesítési helyünkön vannak raktározva. A neve <b>aiku-</b>, majd a weboldal kódja, azután zárójelben a csatornája kódja, például <b>aiku-awd (my-store)</b>. Lásd: [Az AW teljesítési hely a Shopifyban](/docs/shopify-fulfilment-location). Ellenőrizze ezeket a beállításokat a Shopify-adminjában:

1. **Locations** (Settings → Locations): a helyünknek aktívnak kell lennie. Távolítsa el a régi vagy duplikált dropshipping helyeket, amelyeket már nem használ.
2. **Shipping profile** (Settings → Shipping and delivery): nyissa meg a termékeinket tartalmazó profilt, és ellenőrizze, hogy a helyünk szerepel-e benne.
3. **Zones and rates**: ebben a profilban a vevő országának egy szállítási zónában kell lennie, és a zónának legalább egy díjjal (fizetős vagy ingyenes) kell rendelkeznie.
4. **Product**: nyissa meg a sikertelen terméket, és ellenőrizze, melyik szállítási profilt használja. Szükség esetén helyezze át a 2. lépésben szereplő profilba.

<!-- screenshot: Shopify shipping profile with the aiku- location and a zone that contains the buyer's country -->

Ha mind a négy helyes, és a pénztár még mindig hibás, forduljon a Shopify támogatásához. A szállítási zónákat és díjakat az Ön áruházában állítják be, ezért mi nem tudjuk megváltoztatni Ön helyett.

Még ha a Shopify engedi is a fizetést, a rendelést csak akkor tudjuk elküldeni, ha az ország nincs a fenti listánkon.

## Ha valami nem működik

**A rendelésem napok óta Beküldve állapotú, és nincs fizetés gomb.** Nyissa meg a rendelést. Ha ezt látja: <b>Nem tudunk szállítani ide: ...</b>, az ország blokkolva van. Kérdezzen minket a weboldalunkon lévő chatben a rendelés hivatkozási számával.

**A vevő tévedésből rossz országot adott meg.** A Shopifyon javítsa a címet, és kérje újra a teljesítést. Más áruházakban kérdezzen minket a weboldalunkon lévő chatben a rendelés hivatkozási számával és a helyes címmel.
