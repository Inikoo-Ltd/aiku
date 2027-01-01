---
title: Zahlungskarten und -optionen
summary: Wie Sie Bestellungen bezahlen, welche Zahlungsmethoden die Kasse anbietet, und wie Sie eine Karte speichern, damit Bestellungen aus Ihren verbundenen Shops automatisch bezahlt werden.
date: 2026-09-25
source_date: 2026-09-25
tags: Zahlung, Karte, Gespeicherte Karten, Kasse, PayPal, Apple Pay, Google Pay, Automatische Zahlung
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Ihr Guthaben wird immer zuerst verwendet. Was das Guthaben nicht deckt, bezahlen Sie an der Kasse unter <b>Online-Zahlungen</b>: Karte, Apple Pay, Google Pay, PayPal und weitere Methoden, je nach Land und Gerät. Bestellungen aus Ihren verbundenen Shops werden ohne Ihr Zutun bezahlt: zuerst aus Ihrem Guthaben, dann von einer Karte, die Sie unter <b>Gespeicherte Karten</b> gespeichert haben. Speichern Sie eine Karte, oder halten Sie Ihr Guthaben aufgeladen, damit diese Bestellungen nicht unbezahlt bleiben.
</aside>

## Zwei Arten, wie Bestellungen bezahlt werden

- <b>Bestellungen, die Sie selbst anlegen</b> (manuelle Bestellungen): Sie bezahlen an der Kasse, während Sie zusehen.
- <b>Bestellungen aus Ihren verbundenen Shops</b> (Shopify, WooCommerce, eBay, TikTok und weitere, oder über die API): niemand ist an der Kasse, also übernehmen wir die Zahlung selbst. Wir nutzen zuerst Ihr Guthaben, dann Ihre gespeicherten Karten. Siehe [Guthaben aufladen und damit bezahlen](/docs/topping-up-and-paying-with-balance).

## An der Kasse bezahlen

1. Drücken Sie auf dem <b>Dashboard</b> unter <b>Schnellzugriffe (Shortcuts)</b> auf <b>Manuelle Bestellung erstellen</b>.
2. Wählen Sie unter <b>Endkunden auswählen</b> die Person, an die Sie versenden, oder drücken Sie <b>Neuen Kunden hier anlegen</b>. Drücken Sie <b>Bestellung erstellen</b>.
3. Fügen Sie Produkte zum Warenkorb hinzu, prüfen Sie die Adresse und drücken Sie <b>Weiter zur Kasse</b>. Deckt Ihr Guthaben die gesamte Bestellung, zeigt der Warenkorb stattdessen <b>Bestellung aufgeben</b>: drücken Sie darauf, und die Bestellung wird aus Ihrem Guthaben bezahlt.
4. Die Kasse zeigt Ihre <b>Bestellnummer</b> und die Zusammenfassung. Haben Sie Guthaben, wird es zuerst verwendet: Sie sehen, wie viel mit Guthaben bezahlt wird, und <b>Bitte zahlen Sie den Restbetrag mit Ihrer bevorzugten Methode unten:</b>.
5. Wählen Sie unter <b>Online-Zahlungen</b>, wie Sie den Rest bezahlen, und folgen Sie den Schritten. Ihre Bank fragt Sie möglicherweise, die Zahlung in ihrer App oder mit einem Code zu bestätigen.
6. Nach der Zahlung sehen Sie <b>Zahlung erfolgt. Warte auf Bestätigung...</b>. Sobald die Zahlung bestätigt ist, wird die Bestellung an unser Lager gesendet.

Deckt Ihr Guthaben die gesamte Bestellung, gibt es kein Zahlungsformular: Sie sehen nur <b>Bestellung aufgeben</b>.

<!-- screenshot: die Kassenseite mit der Bestellzusammenfassung und dem Online-payments-Formular mit Karte, Apple Pay und PayPal -->

## Welche Zahlungsmethoden Sie nutzen können

Das Formular <b>Online-Zahlungen</b> zeigt die Methoden, die für Ihr Land, Ihre Währung und Ihr Gerät funktionieren. Kunden nutzen:

- Debit- und Kreditkarten
- Apple Pay (auf Apple-Geräten) und Google Pay
- PayPal
- Klarna
- In manchen europäischen Ländern: iDEAL, Przelewy24 und Bancontact

Sehen Sie eine erwartete Methode nicht, ist sie für Ihr Land, Ihre Währung oder Ihr Gerät nicht verfügbar. Banküberweisung und Nachnahme werden an der Dropshipping-Kasse nicht angeboten.

## Eine Karte für automatische Zahlungen speichern

Gespeicherte Karten werden genutzt, um Bestellungen aus Ihren verbundenen Shops zu bezahlen, wenn Ihr Guthaben nicht ausreicht.

