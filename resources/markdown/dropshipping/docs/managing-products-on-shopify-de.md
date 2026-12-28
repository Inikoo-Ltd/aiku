---
title: Produkte auf Shopify verwalten
summary: Fügen Sie unsere Produkte zu Ihrem Shopify-Kanal hinzu, erstellen Sie sie in Ihrem Shop, oder verknüpfen Sie sie per SKU mit bereits verkauften Produkten, halten Sie den Lagerbestand aktuell, trennen oder entfernen Sie sie, und beheben Sie Upload-Fehler.
date: 2026-09-25
source_date: 2026-09-25
tags: Shopify, Produkte, Portfolio, Verknüpfen, SKU, Upload, Lagerbestand
category: products
series: shopify
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Öffnen Sie Ihren Shopify-Kanal und gehen Sie zu <b>My Products</b>. Drücken Sie <b>Add products</b>, haken Sie die gewünschten Produkte an und fügen Sie sie hinzu. Drücken Sie dann für jedes Produkt entweder <b>Create new product</b>, um es in Shopify anzulegen, oder verknüpfen Sie es mit <b>Match with this product</b> mit einem bereits von Ihnen verkauften Produkt. Ein grüner Handschlag bedeutet, dass das Produkt verbunden ist: Wir halten seinen Lagerbestand aktuell und senden Ihnen seine Bestellungen.
</aside>

## Bevor Sie beginnen

Ihr Shopify-Kanal muss verbunden sein, mit installierter App. Siehe [Connecting your Shopify store](/docs/connecting-shopify). Bis dahin zeigt <b>My Products</b> <b>Click here to install</b> statt Ihrer Produkte.

## Produkte zu Ihrem Kanal hinzufügen

1. Öffnen Sie <b>Channels</b> und klicken Sie auf Ihren Shopify-Shop, oder wählen Sie ihn im linken Menü.
2. Öffnen Sie <b>My Products</b>. Sie können auch <b>View all</b> im Feld <b>Products</b> des Kanal-Dashboards klicken.
3. Drücken Sie <b>Add products</b>. Ein Fenster öffnet sich: <b>Select products to be added to shop</b>.
4. Geben Sie etwas in das Suchfeld ein. Nutzen Sie die Schaltflächen <b>Product</b>, <b>Department</b>, <b>Sub-department</b> oder <b>Family</b> darunter, um festzulegen, was die Liste anzeigt.
5. Haken Sie die gewünschten Produkte an und drücken Sie <b>Add</b>. Die Schaltfläche zeigt, wie viele Sie angehakt haben.
6. Das Fenster schließt sich, und die Produkte werden zu Ihrer Liste hinzugefügt.

<!-- screenshot: das Fenster Select products to be added to shop mit einigen angehakten Produkten -->

Die Produkte befinden sich nun in <b>My Products</b>. Sie sind noch nicht in Shopify: Sie zeigen einen roten Handschlag, <b>Not connected</b>.

## Jedes Produkt verbinden: erstellen oder verknüpfen

Jedes Produkt muss mit einem Produkt in Ihrem Shopify-Shop verbunden werden. In der Liste haben Sie zwei Möglichkeiten.

**Create new product.** Wir legen ein neues Produkt in Shopify an, mit unserem Namen, unserer Beschreibung, unseren Bildern, der SKU, dem Barcode, dem Gewicht und dem Preis. Nutzen Sie dies für Produkte, die Sie noch nicht verkaufen. Siehe [What happens to your product descriptions](/docs/product-descriptions-after-connecting).

**Match.** Nutzen Sie dies, wenn Sie dieses Produkt bereits in Shopify verkaufen, damit kein Duplikat entsteht. Wir suchen in Ihrem Shop ein Produkt mit derselben SKU oder demselben Barcode.

- Haben wir eines gefunden, sehen Sie es mit Bild und Name. Drücken Sie <b>Match with this product</b>.
- Ist es nicht das richtige, drücken Sie <b>Choose another product from your shop</b>.
- Haben wir nichts gefunden, drücken Sie <b>Match it with an existing product in your shop</b>. Ein Fenster listet die Produkte Ihres Shops auf. Suchen Sie darin, wählen Sie das Produkt und drücken Sie <b>Link ... to selected item on your platform</b>.

Hat es funktioniert, wird der Handschlag grün: <b>Product connected to shopify</b>. Sie sehen Name und Bild des Shopify-Produkts daneben.

<!-- screenshot: eine Produktzeile mit dem vorgeschlagenen Match, der Schaltfläche Match with this product und der Schaltfläche Create new product -->

Um die Verknüpfung später zu ändern, drücken Sie <b>Connect with other product</b>.

## Mehrere Produkte auf einmal

Sind manche Produkte nicht verbunden, sehen Sie über der Liste <b>You have ... products not synced yet</b> mit zwei Schaltflächen:

