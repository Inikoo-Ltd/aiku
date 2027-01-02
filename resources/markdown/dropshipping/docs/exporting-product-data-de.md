---
title: Produktdaten und Bilder exportieren
summary: Laden Sie die Produkte eines Kanals als CSV-Datei herunter, wählen Sie eigene Spalten und Filter, und laden Sie alle Produktfotos als eine Zip-Datei herunter.
date: 2027-01-02
source_date: 2027-01-02
tags: Produkte, Export, CSV, Bilder, Download, Datenfeed
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
Unter <b>Meine Produkte</b> eines Kanals gibt es drei Download-Schaltflächen: <b>CSV</b> liefert die vollständigen Angaben jedes Produkts in der Liste, <b>⋮</b> lässt Sie die Spalten und Filter für eine kleinere CSV auswählen, und <b>Bilder</b> packt alle Fotos in eine Zip-Datei. Sie können auch ein einzelnes Produkt, eine Familie, Abteilung oder Kollektion von seiner Seite im <b>Katalog</b> herunterladen.
</aside>

## Wo sich die Schaltflächen befinden

1. Öffnen Sie <b>Kanäle</b> im Menü, klicken Sie auf Ihren Kanal und öffnen Sie <b>Meine Produkte</b>.
2. Oben rechts sehen Sie eine Gruppe von Schaltflächen: <b>CSV</b>, <b>⋮</b> und <b>Bilder</b>.

Die Schaltflächen werden nur angezeigt, wenn der Kanal Produkte hat und nicht geschlossen ist, und nicht im Tab <b>Meine Bundles</b>. Die Dateien enthalten nur die Produkte dieses Kanals. Um einen anderen Kanal zu exportieren, öffnen Sie dessen <b>Meine Produkte</b>.

<!-- screenshot: die Schaltflächengruppe CSV / ⋮ / Images oben auf My Products -->

## Vollständige Produktangaben (CSV)

Drücken Sie <b>CSV</b>. Die Datei wird sofort heruntergeladen. Öffnen Sie sie in Excel, Google Sheets oder einem beliebigen Tabellenkalkulationsprogramm. Jede Zeile ist ein Produkt, jede Spalte eine Angabe.

Die Spalten sind:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> oder <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (Ihre eigene Referenz für das Produkt, falls Sie eine festgelegt haben).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (EU-Kosmetiknummer, sofern das Produkt eine hat).
- <b>Price</b>: Ihr Preis für eine Außenverpackung (die Gebindegröße, die Sie bestellen). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: der Produktname.
- <b>Unit RRP</b>: unverbindliche Preisempfehlung für eine Einheit.
- <b>Unit net weight</b> und <b>Package weight (shipping)</b>, in Kilogramm. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> und <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: eine Lagerbestandsstufe, keine Zahl: <b>Normal</b>, <b>Low</b> (unter 20), <b>VeryLow</b> (unter 5), <b>OutofStock</b>, <b>Discontinuing</b> oder <b>Discontinued</b>.
- <b>Images</b>: Links zu den Fotos in voller Größe, durch Kommas getrennt.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: wann sich der jeweilige Teil zuletzt geändert hat.
- <b>Available Quantity</b>: wie viel von diesem Produkt wir jetzt liefern können, gezählt in den Packungen, die Sie bestellen (nicht in den Einzeleinheiten innerhalb einer Packung). Produkte, die wir auf Anfrage herstellen oder bestellen, zeigen immer 250. Sie ist 0, wenn das Produkt nicht zum Verkauf steht.
- <b>For sale</b>: <b>Yes</b> oder <b>No</b>.
- <b>EU responsible person</b>: Name, Adresse und E-Mail des Unternehmens, das in der EU für das Produkt verantwortlich ist.
- <b>Manufacturer</b>: wer das Produkt hergestellt hat. Die Spalte ist leer, wenn uns die Angabe nicht vorliegt.
- <b>Warnings</b> und <b>How to use</b>: die Sicherheitstexte, die uns zum Produkt vorliegen. Manche sind in einer anderen Sprache als der Shop verfasst.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: Links zu den veröffentlichten Dokumenten des Produkts. Mehrere Links sind durch Kommas getrennt, der neueste steht zuerst.

Sets werden nicht mit einbezogen. Um sie einzubeziehen, öffnen Sie <b>⋮</b> und haken zuerst <b>Bundles einbeziehen</b> an.

## Eigene Spalten und Filter

Drücken Sie <b>⋮</b> (<b>Weitere Exportoptionen</b>). Ein Panel öffnet sich:

