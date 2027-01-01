---
title: Der AW-Fulfilment-Standort in Shopify
summary: Was der aiku--Standort und das Versandprofil AW Connect shipping in Ihrem Shopify-Shop bewirken, welche Versandtarife Ihre Kunden für unsere Produkte sehen, und was zu tun ist, wenn Produkte als ausverkauft angezeigt werden oder Bestellungen uns nicht erreichen.
date: 2026-11-02
source_date: 2026-11-02
tags: shopify, Fulfilment-Standort, Versandprofil, Versandtarife, Märkte, Lagerbestand, ausverkauft
category: sales-channels
series: shopify
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Wenn Sie unsere App installieren, fügen wir Ihrem Shopify-Shop einen Fulfilment-Standort namens <b>aiku-</b> hinzu und richten den Versand unserer Produkte ein. Ein Shop, der noch Versandprofile nutzt, behält Ihre eigenen Versandtarife. Ein Shop mit Versand nach Märkten erhält ein Versandprofil, <b>AW Connect shipping</b>, mit unseren Versandpreisen: Beim Checkout sehen Ihre Kunden für unsere Produkte den Versand <b>AW Standard</b>. Normalerweise müssen Sie nichts tun.
</aside>

## Wofür der Standort da ist

Shopify führt den Lagerbestand nach Standort. Unsere Produkte werden aus unserem Lager versendet, daher fügen wir unser Lager als Fulfilment-Standort zu Ihrem Shop hinzu.

- Sein Name ist <b>aiku-</b>, dann der Code unserer Website, dann der Code Ihres Kanals in Klammern. Zum Beispiel <b>aiku-awd (sho-ab12cd-3e)</b>.
- Der Bestand jedes von Ihnen verbundenen Produkts wird an diesem Standort geführt. Wir aktualisieren ihn für Sie.
- Kauft ein Kunde eines dieser Produkte, sendet Shopify uns von diesem Standort aus eine Fulfilment-Anfrage. So erreicht uns die Bestellung.

Löschen Sie diesen Standort nicht und verschieben Sie unsere Produkte nicht zu einem anderen Standort. Tun Sie es doch, stoppt die Bestandsaktualisierung, und Bestellungen erreichen uns nicht mehr.

## Versand für Sie eingerichtet

Wenn Ihr Shop noch Versandprofile nutzt, fügen wir den Standort <b>aiku-</b> Ihrem Standard-Versandprofil hinzu, und Ihre Kunden zahlen für unsere Produkte Ihre eigenen Tarife. Wenn Shopify Ihren Shop auf Versand nach Märkten umstellt, fügen wir stattdessen ein eigenes Versandprofil hinzu. Sein Name ist <b>AW Connect shipping</b>, dann der Code Ihres Kanals in Klammern, zum Beispiel <b>AW Connect shipping (sho-ab12cd-3e)</b>. Ein Shop, der dieses Profil bereits hat, behält es.

- Es versendet nur vom <b>aiku-</b>-Standort.
- Es enthält jedes Produkt, das Sie von uns verbinden. Neue Produkte fügen wir hinzu und entfernte nehmen wir heraus, meist innerhalb von zehn Minuten.
- Seine Tarife sind unsere Versandpreise, nach Land und Paketgewicht, in der Währung Ihres Shops. An der Kasse erscheinen sie als <b>AW Standard</b>. Ändern wir unsere Preise, folgt das Profil innerhalb eines Tages.
- Wo wir den Versandpreis von Hand festlegen (sehr schwere Pakete, Länder außerhalb unserer Zonen), hat das Profil keinen Tarif, daher bietet der Checkout dort keinen Versand für unsere Produkte an, es sei denn, Sie fügen einen eigenen Tarif hinzu (siehe unten). Wo einige Postleitzahlen eines Landes mehr kosten (zum Beispiel Inseln), zeigt der Checkout den Tarif, den der größte Teil des Landes zahlt. Für Bestellungen an diese Postleitzahlen berechnen wir Ihnen weiterhin den höheren Preis, Sie zahlen also mehr für den Versand, als Ihr Kunde an der Kasse bezahlt hat.
- Shopify lässt Sie diese Tarife nicht bearbeiten. Sie können sie ausschalten, dann sehen Ihre Kunden aber keinen Versand für unsere Produkte, außer einer Ihrer eigenen Tarife versendet vom <b>aiku-</b>-Standort.

