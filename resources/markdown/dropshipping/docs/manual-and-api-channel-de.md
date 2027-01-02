---
title: Der Manual/API-Kanal
summary: Erstellen Sie einen Manual/API-Kanal, um von Ihrer eigenen Website, einem Marktplatz oder einer App aus zu verkaufen, Bestellungen von Hand aufzugeben oder sie über unsere API an uns zu senden.
date: 2027-01-02
source_date: 2027-01-02
tags: Manuell, API, Vertriebskanal, Eigene Website, API-Token, Integration
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
---

<aside class="tldr">
Nutzen Sie einen <b>Manual/API</b>-Kanal, wenn Ihr Shop nicht auf einer der von uns unterstützten Plattformen läuft, oder wenn Sie Bestellungen selbst eintippen möchten. Gehen Sie zu <b>Kanäle</b>, drücken Sie <b>Vertriebskanal hinzufügen</b>, dann <b>Erstellen</b> auf der Karte <b>Manual/API</b> und geben Sie ihm einen Namen. Danach fügen Sie Produkte zu <b>Meine Produkte</b> hinzu, tragen Ihre Käufer als <b>Endkunden</b> ein und erstellen Bestellungen für sie, von Hand oder über die API.
</aside>

## Wann einen Manual/API-Kanal nutzen

Ein Manual/API-Kanal ist mit keinem Shop verknüpft. Es wird nichts auf eine Website hochgeladen, und keine Bestellungen kommen von selbst herein. Nutzen Sie ihn, wenn:

- Sie auf Ihrer eigenen Website, auf einem von uns nicht unterstützten Marktplatz, in sozialen Medien oder telefonisch verkaufen und jede Bestellung selbst an uns senden möchten.
- Sie ein eigenes System oder einen Entwickler haben und Bestellungen über unsere API an uns senden möchten.

Läuft Ihr Shop auf einer auf der Seite <b>Vertriebskanal hinzufügen</b> gezeigten Plattform, wie Shopify, WooCommerce, eBay oder TikTok Shop, verbinden Sie stattdessen diese Plattform. Dann werden Produkte für Sie hochgeladen, und Bestellungen kommen von selbst herein.

Sie können mehr als einen Manual/API-Kanal haben, zum Beispiel einen pro Website.

## Den Kanal erstellen

1. Öffnen Sie <b>Kanäle</b> im Menü. Sie sehen die Liste Ihrer <b>Vertriebskanäle</b>.
2. Drücken Sie <b>Vertriebskanal hinzufügen</b>. Die Seite zeigt <b>Wählen Sie den Kanal aus, den Sie erstellen möchten</b>.
3. Drücken Sie auf der Karte <b>Manual/API</b> <b>Erstellen</b>.
4. Ein Fenster <b>Manuelle Plattform erstellen</b> öffnet sich. Geben Sie einen Namen für den Kanal ein, zum Beispiel den Namen Ihrer Website. Der Name darf bis zu 28 Zeichen lang sein.
5. Drücken Sie <b>Erstellen</b>.

<!-- screenshot: die Seite Add Sales Channel mit der Karte Manual/API und ihrer Schaltfläche Create, sowie das Fenster Create platform manual -->

Sie sehen die Meldung <b>Ihr manueller Shop wurde erstellt.</b>, und die Kanalseite öffnet sich.

Jeder Ihrer Kanäle braucht einen eigenen Namen. Wird der Name bereits von einem anderen Ihrer Kanäle verwendet, zeigt das Fenster einen Fehler. Wählen Sie einen anderen Namen.

## Ihre Kanalseite

Die Kanalseite trägt den Namen Ihres Kanals als Titel und die Überschrift <b>Manuelle/API-Bestellverwaltung</b>. Sie zeigt drei Felder, jedes mit einem Link <b>Alle anzeigen</b>:

- <b>Bestellungen</b>: die von Ihnen in diesem Kanal aufgegebenen Bestellungen.
- <b>Endkunden</b>: die Personen, an die Sie Bestellungen senden.
- <b>Produkte</b>: die Produkte in Ihrer Liste <b>Meine Produkte</b>.

Im Menü, unter dem Kanalnamen, finden Sie:

- <b>Warenkörbe</b>: begonnene, noch nicht bezahlte Bestellungen.
- <b>Meine Produkte</b>: die von Ihnen in diesem Kanal verkauften Produkte. Siehe [Produkte im Manual/API-Kanal verwalten](/docs/managing-products-on-the-manual-channel).
- <b>Endkunden</b>: Ihre Käufer. Siehe [Kunden verwalten](/docs/managing-clients).
- <b>Bestellungen</b>: Ihre aufgegebenen Bestellungen. Siehe [Bestellungen manuell aufgeben](/docs/placing-orders-manually).
- <b>API</b>: Tokens und Dokumentation, um Ihr eigenes System zu verbinden. Der Button <b>API</b> oben auf der Kanalseite, neben <b>Bearbeiten</b>, öffnet dieselbe Seite. Wenn das Fenster schmal ist oder der Chat neben der Seite geöffnet ist, zeigt das Menü unter Umständen nur Symbole ohne Namen: Nutzen Sie den Button oder suchen Sie das Steckersymbol.