- <b>Bundles</b>: Haken Sie <b>Bundles einbeziehen</b> an, um Ihre Sets hinzuzufügen. Standardmäßig ist dies ausgeschaltet und gilt für beide CSV-Downloads.
- <b>Zu exportierende Spalten</b>: Haken Sie die gewünschten Spalten an. <b>Alle auswählen</b> und <b>Alle abwählen</b> stehen oben. Die Spalten sind die Codes und Namen von Produkt, Abteilung, Unterabteilung und Familie, Barcode, Materialien, Abmessungen, Gewichte, Ursprungs- und Zollcodes, <b>Lagerbestand</b> (eine Zahl), <b>Status</b> (<b>Auf Lager</b> oder <b>Nicht vorrätig</b>), <b>Zu verkaufen</b> und <b>Daten aktualisiert</b>. Die letzten Spalten sind die Sicherheitsdaten der vollständigen CSV: verantwortliche Person, Hersteller, Warnhinweise, Gebrauchsanweisung und Links zu den Dokumenten.
- <b>Produktstatus</b>: <b>Aktiv</b>, <b>Auslaufend</b>, <b>Ausgelaufen</b>. Zu Beginn ist nur <b>Aktiv</b> angehakt.
- <b>Produktverkaufsstatus</b>: <b>Produkte ausschließen, die nicht zum Verkauf stehen</b>, <b>Nicht vorrätige Produkte ausschließen</b>, <b>Nur Produkte, die nicht zum Verkauf stehen</b>.

Drücken Sie <b>Erweiterte Eigenschaften exportieren</b>. Die Datei öffnet sich in einem neuen Tab und wird heruntergeladen. Diese Datei enthält keine Preise, Beschreibungen oder Bildlinks: Nutzen Sie dafür die vollständige <b>CSV</b>.

<!-- screenshot: das Panel Export Options mit Columns to Export, Product State und Product Sale Status -->

## Alle Produktfotos (Zip)

1. Drücken Sie <b>Bilder</b>. Ein Fenster zeigt <b>Your download images request is being processed.</b> Wir sammeln die Fotos jedes Produkts in der Liste.
2. Sobald es fertig ist, zeigt das Fenster <b>Ihre Bilder stehen zum Herunterladen bereit.</b> Drücken Sie <b>Herunterladen</b> und speichern Sie die Zip-Datei.
3. Die Schaltfläche zeigt nun <b>Bilder herunterladen</b>. Halten Sie die Maus darüber, um zu sehen, wie lange der Link noch funktioniert. Der Link läuft einen Tag nach seiner Erstellung ab.

Jedes Foto ist mit dem Produktcode und einer Nummer benannt, zum Beispiel <b>abc-01__12345.jpg</b>, damit Sie erkennen, zu welchem Produkt es gehört.

Immer wenn Produkte im Kanal hinzugefügt oder geändert werden, wird die alte Zip-Datei gelöscht. Drücken Sie erneut <b>Bilder</b>, um eine neue zu erstellen.

Es gibt in diesem Download keine Produktvideos.

## Ein einzelnes Produkt, eine Familie oder eine Kollektion

Öffnen Sie im <b>Katalog</b> ein Produkt, eine Familie, eine Unterabteilung, eine Abteilung oder eine Kollektion. Oben rechts:

- <b>CSV</b> lädt dessen Produkte mit denselben Spalten wie die vollständige CSV herunter.
- Auf den Seiten von Produkt, Familie und Kollektion drücken Sie <b>⋮</b> und wählen unter <b>Wählen Sie einen anderen Download-Dateityp</b> die Option <b>Bilder</b>, um deren Fotos als Zip-Datei herunterzuladen.

Auf den Katalogseiten unserer Website hat jede Familie und jedes Produkt in der Liste zwei Download-Symbole: <b>Produkte herunterladen (CSV)</b> und <b>Bilder herunterladen (ZIP)</b>.

## Wenn etwas schiefgeht

- **Ich sehe die Schaltflächen CSV und Bilder nicht.** Der Kanal hat noch keine Produkte, der Kanal ist geschlossen, oder Sie befinden sich im Tab <b>Meine Bundles</b>. Fügen Sie zuerst Produkte hinzu, oder gehen Sie zurück zum Tab <b>Meine Produkte</b>.
- **Die CSV enthält weniger Produkte als Meine Produkte.** Die vollständige <b>CSV</b> lässt Sets aus. Die Datei <b>Erweiterte Eigenschaften exportieren</b> verwendet außerdem die Filter <b>Produktstatus</b> und <b>Produktverkaufsstatus</b>: Haken Sie alle Zustände an, um alles zu erhalten.
- **"Wählen Sie mindestens eine Spalte aus".** Haken Sie mindestens eine Spalte unter <b>Zu exportierende Spalten</b> an.
- **Der Link zu den Bildern zeigt Abgelaufen oder lässt sich nicht öffnen.** Drücken Sie erneut <b>Bilder</b>, um eine neue Zip-Datei zu erstellen.
- **Die Zip-Datei enthält nur eine Datei namens error.txt.** Keines der Produkte in der Liste hat ein Foto. Prüfen Sie, ob der Kanal Produkte hat.
- **Manufacturer, Warnings oder eine Dokumentspalte ist leer.** Uns liegt diese Angabe zum Produkt nicht vor. Nicht jedes Produkt braucht jedes Dokument. Ein Set aus mehreren Produkten hat keine Dokumentlinks: Sehen Sie bei den einzelnen Produkten darin nach.
- **Excel zeigt seltsame Buchstaben an.** Öffnen Sie die Datei mit <b>Data → From Text/CSV</b> und wählen Sie UTF-8, oder öffnen Sie sie in Google Sheets.
- **"Der Datenfeed für ... ist noch nicht verfügbar. Bitte versuchen Sie es später erneut."** Die Datei für diese Familie oder Abteilung wird noch erstellt. Versuchen Sie es in ein paar Minuten erneut.