Ihre anderen Produkte behalten Ihre eigenen Versandeinstellungen und Tarife. Wir ändern sie nicht.

## Shops mit Versand nach Märkten

Shopify stellt alle Shops von Versandprofilen auf den Versand nach Märkten um. Ein solcher Shop zeigt unter <b>Settings</b>, <b>Shipping and delivery</b> den Hinweis <b>Shipping has moved to Markets</b>. Unser Profil erscheint in jedem Markt als Dienst unserer App, neben Ihren eigenen Tarifen.

Ein eigener Markttarif von Ihnen, der vom <b>aiku-</b>-Standort versendet, gilt auch für unsere Produkte, und Ihre Kunden sehen ihn zusätzlich zu <b>AW Standard</b>.

Fügen Sie einen hinzu, wo unser Profil keinen Tarif hat, damit Ihre Kunden unsere Produkte dort trotzdem kaufen können: ein Land außerhalb unserer Zonen oder Pakete, die schwerer sind als das höchste Gewicht, das wir für ein Land berechnen. Den Preis, den Ihre Kunden zahlen, legen Sie fest. Den Versand dieser Bestellungen legen wir weiterhin von Hand fest, daher ändert Ihr Tarif nicht, was wir Ihnen berechnen.

1. Öffnen Sie in Ihrem Shopify-Adminbereich <b>Markets</b> und dann den Markt dieses Landes.
2. Fügen Sie unter <b>Shipping</b> einen Tarif hinzu. Wählen Sie unter <b>Ships from</b> den <b>aiku-</b>-Standort.
3. Wenn wir das Land, aber nicht seine schweren Pakete berechnen, fügen Sie eine Gewichtsbedingung hinzu, damit Ihr Tarif nur oberhalb unseres höchsten Gewichts erscheint. Speichern Sie.

Ein Tarif von Ihnen, der in einem Land, das wir bereits berechnen, vom <b>aiku-</b>-Standort versendet, erscheint neben unserem, zum Beispiel weil Sie ihn nach einer älteren Version dieser Anleitung von Hand hinzugefügt haben. Damit dort nur unserer erscheint, drücken Sie neben diesem Tarif auf <b>...</b>, wählen Sie <b>Edit</b>, entfernen Sie unter <b>Ships from</b> den <b>aiku-</b>-Standort und speichern Sie.

Unsere Produkte werden nur in die Länder verkauft, die Ihre Märkte enthalten. Ein Kunde in einem Land, das keiner Ihrer Märkte abdeckt, sieht sie als ausverkauft.

## Eigene Versandtarife verwenden

Ihre Kunden können für unsere Produkte Ihren eigenen Versand statt <b>AW Standard</b> bezahlen, zum Beispiel um ab einem Bestellwert kostenlosen Versand anzubieten.

1. Öffnen Sie in Ihrem Shopify-Admin <b>Märkte</b>, dann jeden Markt, in den Sie verkaufen, dann <b>Versand</b>. Bearbeiten Sie jeden Ihrer Tarife und prüfen Sie, dass <b>Versand von</b> den Standort <b>aiku-</b> enthält. Ohne ihn sehen Ihre Kunden für unsere Produkte keinen Versand.
2. Schalten Sie in den <b>Einstellungen</b> Ihres Kanals unter <b>Versand</b> <b>Eigene Versandtarife verwenden</b> ein. Innerhalb weniger Minuten schalten wir jeden <b>AW Standard</b>-Tarif im Profil <b>AW Connect shipping</b> aus, und sie bleiben aus, wenn sich unsere Preise ändern.
3. Geben Sie eine Testbestellung mit einem unserer Produkte auf, um an der Kasse nur Ihre Tarife zu sehen.