Der übliche Arbeitsweg ist:

1. Fügen Sie mit <b>Produkte hinzufügen</b> die von Ihnen verkauften Produkte zu <b>Meine Produkte</b> hinzu. Dies wird für die API benötigt. Für selbst eingetippte Bestellungen ist es optional: Der Warenkorb lässt Sie jedes von uns verkaufte Produkt auswählen.
2. Erhalten Sie eine Bestellung, öffnen Sie <b>Endkunden</b>, suchen Sie Ihren Käufer oder fügen Sie ihn hinzu.
3. Drücken Sie auf der Kundenseite <b>Bestellung erstellen</b>, fügen Sie Produkte und Mengen hinzu und bezahlen Sie.

## Den Namen ändern oder den Kanal schließen

Um den Kanal umzubenennen, drücken Sie auf der Kanalseite <b>Bearbeiten</b> und ändern Sie <b>Geschäftsname</b>.

Um einen Kanal zu schließen, gehen Sie zu <b>Kanäle</b> und drücken Sie die Schließen-Schaltfläche in der Spalte <b>Aktion</b> (Tooltip <b>Kanal schließen</b>). Das Fenster <b>Diesen Kanal schließen?</b> erklärt, was das Schließen bewirkt; geben Sie den Kanalnamen ein und drücken Sie <b>Kanal schließen</b>. Ein geschlossener Kanal verschwindet aus dem Menü. Ihre vergangenen Bestellungen und Rechnungen bleiben erhalten.

## Ihr eigenes System mit der API verbinden

Die API lässt Ihre Website oder App selbst tun, was Sie auf den Kanalseiten tun: unseren Produktkatalog mit aktuellen Preisen lesen, Produkte zu <b>Meine Produkte</b> hinzufügen, Kunden anlegen und ändern, Bestellungen erstellen, ihnen Produkte hinzufügen, sie absenden und verfolgen. Sie können auch Ihre Liste <b>Meine Produkte</b> als CSV- oder JSON-Feed herunterladen, um Produkte in Ihre eigene Website zu laden. Beide Feeds enthalten auch die Sicherheitsdaten jedes Produkts: verantwortliche Person in der EU, Hersteller, Warnhinweise, Gebrauchsanweisung und Links zu den Sicherheitsdokumenten. Siehe [Produktdaten und Bilder exportieren](/docs/exporting-product-data).

Öffnen Sie <b>API</b> unter Ihrem Kanal. Die Seite hat diese Tabs:

- <b>Überblick</b>: wie Sie sich verbinden, die Basisadresse der API und die Schaltfläche <b>API-Dokumentation</b>. Die Dokumentation listet jeden Endpunkt mit Beispielen.
- <b>API-Tokens</b>: die Tokens für diesen Kanal.
- <b>API-Aufrufe</b>: die von Ihrem System gestellten Anfragen.
- <b>Verlauf</b>: Änderungen an Ihrem Konto.

Beginnen Sie mit den Kunden: Jede API-Bestellung gehört zu einem Kunden, daher legt Ihr System zuerst den Kunden an. [Kunden mit der API anlegen](/docs/creating-clients-with-the-api) enthält eine vollständige Beispielanfrage mit Antwort, jedes Feld und die Bedeutung jedes Fehlers.

### Ein Token erhalten

1. Drücken Sie <b>API-Token generieren</b>.
2. Soll das Token nur zum Lesen von Daten dienen, haken Sie <b>Nur lesen (Aufträge können nicht erstellt, geändert oder übermittelt werden)</b> an.
3. Drücken Sie <b>Zum Generieren klicken</b>.
4. Kopieren Sie das Token mit dem Kopiersymbol und bewahren Sie es sicher auf. Das Fenster sagt <b>Bewahren Sie dieses Token an einem sicheren Ort auf, Sie werden es nicht wiedersehen können.</b> Die kurze Bezeichnung in der Token-Liste ist nur ein Name, nicht das Token.

Senden Sie das Token bei jeder Anfrage im Header <b>Authorization: Bearer</b>, gefolgt von Ihrem Token. Jedes Token gehört zu einem Kanal: Produkte, Kunden und Bestellungen, die Ihr System anlegt, gehen an diesen Kanal. Um ein Token unbrauchbar zu machen, löschen Sie es im Tab <b>API-Tokens</b>.

<!-- screenshot: der Tab Overview der API-Seite mit den Schaltflächen API documentation und Generate API token -->

### Zuerst auf Staging testen