- <b>Upload all as new product</b>: legt alle in Shopify an. Ein Fenster zeigt den Fortschritt.
- <b>Match all with default product</b>: verknüpft jedes Produkt, dessen SKU bereits in Ihrem Shopify-Shop vorhanden ist. Produkte, deren SKU nicht in Ihrem Shop vorkommt, bleiben unverändert.

Sie können auch Produkte in der Liste anhaken. Darüber erscheinen Schaltflächen:

- <b>Create New (...)</b>: legt die angehakten Produkte in Shopify an. Sie erscheint, wenn mindestens ein angehaktes Produkt noch nicht verbunden ist.
- <b>Match (...)</b>: verknüpft die angehakten Produkte mit Ihren Shopify-Produkten mit derselben SKU.
- <b>Edit Price (...)</b>: ändert den Preis. Lesen Sie zuerst den Hinweis in [What happens to your product descriptions](/docs/product-descriptions-after-connecting).
- <b>Unlink (...)</b> und <b>Unlink & Delete (...)</b>: siehe unten.

<b>Tip:</b> Beginnen Sie mit ein paar Produkten. Prüfen Sie sie in Shopify, dann erledigen Sie den Rest.

## Per SKU verknüpfen statt neue Produkte anzulegen

Verkaufen Sie unsere Produkte bereits in Shopify, geben Sie jedem Shopify-Produkt (oder jeder Variante) vor dem Abgleich denselben SKU wie unseren Produktcode. Nutzen Sie dann <b>Match all with default product</b>. Dies verknüpft Ihre bestehenden Listings, ohne neue anzulegen.

Verkaufen Sie mehrere unserer Produkte als Varianten eines Shopify-Produkts, zum Beispiel ein Produkt mit einer Variante pro Farbe, geben Sie jeder Variante die SKU ihres Produkts. Sie müssen nichts aktivieren: Der Abgleich verknüpft jedes Produkt mit der Variante mit seiner SKU, und wir ändern nie Preis, SKU oder Barcode Ihrer Varianten. Jede dieser Varianten darf nur am Standort <b>aiku-</b> geführt werden. Entfernen Sie in Shopify jeden anderen Standort von ihr, auch einen mit Bestand 0, sonst wird der Abgleich abgelehnt, weil Shopify ihre Bestellungen dorthin senden könnte und sie uns nie erreichen würden.

Ein Shopify-Produkt mit nur einer Variante wird nicht auf diese Weise verknüpft: Der Abgleich ersetzt seine Variante durch unsere. Hat diese Variante eigene Optionen, zum Beispiel Größe, behalten wir die Optionen und ihre Werte bei. Siehe [What happens to your product descriptions](/docs/product-descriptions-after-connecting).

## Produkte in der Liste finden

Drücken Sie über der Liste <b>Filter</b>, um nur Produkte anzuzeigen, die <b>Only For Sale</b>, <b>Not For Sale</b>, <b>Discontinued</b>, <b>Connected to Shopify</b> oder <b>Not Connected</b> sind.

Jede Zeile zeigt unseren Lagerbestand, Gewicht, Größe, Preis und UVP. Ein rotes Zeichen in der Zeile bedeutet, dass das Produkt derzeit nicht zum Verkauf steht oder eingestellt ist. Produkte, die nicht zum Verkauf stehen, können nicht angelegt oder verknüpft werden. Entfernen Sie eingestellte Produkte aus Ihrem Kanal und aus Ihrem Shopify-Shop.

## Lagerbestand, Gewichte und Größen

- Lagerbestand: Solange <b>Stock Update</b> eingeschaltet ist, senden wir den Lagerbestand jedes verbundenen Produkts an den Standort <b>aiku-</b> in Shopify. Um dies zu ändern, öffnen Sie den Kanal und drücken Sie <b>Manage Sales Channel</b>. Dort können Sie auch <b>Max Quantity To Advertise</b> und <b>Stock Threshold</b> festlegen.
- Gewichte und Größen: Drücken Sie über der Liste <b>Update all dimensions</b>, um Gewicht und Größe aller Ihrer Produkte erneut an Shopify zu senden.

## Ein Produkt trennen oder entfernen

- <b>Unlink</b> (das Symbol der zerbrochenen Kette bei einem verbundenen Produkt): Das Produkt bleibt in Ihrer Liste, ist aber nicht mehr verbunden. Sein Handschlag wird rot. Wir aktualisieren seinen Lagerbestand in Shopify nicht mehr, sodass der zuletzt gesendete Bestand dort bleibt.
- <b>Remove product</b> (das Totenkopf-Symbol bei einem nicht verbundenen Produkt): entfernt es aus <b>My Products</b>.
- <b>Unlink & Delete (...)</b>: erledigt beides für die angehakten Produkte.

