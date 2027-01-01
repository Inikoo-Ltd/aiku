---
title: Produkte im Manual/API-Kanal verwalten
summary: Fügen Sie die von Ihnen verkauften Produkte zu My Products in einem Manual/API-Kanal hinzu, importieren Sie sie aus einer Tabelle oder einem anderen Kanal, laden Sie Ihre Produktdaten und Bilder herunter, und entfernen Sie Produkte, die Sie nicht mehr verkaufen.
date: 2026-09-25
source_date: 2026-09-25
tags: manuell, API, Meine Produkte, Portfolio, Produkte hinzufügen, Import, CSV, Bilder
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
<b>Meine Produkte</b> ist die Liste der Produkte, die Sie in einem Kanal verkaufen. Öffnen Sie sie unter Ihrem Manual/API-Kanal und drücken Sie <b>Produkte hinzufügen</b>, um Produkte aus unserem Katalog auszuwählen. Bei einem Manual/API-Kanal wird nichts irgendwohin hochgeladen: Die Liste dient Ihrem eigenen Gebrauch und der API. Sie brauchen sie nicht, um manuell Bestellungen aufzugeben. Um ein Produkt nicht mehr zu verkaufen, drücken Sie die Schaltfläche <b>X</b> in seiner Zeile.
</aside>

## Meine Produkte öffnen

Gehen Sie im Menü zu Ihrem Manual/API-Kanal und öffnen Sie <b>Meine Produkte</b>. Sie können auch <b>Alle anzeigen</b> im Feld <b>Produkte</b> der Kanalseite drücken.

Ist die Liste leer, zeigt die Seite <b>Sie haben keine Artikel in Ihrem Portfolio</b> und eine Schaltfläche <b>Produkt hinzufügen</b>.

Jede Produktzeile zeigt das Bild, Name und Code, unseren Lagerbestand (<b>Lagerbestand:</b>), das Gewicht, Ihren Preis (<b>Preis:</b>) und die unverbindliche Preisempfehlung (<b>UVP:</b>).

## Produkte hinzufügen

1. Drücken Sie <b>Produkte hinzufügen</b>.
2. Ein Fenster <b>Fügen Sie Ihrem Produkt Produkte hinzu</b> öffnet sich.
3. Wählen Sie, wonach Sie suchen möchten: <b>Produkt</b> durchsucht Produktnamen und -codes, <b>Abteilung</b>, <b>Unterabteilung</b> und <b>Familie</b> finden die Produkte in einer Gruppe mit diesem Namen.
4. Geben Sie etwas in das Suchfeld ein und haken Sie die gewünschten Produkte an.
5. Drücken Sie <b>Hinzufügen … products and close</b>. Die Zahl zeigt, wie viele Sie angehakt haben.

<!-- screenshot: das Fenster Add products mit dem Filter Product / Department / Sub-department / Family und der Schaltfläche Add products and close -->

Sie sehen <b>Portfolios erfolgreich hinzugefügt</b>, und die Produkte erscheinen in der Liste.

## Viele Produkte auf einmal hinzufügen

### Aus einer Tabelle

1. Drücken Sie die Upload-Schaltfläche neben <b>Produkte hinzufügen</b> (Tooltip <b>Import aus einer XLSX-Datei</b>).
2. Drücken Sie im Fenster <b>Massenimport von Portfolios</b> auf <b>Vorlage herunterladen (.xlsx)</b>.
3. Füllen Sie die Spalte <b>sku</b> mit unseren Produktcodes aus, eine pro Zeile. Die Spalte <b>title</b> ist optional.
4. Laden Sie die Datei hoch.

Zeilen werden übersprungen, wenn der Code nicht in unserem Shop existiert oder das Produkt nicht zum Verkauf steht. Der Upload-Verlauf zeigt, was hinzugefügt wurde und was fehlgeschlagen ist.

### Aus einem anderen Kanal

Haben Sie bereits Produkte in einem anderen Kanal, können Sie diese kopieren. Drücken Sie die Schaltfläche mit den drei Punkten neben <b>Produkte hinzufügen</b>. Wählen Sie unter <b>Portfolio aus Kanal klonen:</b> den Kanal, aus dem kopiert werden soll. Die Zahl in Klammern zeigt, wie viele Produkte er hat. Das Kopieren läuft im Hintergrund, und die Seite lädt neu, sobald es fertig ist.

## Produkte in Ihrer Liste finden

Nutzen Sie das Suchfeld oder die Filterschaltflächen über der Liste:

- <b>Nur zum Verkauf</b>: Produkte, die Sie jetzt bestellen können.
- <b>Nicht zum Verkauf</b>: Produkte, die wir derzeit nicht verkaufen.
- <b>Ausgelaufen</b>: Produkte, die wir nicht mehr verkaufen werden.
- <b>Nicht vorrätig</b>: Produkte, die derzeit nicht vorrätig sind.