Der Tab <b>Überblick</b> hat außerdem <b>Staging-Spiegel öffnen</b>. Staging ist eine separate Kopie der Website, auf der Sie ohne echte Bestellungen oder Zahlungen testen können. Melden Sie sich mit derselben E-Mail-Adresse und demselben Passwort an. Staging wird regelmäßig mit einer frischen Kopie zurückgesetzt, wodurch Ihre dortigen Änderungen gelöscht werden. Tokens der echten Website funktionieren auf Staging nicht: Erzeugen Sie ein separates Token auf Staging, und nach jedem Reset ein neues. Die Basisadresse für Staging steht im Tab <b>Überblick</b>.

### Wie API-Bestellungen bezahlt werden

Sobald Ihr System eine Bestellung absendet, bezahlen wir sie zuerst von Ihrem Kontoguthaben, dann von Ihren gespeicherten Karten. Fügen Sie eine Karte hinzu, bevor Sie beginnen. Sobald Sie ein Token haben, zeigt das Menü <b>Gespeicherte Karten</b>. Solange keine Karte gespeichert ist, zeigt die API-Seite <b>Sie haben noch keine Karten gespeichert.</b> mit einer Schaltfläche <b>Karte hinzufügen</b>.

Decken weder Ihr Guthaben noch Ihre Karten die Bestellung, wird sie als <b>Unbezahlt</b> markiert und geht nicht ans Lager. Laden Sie Ihr Guthaben mit <b>Aufladen</b> auf, öffnen Sie die Bestellung und drücken Sie <b>… mit Guthaben bezahlen</b>. Die Schaltfläche erscheint, sobald Ihr Guthaben den fälligen Betrag deckt.

## Wenn etwas schiefgeht

- <b>Der Name ist bereits vergeben, wenn ich den Kanal erstelle.</b> Einer Ihrer geöffneten Kanäle trägt diesen Namen bereits. Geben Sie einen anderen Namen ein. Der Name eines geschlossenen Kanals kann erneut verwendet werden.
- <b>Meine Bestellungen kommen nicht von selbst an.</b> Ein Manual/API-Kanal sammelt nie Bestellungen von einer Website. Erstellen Sie sie auf der Kundenseite, oder senden Sie sie über die API von Ihrem System aus. Verkaufen Sie auf einer auf der Seite <b>Vertriebskanal hinzufügen</b> gezeigten Plattform, verbinden Sie diese Plattform als eigenen Kanal.
- <b>Meine Produkte sind nicht auf meiner Website.</b> Von einem Manual/API-Kanal laden wir nichts hoch. Laden Sie sie selbst in Ihre Website, mit dem CSV-Download unter <b>Meine Produkte</b> oder über die API.
- <b>Ich habe mein API-Token verloren.</b> Es kann nicht erneut angezeigt werden. Erzeugen Sie ein neues Token, tragen Sie es in Ihr System ein und löschen Sie das alte.
- <b>Die API lehnt es ab, einen Kunden anzulegen.</b> Senden Sie die Adresse innerhalb eines <b>address</b>-Objekts, mit dem Land als ISO-Code in <b>country_code</b>, zum Beispiel <b>GB</b>. Siehe [Kunden mit der API anlegen](/docs/creating-clients-with-the-api).
- <b>Die API antwortet, dass ich keine Bestellungen erstellen oder ändern kann.</b> Das Token ist nur lesend. Erzeugen Sie ein Token ohne angehaktes <b>Nur lesen</b>.
- <b>Die API lehnt meine Anfragen für kurze Zeit ab.</b> Jedes Token kann bis zu 120 Anfragen pro Minute stellen. Verlangsamen Sie Ihr System und versuchen Sie es nach einer Minute erneut.
- <b>Die API meldet "This order has no products yet".</b> Fügen Sie der Bestellung mindestens ein Produkt hinzu, bevor Sie sie absenden.
- <b>Die API meldet "Unable to find related portfolio item".</b> Über die API fügen Sie einer Bestellung ein Produkt über sein <b>Meine Produkte</b>-Element hinzu, nicht über das Produkt selbst. Fügen Sie das Produkt zuerst zu <b>Meine Produkte</b> hinzu und verwenden Sie die ID dieses Elements.
- <b>Die API meldet, dass bereits eine andere Position mit demselben Produkt existiert.</b> Das Produkt befindet sich bereits auf der Bestellung. Ändern Sie stattdessen die Menge dieser Zeile, statt sie erneut hinzuzufügen.
- <b>Die API meldet zur Bestellung: "is already in the 'submitted' state and cannot be updated".</b> Abgesendete Bestellungen können über die API nicht geändert oder gelöscht werden. Kontaktieren Sie uns im Chat auf unserer Website, wenn die Bestellung geändert werden muss.
- <b>Meine API-Bestellung zeigt Unbezahlt.</b> Ihr Guthaben und Ihre gespeicherten Karten haben sie nicht gedeckt. Laden Sie Ihr Guthaben auf, öffnen Sie die Bestellung und drücken Sie <b>… mit Guthaben bezahlen</b>, und prüfen Sie, ob Ihre gespeicherte Karte noch gültig ist.