Das Produkt selbst bleibt in Ihrem Shopify-Shop bestehen. Möchten Sie es nicht mehr verkaufen, archivieren oder löschen Sie es selbst in Shopify.

## Wenn etwas schiefgeht

Um zu sehen, was bei jedem Upload passiert ist, öffnen Sie den Tab <b>Logs</b> in <b>My Products</b>: das Uhr-Symbol rechts neben dem Tab <b>My Products</b>.

**The handshake stays red after "Create new product".** Öffnen Sie den Tab <b>Logs</b> und lesen Sie die Meldung. Die häufigsten stehen unten.

**Das Produkt ist in meinem Shopify-Admin, aber nicht in meinem Onlineshop.** Wir legen das Produkt in Ihrem Shop an, aber Shopify schaltet es nicht für Ihre Vertriebskanäle frei. Öffnen Sie das Produkt in Shopify, prüfen Sie, dass <b>Status</b> auf <b>Active</b> steht, wählen Sie dann unter <b>Publishing</b> den Kanal <b>Online Store</b> und alle weiteren Vertriebskanäle, die Sie möchten, und speichern Sie. Für mehrere Produkte haken Sie diese in der Shopify-Produktliste an und wählen <b>Make products available</b>.

**A product with the same SKU already exists in my store.** Legen Sie es nicht erneut an. Nutzen Sie stattdessen <b>Match with this product</b> oder <b>Match it with an existing product in your shop</b>. Oder ändern Sie die SKU des Produkts in Shopify.

**"No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** Die App ist nicht vollständig installiert. Öffnen Sie den Kanal und nutzen Sie <b>Click here to install</b>. Siehe [The AW fulfilment location in Shopify](/docs/shopify-fulfilment-location).

**"No variant on Shopify matches this sku".** Das Produkt ist verknüpft, aber wir finden seine SKU in Shopify nicht mehr. Die SKU wurde geändert, oder das Produkt oder die Variante wurde in Shopify gelöscht. Setzen Sie die SKU zurück, oder verknüpfen Sie das Produkt erneut mit <b>Connect with other product</b>.

**"None of the variants of this Shopify product has the SKU ..."**. Sie haben mit einem Shopify-Produkt verknüpft, das Optionen wie Farben hat, und keine seiner Varianten trägt unsere SKU. Geben Sie der Variante die SKU unseres Produkts und verknüpfen Sie erneut, oder verknüpfen Sie mit einem Produkt ohne Optionen.

**"Shopify did not accept our variant because this product has options ...".** Shopify hat uns die Variante eines Produkts mit eigenen Optionen, zum Beispiel Größe, nicht ersetzen lassen. Entfernen Sie in Shopify die Optionen des Produkts und verknüpfen Sie erneut. Hat das Produkt mehrere Varianten, geben Sie stattdessen der richtigen die SKU unseres Produkts.

**"This Shopify variant is also stocked at your location ...".** Die Variante wird auch an einem Ihrer eigenen Standorte geführt, daher könnte Shopify ihre Bestellungen dorthin senden und wir würden sie nie erhalten. Entfernen Sie diesen Standort in Shopify von der Variante, auch wenn er 0 anzeigt, und verknüpfen Sie erneut.

**"More than one variant of this Shopify product has the sku ...".** Zwei Varianten haben dieselbe SKU. Geben Sie jeder Variante ihre eigene SKU.

**"Throttled".** Shopify hat uns gebeten, langsamer zu senden, da viele Änderungen auf einmal übertragen wurden. Warten Sie ein paar Minuten und versuchen Sie es erneut.

**"Error in API response: HTTP 502" or "504".** Shopify hat nicht rechtzeitig geantwortet. Das liegt auf Seiten von Shopify. Versuchen Sie es später erneut.

**"Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate".** Wir konnten Ihren Shop in diesem Moment nicht erreichen, deshalb wurde nichts angelegt. Versuchen Sie es später erneut.

**Shopify descriptions do not change when ours change.** Das ist normal. Siehe [What happens to your product descriptions](/docs/product-descriptions-after-connecting).

<aside class="wayfinder"><strong>Wo Sie klicken</strong>
<ul>
<li><b>Produkte hinzufügen:</b> Ihr Kanal → <b>My Products</b> → <b>Add products</b>.</li>
<li><b>In Shopify anlegen:</b> <b>My Products</b> → <b>Create new product</b>, oder Produkte anhaken → <b>Create New (...)</b>.</li>
<li><b>Mit einem bereits verkauften Produkt verknüpfen:</b> <b>My Products</b> → <b>Match with this product</b>, oder <b>Match all with default product</b>.</li>
<li><b>Upload-Fehler ansehen:</b> <b>My Products</b> → <b>Logs</b>.</li>
<li><b>Lagerbestandseinstellungen:</b> Ihr Kanal → <b>Manage Sales Channel</b>.</li>
</ul>
</aside>