Ein durchgestrichenes Kästchen-Symbol bedeutet, dass das Produkt eingestellt ist. Sein Tooltip sagt <b>Diese Produktlinie wurde eingestellt. Bitte entfernen Sie diesen Artikel.</b> Ein durchgestrichenes Geld-Symbol bedeutet <b>Diese Produktlinie ist derzeit nicht im Angebot.</b> Entfernen Sie diese Produkte von Ihrer eigenen Website, damit Ihre Käufer sie nicht bestellen können.

## Produktdaten und Bilder für Ihre Website erhalten

Bei einem Manual/API-Kanal laden wir keine Produkte auf Ihre Website hoch. Holen Sie sich die Daten hier:

- <b>CSV</b>: lädt Ihre Produktliste mit Preisen, Lagerbestand und Beschreibungen herunter.
- Die Schaltfläche mit den drei Punkten neben <b>CSV</b> öffnet <b>Exportoptionen</b>. Wählen Sie die Spalten, den <b>Produktstatus</b> und den <b>Produktverkaufsstatus</b>, und drücken Sie dann <b>Erweiterte Eigenschaften exportieren</b>. Haken Sie <b>Bundles einbeziehen</b> an, um Ihre Sets hinzuzufügen.
- <b>Bilder</b>: bereitet einen Download der Bilder Ihrer Produkte vor. Sobald er fertig ist, drücken Sie <b>Bilder herunterladen</b>. Der Link funktioniert nur für eine begrenzte Zeit, die im Tooltip der Schaltfläche angezeigt wird.
- Über die API kann Ihr System dieselbe Liste lesen und als CSV- oder JSON-Feed herunterladen. Siehe [Der Manual/API-Kanal](/docs/manual-and-api-channel).

Lagerbestand und Preise ändern sich. Laden Sie die Liste erneut herunter, oder lesen Sie sie über die API, ausreichend oft, damit Ihre Website aktuell bleibt.

## Ein Produkt entfernen

Drücken Sie die Schaltfläche <b>X</b> in der Zeile des Produkts (Tooltip <b>Produkt aus der Liste entfernen</b>). Das Produkt verschwindet aus Ihrer Liste. Bereits mit ihm aufgegebene Bestellungen bleiben unverändert. Sie können es später mit <b>Produkte hinzufügen</b> wieder hinzufügen.

## Wenn etwas schiefgeht

- <b>Ich finde ein Produkt im Fenster Produkte hinzufügen nicht.</b> Prüfen Sie, ob Sie im richtigen Tab suchen: <b>Produkt</b> sucht nach Produktnamen und -codes, <b>Familie</b> und <b>Abteilung</b> suchen nach Gruppennamen. Das Fenster zeigt keine Produkte, die bereits in Ihrer Liste sind, nicht zum Verkauf stehen oder eingestellt sind.
- <b>Beim Hochladen meiner Tabelle wurden Zeilen übersprungen, mit der Meldung "SKU in diesem Shop nicht gefunden".</b> Der Code in der Spalte <b>sku</b> ist auf dieser Website keiner unserer Produktcodes. Kopieren Sie den Code genau so, wie er am Produkt angezeigt wird.
- <b>Beim Hochladen meiner Tabelle wurden Zeilen übersprungen, mit der Meldung "Das Produkt steht nicht zum Verkauf".</b> Wir verkaufen dieses Produkt derzeit nicht. Lassen Sie es aus.
- <b>Ein Produkt wird als eingestellt oder nicht verkäuflich angezeigt.</b> Sie können es nicht bestellen. Entfernen Sie es von Ihrer eigenen Website und aus <b>Meine Produkte</b>.
- <b>Ein Produkt ist nicht vorrätig.</b> Es bleibt in Ihrer Liste. Nutzen Sie <b>Nicht vorrätig</b>, um diese Produkte zu finden und sie bis zur Wiederverfügbarkeit auf Ihrer Website zu verbergen.
- <b>Der Download-Link für die Bilder funktioniert nicht mehr.</b> Der Link ist abgelaufen. Drücken Sie erneut <b>Bilder</b>, um einen neuen zu erstellen.
- <b>Meine Produkte sind nicht auf meiner Website.</b> Von einem Manual/API-Kanal laden wir nie hoch. Laden Sie sie selbst mit dem CSV-Download oder der API. Verkaufen Sie auf einer auf der Seite <b>Vertriebskanal hinzufügen</b> gezeigten Plattform, wie Shopify, WooCommerce, eBay oder TikTok Shop, verbinden Sie diese Plattform als eigenen Kanal, und Produkte werden für Sie hochgeladen.
