---
title: Uw Shopify-bestellingen en hun status
summary: Hoe bestellingen uit uw Shopify-winkel ons bereiken, hoe ze worden betaald, wat elke status betekent, waarom een bestelling als Submitted kan blijven wachten of helemaal niet aankomt, en wat we terugsturen naar Shopify.
date: 2026-10-21
source_date: 2026-09-25
tags: shopify, bestellingen, status, betaling, ingediend, onbetaald, fulfilmentverzoek
category: orders
series: shopify
order: 4
shops: awd, dssk, dse
---

<aside class="tldr">
Koopt een klant een gekoppeld product in uw Shopify-winkel, dan stuurt Shopify ons een fulfilmentverzoek en verschijnt de bestelling onder <b>Bestellingen</b> van uw kanaal. Wij betalen haar uit uw saldo, dan met uw opgeslagen kaart. Een betaalde bestelling gaat vanzelf naar ons magazijn. Een bestelling die wij niet konden betalen blijft <b>Ingediend</b> en <b>Onbetaald</b> tot u haar betaalt. Versturen wij haar, dan markeren wij haar in Shopify als afgehandeld met het trackingnummer.
</aside>

## Hoe een bestelling ons bereikt

1. Een klant koopt een van uw gekoppelde producten in Shopify.
2. Shopify stuurt een fulfilmentverzoek voor die artikelen naar de <b>aiku-</b>-locatie.
3. Wij accepteren het verzoek en maken de bestelling aan in uw kanaal. U vindt haar onder uw kanaal, <b>Bestellingen</b>.

Alleen producten die gekoppeld zijn in <b>Mijn producten</b> kunnen bij ons terechtkomen. Heeft een bestelling deels onze producten en deels uw eigen producten, dan accepteren wij onze producten en verstuurt u de rest zelf.

## Hoe de bestelling wordt betaald

Wij proberen elke nieuwe bestelling meteen te betalen:

1. Eerst met uw saldo.
2. Is het saldo niet toereikend, dan met de kaarten opgeslagen onder <b>Opgeslagen kaarten</b>, in uw volgorde van voorkeur.

Lukt de betaling, dan gaat de bestelling vanzelf naar ons magazijn. Lukt het niet, dan wacht de bestelling en sturen wij u een e-mail dat ze on hold staat. Meestal gebeurt dit omdat er geen kaart is opgeslagen. Om dit niet opnieuw te laten gebeuren, slaat u een kaart op: zie [Betaalkaarten en betaalmethoden](/docs/payment-cards-and-options).

## Betaal een bestelling die wacht

Een bestelling die wij niet konden betalen toont <b>Onbetaald</b> naast haar nummer en blijft <b>Ingediend</b>.

1. Vul uw saldo bij met minstens het verschuldigde bedrag, via <b>Opwaarderen</b> in het menu.
2. Open uw kanaal, <b>Bestellingen</b>, en open de bestelling.
3. Druk op <b>Betaal ... met saldo</b>. De knop verschijnt alleen wanneer uw saldo het verschuldigde bedrag dekt.

De bestelling gaat dan vanzelf naar ons magazijn.

<!-- screenshot: een onbetaalde bestelling met het label Unpaid en de knop Pay with balance -->

## Wat elke status betekent

- <b>Ingediend</b>: wij hebben de bestelling. Toont ze ook <b>Onbetaald</b>, dan wacht ze op uw betaling.
- <b>In het magazijn</b>: betaald en wacht om te worden gepickt.
- <b>Behandeling</b>: wordt gepickt.
- <b>Wachten</b>: het magazijn moest de bestelling even stopzetten voordat ze verder kan.
- <b>Gepickt</b>, <b>Wordt ingepakt</b>, <b>Verpakt</b>: het pakket wordt voorbereid.
- <b>Gefinaliseerd</b>: gefactureerd en klaar om te gaan.
- <b>Verzonden</b>: verstuurd. Konden sommige artikelen niet worden verstuurd, dan ziet u <b>Modified</b> en wordt het geld ervoor automatisch terugbetaald.
- <b>Geannuleerd</b>: de bestelling wordt niet verstuurd. De reden staat bovenaan de bestelling.

Voor meer over de bestelpagina, zie [Uw bestellingen bekijken](/docs/reviewing-orders).

## Wat wij terugsturen naar Shopify

- Wordt de bestelling verstuurd, dan markeren wij haar in Shopify als afgehandeld met het trackingnummer en de link. Shopify laat het uw klant weten.
- Wordt een pakket dat wij met GLS of CTT vanuit Spanje hebben verstuurd bezorgd, dan markeren wij het in Shopify ook als <b>Bezorgd</b>, meestal binnen een uur nadat de vervoerder het heeft bezorgd. U kunt dit in Shopify niet zelf instellen; het komt van ons.
- Wordt een bestelling geannuleerd, dan laten wij Shopify weten dat we hem niet versturen: we sluiten het verzoek, of weigeren het als we het nog niet hadden geaccepteerd. De bestelling blijft open en betaald in uw Shopify, omdat wij nooit bestellingen in uw winkel annuleren of terugbetalen. Om uw klant terug te betalen, opent u de bestelling in Shopify en kiest u <b>Meer acties → Bestelling annuleren</b>. Bij een geannuleerde bestelling kunt u op de synchronisatieknop (<b>Bestelstatus synchroniseren</b>) drukken om de annulering zo nodig opnieuw naar Shopify te sturen.