Der Punkt <b>Gespeicherte Karten</b> erscheint im linken Menü, sobald Sie einen Shop verbunden, ein API-Token erstellt oder eine Karte gespeichert haben. Ein kleiner Punkt daneben bedeutet, dass Sie noch keine gespeicherte Karte haben.

So speichern Sie eine Karte:

1. Drücken Sie <b>Gespeicherte Karten</b> im linken Menü. Die Seite heißt <b>Kreditkarten-Dashboard</b>.
2. Drücken Sie oben <b>Kreditkarte speichern</b> (oder <b>Kreditkarte hinzufügen</b> über Ihrer Kartenliste).
3. Geben Sie Ihre Kartendaten ein. Ihre Bank bittet Sie um eine Bestätigung. Das ist nötig, damit wir die Karte später ohne Ihr Zutun belasten können.
4. Die Karte erscheint in der Liste, die <b>Kartentyp</b>, <b>Abgelaufen</b>-Status, <b>Letzte 4 Ziffern</b> und <b>Hinzugefügt am</b> zeigt.

Hier können nur Karten gespeichert werden. Apple Pay, Google Pay und PayPal können nicht für automatische Zahlungen gespeichert werden.

<!-- screenshot: das Credit Card Dashboard mit einer als Standard markierten Karte und den Schaltflächen „Set as default" und „Unlink" -->

## Mehr als eine Karte

- Die Standardkarte hat ein grünes Häkchen. Drücken Sie <b>Als Standard festlegen</b> bei einer anderen Karte, um sie zuerst zu nutzen.
- Müssen wir eine Bestellung bezahlen, versuchen wir zuerst die Standardkarte, dann Ihre anderen Karten, eine nach der anderen, bis eine funktioniert.
- Um eine Karte zu entfernen, drücken Sie <b>Verknüpfung aufheben</b> und bestätigen.

Prüfen Sie das Ablaufdatum Ihrer Karten. Läuft eine Karte ab, speichern Sie die neue und entfernen Sie die alte.

## Wenn etwas schiefgeht

- <b>Da ist etwas schiefgelaufen</b> / <b>Die Kommunikation mit dem Zahlungsdienst ist fehlgeschlagen.</b>: Die Zahlung ist nicht gestartet. Aktualisieren Sie die Kassenseite und versuchen Sie es erneut, oder wählen Sie eine andere Methode.
- <b>Zahlung wird noch bearbeitet</b> / <b>Ihre Bestellung wird automatisch abgeschickt, sobald die Zahlung bestätigt ist.</b>: Ihre Bank hat noch nicht bestätigt. Zahlen Sie nicht erneut. Prüfen Sie die Bestellung in ein paar Minuten.
- <b>Bestellung bereits aufgegeben</b> / <b>Diese Bestellung wurde bereits aufgegeben und kann nicht erneut bezahlt werden.</b>: Die Bestellung ist bereits bezahlt. Sie werden zur Bestellseite weitergeleitet.
- <b>Online-Zahlungen sind vorübergehend nicht möglich.</b>: Der Zahlungsdienst antwortet nicht. Versuchen Sie es später erneut, oder laden Sie Ihr Guthaben auf und bezahlen Sie damit.
- <b>Datei fehlt</b>: Für ein Einlegeblatt in Ihrer Bestellung fehlt eine Datei. Gehen Sie zurück zum Warenkorb und laden Sie die Datei vor der Kasse hoch.
- <b>Wir können leider nicht nach … liefern</b> oder <b>Ihre aktuelle Rechnungsadresse (…) ist nicht zulässig</b>: Wir können für diese Adresse keine Zahlung entgegennehmen. Ändern Sie die Adresse, oder kontaktieren Sie uns im Chat auf unserer Website.
- Eine Bestellung aus Ihrem Shop zeigt <b>Unbezahlt</b>, und Sie haben eine E-Mail erhalten, dass sie zurückgestellt ist: Ihr Guthaben reichte nicht, und keine gespeicherte Karte hat funktioniert. Laden Sie Ihr Guthaben auf und drücken Sie bei der Bestellung <b>… mit Guthaben bezahlen</b>. Siehe [Guthaben aufladen und damit bezahlen](/docs/topping-up-and-paying-with-balance).
- Ihre Karte wurde bei einer automatischen Zahlung abgelehnt: Ihre Bank hat die Belastung zurückgewiesen. Prüfen Sie sie unter <b>Gespeicherte Karten</b> — sie könnte abgelehnt oder abgelaufen sein — laden Sie dann Ihr Guthaben auf und zahlen Sie damit, oder speichern Sie eine andere Karte und legen Sie sie als Standard fest.
