---
title: Produkte auf WooCommerce verwalten
summary: Fügen Sie unsere Produkte zu Ihrem WooCommerce-Kanal hinzu, erstellen Sie sie in Ihrem Shop, oder verknüpfen Sie sie mit bereits verkauften Produkten, halten Sie den Lagerbestand aktuell, und beheben Sie Upload-Fehler.
date: 2026-09-25
source_date: 2026-09-25
tags: WooCommerce, Produkte, Upload, Verknüpfen, SKU, Lagerbestand
category: products
series: woocommerce
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Öffnen Sie Ihren WooCommerce-Kanal und gehen Sie zu <b>Meine Produkte</b>. Drücken Sie <b>Produkte hinzufügen</b> und wählen Sie die zu verkaufenden Produkte aus. Senden Sie dann jedes an Ihren Shop: <b>Neues Produkt erstellen</b> legt ein neues Produkt in WooCommerce an, und <b>Mit diesem Produkt abgleichen</b> verknüpft es mit einem bereits in Ihrem Shop vorhandenen Produkt. Ein grünes Häkchen bedeutet, dass das Produkt live ist und wir seinen Lagerbestand aktuell halten.
</aside>

## Ihre Produktliste öffnen

1. Öffnen Sie <b>Kanäle</b> im Menü und klicken Sie auf den Namen Ihres WooCommerce-Shops.
2. Drücken Sie auf dem Kanal-Dashboard <b>Alle anzeigen</b> unter <b>Produkte</b>. Die Seite <b>Meine Produkte</b> öffnet sich.

Zeigt die Seite <b>Ihr Kanal ist noch nicht mit der Plattform verbunden</b>, beheben Sie zuerst die Verbindung. Siehe [Connecting your WooCommerce store](connecting-woocommerce).

## Produkte zu Ihrer Liste hinzufügen

1. Drücken Sie <b>Produkte hinzufügen</b>. Das Fenster <b>Wählen Sie Produkte aus, die zum Shop hinzugefügt werden sollen</b> öffnet sich.
2. Suchen Sie nach Name oder Code. Sie können statt einzelner Produkte auch eine ganze <b>Abteilung</b>, <b>Unterabteilung</b> oder <b>Familie</b> wählen.
3. Haken Sie die gewünschten Produkte an. Drücken Sie <b>Hinzufügen</b>. Die Schaltfläche zeigt, wie viele Sie ausgewählt haben.

Die Produkte befinden sich nun in Ihrer Liste, sind aber noch nicht in Ihrem WooCommerce-Shop. Sie müssen sie zuerst anlegen oder verknüpfen.

Sie können auch viele Produkte auf einmal aus einer Tabelle hinzufügen, mit der Upload-Schaltfläche neben <b>Produkte hinzufügen</b> (<b>Import aus einer XLSX-Datei</b>). Haben Sie Produkte in einem anderen Kanal, lässt Sie die Schaltfläche <b>⋮</b> ein <b>Portfolio aus Kanal klonen</b> ausführen.

<!-- screenshot: das Fenster Select products to be added to shop mit einigen angehakten Produkten und der Schaltfläche Add -->

## Produkte an Ihren Shop senden

Jedes Produkt hat eine Spalte <b>Woo Commerce product</b>. Was Sie dort sehen, hängt vom Produkt ab:

- <b>Neues Produkt erstellen</b>: legt ein neues Produkt in Ihrem WooCommerce-Shop an, mit Name, Beschreibung und Preis aus Ihrer Produktliste sowie unseren Bildern, der SKU, dem Barcode, dem Gewicht, den Abmessungen und dem Lagerbestand.
- <b>Mit diesem Produkt abgleichen</b>: Wir haben in Ihrem Shop ein Produkt mit derselben SKU oder einem ähnlichen Namen gefunden. Prüfen Sie, ob es das richtige ist, und drücken Sie es dann, um die beiden zu verknüpfen. Nutzen Sie dies, wenn Sie das Produkt bereits verkaufen und kein zweites Exemplar möchten.
- <b>Wählen Sie ein anderes Produkt aus Ihrem Shop</b> (wenn wir eine mögliche Übereinstimmung gefunden haben) oder <b>Ordnen Sie es einem vorhandenen Produkt in Ihrem Shop zu</b> (wenn wir keine gefunden haben): öffnet eine Liste der Produkte in Ihrem Shop. Suchen Sie das Produkt, wählen Sie es aus und drücken Sie <b>... mit dem ausgewählten Artikel auf Ihrer Plattform verknüpfen</b>.

Hat es funktioniert, zeigt das Produkt ein grünes Häkchen und den Namen Ihres WooCommerce-Produkts. Von da an halten wir seinen Lagerbestand aktuell. Um es später mit einem anderen WooCommerce-Produkt zu verknüpfen, drücken Sie <b>Linken Eintrag ändern</b>.

