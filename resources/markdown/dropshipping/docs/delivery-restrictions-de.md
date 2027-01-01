---
title: Länder, in die wir nicht liefern können
summary: Was die Meldung "We cannot deliver to" bei einem Warenkorb oder einer Bestellung bedeutet, und wie Sie Shopify-Checkouts beheben, die sich weigern, unsere Produkte in ein Land zu versenden.
date: 2026-10-28
source_date: 2026-10-28
tags: Lieferung, Länder, Versand, Shopify, Versandprofil, Verbotene Adresse
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Jede unserer Websites hat eine Liste von Ländern, in die sie nicht liefert. Liegt die Lieferadresse einer Bestellung in einem dieser Länder, sehen Sie <b>Wir können leider nicht nach ... liefern</b>, Sie können nicht bezahlen, und die Bestellung geht nicht an das Lager. Eine Shopify-Bestellung in eines dieser Länder wird in Shopify abgelehnt und bleibt in Ihrem Shop. Ändern Sie die Adresse, solange die Bestellung noch ein Warenkorb ist, oder kontaktieren Sie uns im Chat auf unserer Website. Ein anderes Problem ist ein Shopify-Checkout, der sich weigert, unsere Produkte in ein Land zu versenden: Das ist eine Versandeinstellung in Ihrem Shopify-Shop.
</aside>

## "Wir können leider nicht nach ... liefern" bei Ihrem Warenkorb oder Ihrer Bestellung

Liegt die Lieferadresse in einem Land, in das die Website nicht liefert, sehen Sie dies in Rot:

<b>Wir können leider nicht nach (Land) liefern. Bitte aktualisieren Sie Ihre Adresse oder kontaktieren Sie unseren Kundenservice.</b>

Was dann passiert:

- In einem Warenkorb werden die Schaltflächen <b>Weiter zur Kasse</b> und <b>Bestellung aufgeben</b> ausgeblendet.
- **Shopify**: Wir lehnen die Erfüllungsanfrage in Shopify mit der Meldung <b>Wir liefern nicht nach (Land).</b> ab. Die Bestellung bleibt in Ihrem Shopify-Shop, Sie entscheiden also, was Sie Ihrem Käufer mitteilen. Hier erscheint sie mit dem Status <b>Storniert</b> und demselben Grund.
- **Andere Shops** (WooCommerce, eBay, Wix, TikTok Shop und die übrigen): Die Bestellung wird nicht bezahlt und bleibt <b>Übermittelt</b>, mit <b>Angehalten: Wir liefern nicht nach (Land).</b> in ihren Notizen. Sie wird nicht an das Lager gesendet, und wir senden Ihnen eine E-Mail, dass sie angehalten ist.
- Auf der Bestellseite werden das gelbe Feld, das Sie zum Aufladen auffordert, und die Schaltfläche <b>... mit Guthaben bezahlen</b> ausgeblendet, da die Bestellung nicht versendet werden kann. Die Bestellung zeigt weiterhin <b>Unbezahlt</b> an.

Was zu tun ist:

- **Warenkorb (Manual/API-Kanal)**: Klicken Sie neben der Lieferadresse auf <b>Bearbeiten</b> und ändern Sie sie, falls die Adresse falsch war.
- **Shopify-Bestellung**: Wenn die Adresse falsch war, korrigieren Sie sie in Shopify und fordern Sie die Erfüllung erneut an. Die neue Anfrage ersetzt hier die stornierte Bestellung.
- **Bestellung aus einem anderen Shop**: Sie können die Adresse an der Bestellung nicht ändern. Informieren Sie Ihren Käufer und stornieren Sie die Bestellung in Ihrem Shop, oder kontaktieren Sie uns im Chat auf unserer Website mit der Bestellreferenz.

Manche Länder sind nur teilweise gesperrt, nach Postleitzahl. Es wird dieselbe Meldung angezeigt.

Die Liste ist für jede Website unterschiedlich. Diese Website liefert nicht in diese Länder:

{blocked_delivery_countries}

## "Ihre aktuelle Rechnungsadresse ist nicht zulässig"

Diese Meldung betrifft Ihre eigene Rechnungsadresse, nicht die Ihres Käufers. Aktualisieren Sie die Adresse in Ihrem Konto, oder kontaktieren Sie uns im Chat auf unserer Website.

## Shopify: "unable to deliver" an der Kasse Ihres Shops

Dies passiert in Ihrem Shopify-Shop, bevor die Bestellung uns erreicht. Shopify blockiert den Checkout, wenn es keinen Versandtarif vom Standort des Produkts zum Land des Käufers hat. Produkte, die Sie selbst erstellt haben, funktionieren möglicherweise noch, da sie einen anderen Standort verwenden.

Unsere Produkte werden in Shopify an unserem Erfüllungsstandort geführt. Sein Name ist <b>aiku-</b> gefolgt vom Website-Code, dann dem Code Ihres Kanals in Klammern, zum Beispiel <b>aiku-awd (my-store)</b>. Siehe [Der AW-Fulfilment-Standort in Shopify](/docs/shopify-fulfilment-location). Prüfen Sie diese Einstellungen in Ihrem Shopify-Admin:

1. **Locations** (Settings → Locations): Unser Standort muss aktiv sein. Entfernen Sie alte oder doppelte Dropshipping-Standorte, die Sie nicht mehr nutzen.
2. **Shipping profile** (Settings → Shipping and delivery): Öffnen Sie das Profil, das unsere Produkte enthält, und prüfen Sie, ob unser Standort darin enthalten ist.
3. **Zones and rates**: In diesem Profil muss das Land des Käufers in einer Versandzone liegen, und die Zone braucht mindestens einen Tarif (kostenpflichtig oder kostenlos).
4. **Product**: Öffnen Sie das fehlschlagende Produkt und prüfen Sie, welches Versandprofil es nutzt. Verschieben Sie es bei Bedarf in das Profil aus Schritt 2.

<!-- screenshot: Shopify-Versandprofil mit dem aiku--Standort und einer Zone, die das Land des Käufers enthält -->

Sind alle vier Punkte korrekt und der Checkout schlägt weiterhin fehl, kontaktieren Sie den Shopify-Support. Versandzonen und -tarife werden in Ihrem Shop festgelegt, wir können sie daher nicht für Sie ändern.

Auch wenn Shopify den Checkout zulässt, können wir die Bestellung nur senden, wenn das Land nicht auf unserer obigen Liste steht.

## Wenn etwas schiefgeht

**Meine Bestellung ist seit Tagen Übermittelt, und es gibt keine Schaltfläche zum Bezahlen.** Öffnen Sie die Bestellung. Sehen Sie <b>Wir können leider nicht nach ... liefern</b>, ist das Land gesperrt. Kontaktieren Sie uns im Chat auf unserer Website mit der Bestellreferenz.

**Der Käufer hat versehentlich ein falsches Land angegeben.** Korrigieren Sie bei Shopify die Adresse und fordern Sie die Erfüllung erneut an. Bei anderen Shops kontaktieren Sie uns im Chat auf unserer Website mit der Bestellreferenz und der richtigen Adresse.
