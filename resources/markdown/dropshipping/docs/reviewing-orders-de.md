---
title: Ihre Bestellungen überprüfen
summary: Finden Sie die Bestellungen jedes Verkaufskanals, lesen Sie ihren Status, sehen Sie, was gesendet wurde und was Sie bezahlt haben, und verstehen Sie, warum eine Bestellung unbezahlt, storniert oder gar nicht vorhanden ist.
date: 2026-09-25
source_date: 2026-09-25
tags: Bestellungen, Bestellstatus, Unbezahlt, Storniert, Bestellliste
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Bestellungen werden je Verkaufskanal geführt. Öffnen Sie im linken Menü Ihren Kanal und klicken Sie auf <b>Bestellungen</b>. Jede Bestellung zeigt ihren Status und ein rotes <b>Unbezahlt</b>-Label, wenn wir das Geld noch nicht entgegennehmen konnten. Eine unbezahlte Bestellung wartet und wird erst ans Lager gesendet, wenn sie bezahlt ist. Klicken Sie auf die Bestellreferenz, um Produkte, Lieferadresse, Tracking-Nummer und Rechnung zu sehen.
</aside>

## Wo Ihre Bestellungen sind

Jeder von Ihnen verbundene Kanal (Shopify, eBay, TikTok, WooCommerce und weitere, sowie Ihr manueller Kanal) hat seine eigene Bestellliste.

1. Suchen Sie im linken Menü Ihren Kanal unter <b>Kanäle</b>.
2. Klicken Sie darunter auf <b>Bestellungen</b>.

Die Liste hat diese Spalten: <b>Status</b>, <b>Referenz</b>, <b>Endkunde</b>, <b>Datum</b>, <b>Artikel</b> und <b>Gesamt</b>. Die neuesten Bestellungen stehen oben. Nutzen Sie das Suchfeld, um eine Bestellung anhand ihrer Referenz zu finden.

Die <b>Referenz</b> ist unsere Bestellnummer. Es ist nicht die Bestellnummer in Ihrem Shop und keine Tracking-Nummer. Um die Tracking-Nummer zu finden, siehe [Die Tracking-Nummer einer Bestellung finden](/docs/tracking-numbers).

Bei einem Manual/API-Kanal stehen Bestellungen, die Sie noch vorbereiten, nicht in dieser Liste. Sie stehen unter demselben Kanal in <b>Warenkörbe</b>, bis Sie sie aufgeben.

Um die Liste herunterzuladen, nutzen Sie die Export-Schaltfläche oben auf der Seite und wählen <b>Excel</b> oder <b>CSV</b>.

<!-- screenshot: die Orders-Liste eines Kanals mit der Status-Spalte, einer Referenz mit dem roten Unpaid-Label und der Export-Schaltfläche -->

## Was jeder Status bedeutet

- <b>Übermittelt</b>: Wir haben die Bestellung. Ist sie nicht bezahlt, bleibt sie hier, bis sie bezahlt ist.
- <b>Im Lager</b>: Die Bestellung ist bezahlt und wartet darauf, kommissioniert zu werden.
- <b>Kommissionierung</b>: Das Lager kommissioniert die Produkte.
- <b>Wartend</b>: Die Kommissionierung ist pausiert, zum Beispiel während das Lager ein Produkt prüft.
- <b>Kommissioniert</b>, <b>Wird gepackt</b>, <b>Verpackt</b>: Das Paket wird vorbereitet.
- <b>Abgeschlossen</b>: Die Bestellung ist fakturiert und versandbereit.
- <b>Versendet</b>: Das Paket hat unser Lager verlassen. Die Tracking-Nummer steht bei der Bestellung.
- <b>Storniert</b>: Die Bestellung wird nicht gesendet.

Neben der Referenz sehen Sie manchmal auch kleine Symbole für <b>Premiumversand</b>, <b>Zusatzverpackung</b> und <b>Versicherung</b>, wenn Sie diese für diese Bestellung gewählt haben.

## Unbezahlte Bestellungen

Ein rotes <b>Unbezahlt</b>-Label bedeutet, dass wir den vollen Betrag noch nicht entgegennehmen konnten. Die Bestellung bleibt <b>Übermittelt</b> und wird nicht ans Lager gesendet.