Wenn Sie ein Produkt verknüpfen, verknüpfen wir es nur und aktualisieren seinen Lagerbestand. Name, Beschreibung, Preis oder Bilder, die Sie bereits in WooCommerce haben, ändern wir nicht.

<!-- screenshot: Zeilen in My Products mit Create new product, Match with this product, und einem grünen Häkchen bei einem verknüpften Produkt -->

### Mehrere Produkte auf einmal

- Haken Sie mehrere Produkte in der Liste an. Über der Liste erscheinen Schaltflächen: <b>Neu erstellen</b> sendet sie alle als neue Produkte, <b>Übereinstimmung</b> verknüpft sie mit Produkten in Ihrem Shop mit derselben SKU.
- Sind manche Produkte noch nicht in Ihrem Shop, sehen Sie <b>Sie haben ... Produkte, die noch nicht synchronisiert wurden</b>. Drücken Sie <b>Alle als neue Produkte hochladen</b>, um sie alle anzulegen, oder <b>Alle mit dem Standardprodukt abgleichen</b>, um jedes Produkt mit derselben SKU in Ihrem Shop zu verknüpfen.

Große Uploads laufen im Hintergrund und zeigen ein Fortschrittsfenster. Sie können währenddessen weiterarbeiten.

Der Abgleich sucht nach unserer SKU oder unserem Produktcode in Ihrem Shop. Groß- und Kleinschreibung spielt keine Rolle. Weichen Ihre SKUs von unseren ab, nutzen Sie <b>Ordnen Sie es einem vorhandenen Produkt in Ihrem Shop zu</b> und wählen Sie das Produkt selbst.

## Was wir an WooCommerce senden

- Name, Beschreibung und Preis aus Ihrer Produktliste.
- Unsere Bilder, SKU und Barcode (als GTIN, UPC, EAN oder ISBN).
- Gewicht in der von Ihrem Shop verwendeten Einheit, sowie Abmessungen, sofern vorhanden.
- Ursprungsland und Zutaten als Produktattribute, sowie Links zu Produktdokumenten in der Beschreibung.
- Der Lagerbestand, den Sie verkaufen können. Produkte, die zum Verkauf stehen, werden veröffentlicht. Produkte, die nicht vorrätig, bald verfügbar oder noch nicht bereit sind, werden als Entwürfe gespeichert.

Wir wählen keine Kategorie für Sie aus. Neue Produkte kommen ohne Kategorie an, fügen Sie also Ihre eigenen Kategorien in WooCommerce hinzu.

## Lagerbestand und Preise

Wir senden Lagerbestandsänderungen automatisch an Ihren Shop. Drücken Sie oben in <b>Meine Produkte</b> auf <b>Lagerbestand aktualisieren</b>, um den aktuellen Lagerbestand aller Ihrer Produkte sofort an diesen Kanal zu senden.

In <b>Vertriebskanal verwalten</b> können Sie ändern, wie der Lagerbestand angezeigt wird:

- <b>Lagerbestands-Update</b>: automatische Lagerbestandsaktualisierungen ein- oder ausschalten.
- <b>Maximal angezeigte Menge</b>: die höchste in Ihrem Shop angezeigte Bestandszahl, selbst wenn wir mehr haben.
- <b>Lagerbestandsschwelle</b>: Fällt unser Lagerbestand auf diese Zahl, zeigt das Produkt in Ihrem Shop als nicht vorrätig an.

Ihre <b>Preispolitik</b> in <b>Vertriebskanal verwalten</b> legt den Preis von Produkten fest, die Sie ab jetzt hinzufügen. Bereits in Ihrer Liste vorhandene Produkte ändert sie nicht. Um deren Preise zu ändern, haken Sie sie an und drücken Sie <b>Preis bearbeiten</b>.

## Produkte entfernen

Es gibt drei Wege, ein Produkt zu entfernen. Wählen Sie sorgfältig, denn die Totenkopf-Schaltfläche löscht das Produkt auch aus Ihrem WooCommerce-Shop.

- Die Totenkopf-Schaltfläche in einer Produktzeile bittet um Bestätigung und entfernt das Produkt dann aus Ihrer Liste sowie, falls verknüpft, dauerhaft aus Ihrem WooCommerce-Shop. Es landet nicht im WooCommerce-Papierkorb.
- <b>Verknüpfung aufheben & Löschen</b> (nach dem Anhaken von Produkten) entfernt die angehakten Produkte aus Ihrer Liste und löscht die verknüpften auch aus Ihrem WooCommerce-Shop. Wenn ein Produkt in Ihrem WooCommerce-Shop bleiben soll, verwenden Sie es nicht: nicht verknüpfte Produkte bleiben in Ihrem Shop.
- <b>Verknüpfung aufheben</b> (nach dem Anhaken von Produkten) behält die Produkte in Ihrer Liste und in WooCommerce, hebt aber die Verknüpfung auf. Wir aktualisieren ihren Lagerbestand nicht mehr. Sie können sie später erneut abgleichen.