Was wir Ihnen pro Bestellung berechnen, ändert sich nicht: Wir berechnen weiterhin unseren eigenen Versand. Schalten Sie die Einstellung aus, um <b>AW Standard</b> wieder anzuzeigen.

## Ihr eigener Bestand unserer Produkte

Produkte in unserem Versandprofil versenden nur vom <b>aiku-</b>-Standort, Shopify verschickt sie also nicht von Ihren eigenen Standorten. Haben Sie selbst einige unserer Produkte, zum Beispiel einen unbenutzten Artikel, den ein Kunde an Sie zurückgeschickt hat, bieten Sie sie in Ihrem Shop als eigenes Produkt an und versenden Sie diese Bestellungen selbst.

## Selbst prüfen

Tun Sie dies, wenn unsere Produkte in Ihrem Shop als ausverkauft angezeigt werden, oder die Kasse für sie keinen Versandtarif zeigt.

1. Öffnen Sie in Ihrem Shopify-Adminbereich <b>Settings</b>.
2. Öffnen Sie <b>Shipping and delivery</b>.
3. Suchen Sie <b>AW Connect shipping</b> unter unserer App. Es muss vom <b>aiku-</b>-Standort versenden und unsere Produkte enthalten.
4. Fehlt es, oder fehlt ein Produkt darin, warten Sie einen Tag: Wir prüfen jeden Shop jede Nacht. Kommt es nicht zurück, kontaktieren Sie uns.

<!-- screenshot: Shopify Shipping and delivery, das Versandprofil AW Connect shipping unter der App, mit dem aiku-awd-Standort -->

Shopify ändert seine Menüs von Zeit zu Zeit, daher können die Namen in Ihrem Adminbereich etwas anders sein.

## Wenn etwas schiefgeht

**Unsere Produkte werden in Shopify als ausverkauft angezeigt.** Prüfen Sie das Versandprofil <b>AW Connect shipping</b> wie oben, und ob das Land des Kunden in einem Ihrer Märkte ist. Prüfen Sie auch, ob das Produkt verbunden ist: In <b>Meine Produkte</b> muss ein grüner Handschlag angezeigt werden. Siehe [Produkte auf Shopify verwalten](/docs/managing-products-on-shopify).

**Upload-Fehler „No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** Der <b>aiku-</b>-Standort fehlt. Öffnen Sie den Kanal. Sehen Sie <b>Hier klicken, um zu installieren</b>, drücken Sie darauf und installieren Sie die App in Shopify. Zeigt der Kanal <b>Kanal zurücksetzen</b>, nutzen Sie es, um den Standort erneut anzulegen.

**Log-Nachricht „The specified inventory item is not stocked at the location".** Das Produkt in Shopify ist nicht am <b>aiku-</b>-Standort gelagert, zum Beispiel weil es in Shopify zu einem anderen Standort verschoben wurde. Verknüpfen Sie das Produkt erneut mit <b>Mit anderen Produkten verbinden</b> in <b>Meine Produkte</b>.

**Bestellungen erreichen uns nicht.** Shopify sendet uns nur Bestellungen für Artikel, die am <b>aiku-</b>-Standort gelagert sind. War das Produkt in Ihrem eigenen Standort gelagert, erwartet Shopify, dass Sie es selbst versenden. Siehe [Ihre Shopify-Bestellungen und ihr Status](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Wo Sie klicken</strong>
<ul>
<li><b>Unser Versandprofil prüfen:</b> Shopify-Adminbereich → <b>Settings</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Versand nach Märkten:</b> Shopify-Adminbereich → <b>Markets</b> → Ihr Markt → <b>Shipping</b>.</li>
<li><b>Den Kanal prüfen:</b> <b>Kanäle</b> → Ihr Shopify-Shop → die drei Symbole neben seinem Namen.</li>
</ul>
</aside>