Wenn eine Bestellung aus Ihrem Shop eingeht, bezahlen wir sie so:

1. Zuerst mit Ihrem Guthaben.
2. Reicht das Guthaben nicht, mit Ihren gespeicherten Karten, beginnend mit Ihrer Standardkarte.

Klappt keines von beiden, wartet die Bestellung, und wir senden Ihnen eine E-Mail, dass sie zurückgestellt ist. Meist passiert das, weil für den Kanal keine Karte gespeichert ist. Damit das nicht wieder passiert, speichern Sie eine Karte: siehe [Topping up and paying with balance](/docs/topping-up-and-paying-with-balance).

Um eine wartende Bestellung zu bezahlen:

1. Laden Sie Ihr Guthaben mit mindestens dem fälligen Betrag auf. Siehe [Topping up and paying with balance](/docs/topping-up-and-paying-with-balance).
2. Öffnen Sie die Bestellung erneut. Ein gelbes Feld zeigt <b>Bestellung ... ist noch nicht bezahlt</b> und <b>Ihr Guthaben</b>.
3. Klicken Sie auf die Schaltfläche <b>... mit Guthaben bezahlen</b>. Sie zeigt den fälligen Betrag.

Die Bestellung geht dann ins Lager. Die Schaltfläche erscheint nur, wenn Ihr Guthaben den gesamten fälligen Betrag deckt, während die Bestellung <b>Übermittelt</b> oder <b>Kommissionierung</b> ist.

<b>Hinweis:</b> Wir versuchen Ihre Karte nicht von selbst erneut. Eine wartende Bestellung bleibt wartend, bis Sie sie bezahlen.

## In einer Bestellung

Klicken Sie auf die Bestellreferenz, um sie zu öffnen. Sie sehen:

- Oben eine Zeitleiste mit den Schritten, die die Bestellung durchlaufen hat, und ein Label <b>Bezahlt</b> oder <b>Unbezahlt</b>.
- Ihren Kunden: Name, E-Mail, Telefon und Lieferadresse.
- <b>Gewicht</b>: das geschätzte Gewicht aller Produkte.
- <b>Lieferscheine</b>: die Pakete, ihren Status, und unter <b>Sendungen</b> den Kurier und die Tracking-Nummer. Das PDF-Symbol (<b>Kommissionierliste herunterladen</b>) lädt die Produktliste des Pakets herunter.
- <b>Rechnungen</b>: unsere Rechnung für die Bestellung, zum Öffnen oder als PDF zum Herunterladen. Siehe [Ihre Rechnungen](/docs/invoices).
- Die Preiszusammenfassung: <b>Artikel</b>, Gebühren, <b>Netto</b>, Steuer und <b>Gesamt</b>.

Dies sind die Zusatzgebühren auf dieser Website:

{order_charges}

- Den Tab <b>Transaktionen</b>: jedes Produkt mit seiner <b>Menge</b>. Wurden weniger gesendet als bestellt, wird die gesendete Menge rot über der bestellten Menge angezeigt, die durchgestrichen ist.
- <b>Anmerkungen des Personals</b>, <b>Lieferanweisungen</b> und <b>Weitere Anweisungen</b>. Lieferanweisungen werden auf dem Versandetikett gedruckt.

<!-- screenshot: eine Bestellseite mit der Zeitleiste, dem Delivery-Notes-Feld mit einer Tracking-Nummer und dem Invoices-Feld -->

## Wenn nicht alles gesendet wurde

Manchmal können wir nicht jedes Produkt senden, zum Beispiel wenn eines während der Kommissionierung ausgeht. Die Bestellseite zeigt dann <b>Versendet | Modified</b>, und in der Liste erscheint ein gelbes Warnsymbol neben dem Status. Der Tab <b>Transaktionen</b> zeigt, welche Produkte nicht gesendet wurden. Das Geld für die nicht gesendeten Produkte geht von selbst auf Ihr Guthaben zurück, sobald die Bestellung fakturiert ist.

## Stornierte Bestellungen