Löschen Sie ein verknüpftes Produkt selbst in WooCommerce, entfernen wir es auch aus Ihrer Liste.

Produkte, die wir nicht mehr verkaufen, zeigen ein rotes Zeichen. <b>Diese Produktlinie wurde eingestellt. Bitte entfernen Sie diesen Artikel.</b> bedeutet, dass Sie es aus Ihrem Shop entfernen sollten. <b>Diese Produktlinie ist derzeit nicht im Angebot.</b> bedeutet, dass Sie es derzeit nicht hochladen können.

## Prüfen, was passiert ist

Öffnen Sie den Tab <b>Protokolle</b> (das Uhr-Symbol rechts neben den Tabs), um jeden Upload zu sehen, ob er funktioniert hat, und die Meldung, die Ihr Shop zurückgesendet hat.

Die Spalte <b>Status</b> zeigt drei Häkchen für jedes Produkt: <b>Hat eine gültige Plattform-Produkt-ID</b>, <b>Existiert auf der Plattform</b> und <b>Plattformstatus</b>. Drei grüne Häkchen bedeuten, dass das Produkt verknüpft und live ist.

## Wenn etwas schiefgeht

Schlägt ein Upload fehl, zeigt die Produktzeile die Meldung Ihres Shops und einen kurzen Hinweis. Die häufigsten:

- <b>Der Shop antwortete mit einer Webseite anstelle von Daten</b>, ein 503-Fehler, eine Zeitüberschreitung, oder eine leere Antwort: Ihre Website ist nicht erreichbar, zu langsam, im Wartungsmodus, oder blockiert uns. Dies ist das häufigste Upload-Problem. Prüfen Sie, ob Ihre Website im Browser öffnet, bitten Sie Ihren Hosting-Anbieter, unsere Server zuzulassen, und laden Sie dann erneut hoch.
- <b>In Ihrem Shop gibt es bereits ein Produkt mit dieser SKU</b>, <b>Invalid or duplicated SKU</b>, oder <b>product with SKU ... already present in the lookup table</b>: Ihr Shop hat bereits ein Produkt mit dieser SKU. Drücken Sie <b>Neues Produkt erstellen</b>, versuchen wir, es selbst mit diesem Produkt zu verknüpfen. Zeigt die Meldung weiterhin, gleichen Sie das Produkt von Hand mit <b>Ordnen Sie es einem vorhandenen Produkt in Ihrem Shop zu</b> ab. Finden Sie das Produkt in Ihrem Shop nicht, sehen Sie im WooCommerce-Papierkorb nach: Ein gelöschtes Produkt behält die SKU, bis Sie es endgültig löschen.
- <b>Invalid or duplicated GTIN</b>: Ein anderes Produkt in Ihrem Shop hat bereits denselben Barcode (GTIN, UPC, EAN oder ISBN). Verknüpfen Sie mit diesem Produkt, oder entfernen Sie den Barcode vom anderen Produkt in WooCommerce, und laden Sie dann erneut hoch.
- <b>Ihr Shop konnte die Produktbilder nicht speichern</b>: Der WordPress-Upload-Ordner ist nicht beschreibbar. Bitten Sie Ihren Hosting-Anbieter, die Ordnerberechtigungen zu korrigieren, und laden Sie dann erneut hoch.
- <b>Das mit Ihrem Shop verbundene Konto darf keine Produkte erstellen</b> (oder sie zu bearbeiten oder zu lesen): Die Schlüssel haben keine <b>Read/Write</b>-Berechtigung. Verbinden Sie den Kanal mit einem Administrator-Konto erneut.
- <b>Ihr Shop hat die Zugangsdaten abgelehnt</b>: Die Schlüssel wurden in WooCommerce gelöscht oder geändert. Drücken Sie auf der Kanalseite <b>Erneut verbinden</b>.
- <b>Dieses Produkt ist in Ihrem Shop nicht mehr vorhanden</b>: Das Produkt wurde in WooCommerce gelöscht. Legen Sie es erneut an, oder verknüpfen Sie es mit einem anderen Produkt.
- Die Schaltfläche <b>Produkte hinzufügen</b> fehlt: Ihr Shop hat beim letzten Versuch, ihn zu erreichen, nicht geantwortet, daher haben wir den Kanal pausiert. Prüfen Sie, ob Ihre Website online ist. Die Schaltfläche kommt zurück, sobald wir Ihren Shop wieder erreichen.

Probleme auf Ihrer eigenen Website, zum Beispiel wenn sie nicht erreichbar, langsam ist oder uns blockiert, sowie Produktregeln, die Sie in WooCommerce festgelegt haben, können nur Sie oder Ihr Hosting-Anbieter beheben.