## Een bestelling staat niet in Bestellingen

Open het kanaal en druk op <b>Bestellingen ophalen</b>. <b>Controleert Shopify op bestellingen die ons nog niet hebben bereikt</b>: het kijkt naar recente niet-afgehandelde bestellingen en haalt de bestellingen voor onze locatie binnen. Is er niets nieuws, dan ziet u <b>Geen nieuwe bestellingen</b>. U kunt na een paar minuten opnieuw drukken. Heeft Shopify een bestelling voor onze locatie die nooit naar ons is gestuurd, dan noemt de melding haar en vraagt u in Shopify om fulfilment te verzoeken: open de bestelling in Shopify en druk op <b>Request fulfillment</b>. Kort daarna komt ze bij ons binnen. Om dit te voorkomen, laat u Shopify automatisch fulfilment aanvragen voor onze <b>aiku-</b> locatie.

Komt de bestelling nog steeds niet, controleer dan het volgende:

- De producten zijn gekoppeld (groene handdruk) in <b>Mijn producten</b>.
- De artikelen staan op voorraad op de <b>aiku-</b>-locatie in Shopify, en de locatie staat in uw verzendprofiel. Zie [De AW-fulfilmentlocatie in Shopify](/docs/shopify-fulfilment-location).
- De bestelling was nog niet afgehandeld in Shopify, of naar een andere locatie verstuurd.

## Als er iets misgaat

**Een geannuleerde bestelling zegt "Fulfilmentverzoek afgewezen: De bestelling kan niet worden verwerkt omdat de artikelen niet in uw portfolio staan."** Geen van de producten in de bestelling is gekoppeld in <b>Mijn producten</b>. Voeg ze toe en koppel ze, en vraag dan opnieuw om fulfilment in Shopify.

**Een geannuleerde bestelling zegt "Fulfilmentverzoek afgewezen: Bestelling heeft geen verzendinformatie".** De bestelling in Shopify heeft geen afleveradres. Voeg het adres toe in Shopify en vraag opnieuw om fulfilment.

**Het fulfilmentverzoek is geaccepteerd in Shopify, maar ik zie de bestelling niet om te betalen.** Open <b>Bestellingen</b> in het kanaal: daar staan bestellingen uit Shopify vermeld. Zoek de bestelling met <b>Onbetaald</b>, of druk op <b>Bestellingen ophalen</b>.

**Mijn testbestelling op Shopify is niet overgekomen.** Een testbestelling komt alleen bij ons terecht als deze gekoppelde producten bevat die op de <b>aiku-</b>-locatie op voorraad staan. Let op: een bestelling die wel bij ons terechtkomt, is een echte bestelling. Wij betalen en versturen haar. Heeft u er per ongeluk één geplaatst, vraag het ons dan snel in de chat op onze website om haar te annuleren. Wij kunnen alleen annuleren voordat ze verstuurd is.

**Ik heb de bestelling handmatig bij u geplaatst, en Shopify toont nog steeds Request fulfillment.** Druk niet op <b>Request fulfillment</b>: het verzoek komt bij ons binnen als een nieuwe bestelling voor elk gekoppeld product erin, en wij betalen haar en versturen een tweede pakket. Zolang u het niet aanvraagt, komt er niets bij ons binnen. Om de artikelen zelf af te sluiten in Shopify, opent u de bestelling, klikt u op <b>…</b> bij de niet-afgehandelde artikelen, kiest u <b>Change location</b> en selecteert u een van uw eigen locaties in plaats van <b>aiku-</b>. Druk daarna op <b>Mark as fulfilled</b> en voeg het trackingnummer van uw handmatige bestelling toe zodra wij die verstuurd hebben. Koppel het product de volgende keer in <b>Mijn producten</b> en druk op <b>Request fulfillment</b> in plaats van handmatig te bestellen.

**De bestelling blijft Ingediend en Onbetaald.** Er was niet genoeg saldo en geen kaart werkte. Betaal haar zoals getoond in <b>Betaal een bestelling die wacht</b>, en sla een kaart op voor de volgende.

**De bestelling zegt "We kunnen niet leveren aan ...".** Wij versturen vanaf deze website niet naar dat land. De bestelling is niet betaald en wordt niet verstuurd. Werk het afleveradres bij, of vraag het ons in de chat op onze website.

**De bestelling is betaald maar heeft al lang niet bewogen.** Vraag het ons in de chat op onze website, met het bestelnummer. Het bestelnummer is de <b>Referentie</b> in <b>Bestellingen</b>.

<aside class="wayfinder"><strong>Waar te klikken</strong>
<ul>
<li><b>Bekijk uw Shopify-bestellingen:</b> <b>Kanalen</b> → uw Shopify-winkel → <b>Bestellingen</b>.</li>
<li><b>Betaal een wachtende bestelling:</b> open de bestelling → <b>Betaal ... met saldo</b>.</li>
<li><b>Haal een ontbrekende bestelling binnen:</b> open het kanaal → <b>Bestellingen ophalen</b>.</li>
<li><b>Sla een kaart op:</b> <b>Opgeslagen kaarten</b> in het menu.</li>
</ul>
</aside>