Eine stornierte Bestellung zeigt oben ihren Status <b>Storniert</b> und ein rotes Feld <b>Bestellung storniert</b>, wenn ein Grund vermerkt wurde. Geld, das Sie bereits dafür bezahlt haben, geht auf Ihr Guthaben zurück.

Bei einer Shopify-Bestellung gibt es oben auch eine Sync-Schaltfläche (Tooltip <b>Bestellstatus synchronisieren</b>). Klicken Sie darauf, um Shopify mitzuteilen, dass die Bestellung storniert wurde. Sehen Sie <b>Der Bestellstatus in Shopify ist aktuell.</b>, weiß Shopify bereits Bescheid.

Es gibt keine Stornieren-Schaltfläche. Um eine Bestellung zu stornieren, kontaktieren Sie uns im Chat auf unserer Website mit der Bestellreferenz. Wir können nur stornieren, bevor sie versendet ist. Ist die Bestellung erst einmal verpackt, kann es zu spät sein.

## Eine Bewertung hinterlassen

Auf manchen unserer Websites erscheint eine Weile nach Versand einer Bestellung oben eine <b>Rezension</b>-Schaltfläche. Nutzen Sie sie, um die Bestellung und die Produkte zu bewerten.

## Wenn etwas schiefgeht

**Eine Bestellung aus meinem Shop steht nicht in der Liste.** Prüfen Sie dies in dieser Reihenfolge:

- Nur Produkte, die in <b>Meine Produkte</b> dieses Kanals sind, kommen zu uns. Ist keines der Produkte in der Bestellung in <b>Meine Produkte</b>, erscheint die Bestellung nicht unter <b>Bestellungen</b>, weil es nichts gibt, das wir senden könnten.
- Prüfen Sie, ob Sie den richtigen Kanal ansehen. Jeder Kanal hat seine eigene Liste.
- Der Kanal muss noch verbunden sein. Zeigt die Kanalseite, dass er nicht verbunden ist, verbinden Sie ihn zuerst neu.
- **Shopify**: Nur Bestellungen, die Shopify an unseren Fulfilment-Standort sendet, kommen zu uns, und sie kommen als Fulfilment-Anfrage an. Ist ein Produkt der Bestellung nicht in <b>Meine Produkte</b>, wird dieser Teil der Anfrage in Shopify abgelehnt, und der Rest kommt an. Wird die gesamte Anfrage abgelehnt (keines der Produkte ist in <b>Meine Produkte</b>, oder die Bestellung hat keine Lieferadresse), erscheint die Bestellung unter <b>Bestellungen</b> als <b>Storniert</b>, mit dem Grund unter <b>Anmerkungen des Personals</b>. Beheben Sie die Bestellung in Shopify und fordern Sie die Fulfilment erneut an. Eine Bestellung, die von Ihrem eigenen Shop erfüllt wird, bereits erfüllt ist, oder deren Anfrage in Shopify storniert wurde, kommt nicht zu uns. Das ist meist der Grund, warum eine Testbestellung nicht ankommt: Prüfen Sie in Shopify, ob ihre Produkte an unserem Standort gelagert sind.

**Meine Shopify-Fulfillment-Anfrage wurde angenommen, aber ich sehe die zu bezahlende Bestellung nicht.** Suchen Sie unter <b>Bestellungen</b> des Shopify-Kanals nach ihrem Status und einem roten <b>Unbezahlt</b>-Label. Ist sie nicht da, kontaktieren Sie uns im Chat auf unserer Website mit der Shopify-Bestellnummer.

**Die Bestellung ist seit langer Zeit Übermittelt.** Fast immer ist sie unbezahlt. Folgen Sie den Schritten oben unter „Unbezahlte Bestellungen".

**Die Bestellung meldet "Wir können leider nicht nach ... liefern".** Wir liefern von dieser Website nicht in dieses Land. Siehe [Länder, in die wir nicht liefern können](/docs/delivery-restrictions).

**Ein Produkt kam beschädigt an, oder mein Käufer möchte etwas zurückgeben.** Kontaktieren Sie uns im Chat auf unserer Website mit der Bestellreferenz und Fotos. Ihr Käufer darf nichts zurückschicken, bevor es mit uns im Chat vereinbart wurde. Rückerstattungen gehen auf Ihr Guthaben.
