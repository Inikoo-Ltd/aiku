---
title: Uw bestellingen bekijken
summary: Vind de bestellingen van elk verkoopkanaal, lees hun status, zie wat er is verstuurd en wat u heeft betaald, en begrijp waarom een bestelling onbetaald, geannuleerd of helemaal niet aanwezig is.
date: 2026-09-25
source_date: 2026-09-25
tags: bestellingen, bestelstatus, onbetaald, geannuleerd, bestellijst
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Bestellingen worden per verkoopkanaal bijgehouden. Open in het linkermenu uw kanaal en klik op <b>Bestellingen</b>. Elke bestelling toont zijn status, en een rode label <b>Onbetaald</b> wanneer we het geld nog niet konden afschrijven. Een onbetaalde bestelling wacht en wordt pas naar het magazijn gestuurd zodra ze betaald is. Klik op de bestelreferentie om de producten, het afleveradres, het trackingnummer en de factuur te zien.
</aside>

## Waar uw bestellingen staan

Elk kanaal dat u heeft gekoppeld (Shopify, eBay, TikTok, WooCommerce en de andere, en uw handmatige kanaal) heeft zijn eigen lijst met bestellingen.

1. Zoek in het linkermenu uw kanaal onder <b>Kanalen</b>.
2. Klik op <b>Bestellingen</b> eronder.

De lijst heeft deze kolommen: <b>Status</b>, <b>Referentie</b>, <b>Eindklant</b>, <b>Datum</b>, <b>Artikelen</b> en <b>Totaal</b>. De nieuwste bestellingen staan bovenaan. Gebruik het zoekvak om een bestelling op referentie te vinden.

De <b>Referentie</b> is ons bestelnummer. Het is niet het bestelnummer in uw winkel en het is geen trackingnummer. Om het trackingnummer te vinden, zie [Het trackingnummer van een bestelling vinden](/docs/tracking-numbers).

Op een Manual/API-kanaal staan bestellingen die u nog aan het voorbereiden bent niet in deze lijst. Ze staan onder <b>Winkelmandjes</b>, bij hetzelfde kanaal, totdat u ze plaatst.

Gebruik de exportknop bovenaan de pagina om de lijst te downloaden en kies <b>Excel</b> of <b>CSV</b>.

<!-- screenshot: de bestellijst van één kanaal, met de kolom Status, een referentie met de rode label Unpaid, en de exportknop -->

## Wat elke status betekent

- <b>Ingediend</b>: wij hebben de bestelling. Is ze niet betaald, dan blijft ze hier staan tot ze betaald is.
- <b>In het magazijn</b>: de bestelling is betaald en wacht om te worden gepickt.
- <b>Picken</b>: het magazijn pickt de producten.
- <b>Wachten</b>: het picken is gepauzeerd, bijvoorbeeld terwijl het magazijn een product controleert.
- <b>Gepickt</b>, <b>Wordt ingepakt</b>, <b>Verpakt</b>: het pakket wordt voorbereid.
- <b>Gefinaliseerd</b>: de bestelling is gefactureerd en klaar om te vertrekken.
- <b>Verzonden</b>: het pakket heeft ons magazijn verlaten. Het trackingnummer staat bij de bestelling.
- <b>Geannuleerd</b>: de bestelling wordt niet verstuurd.

Naast de referentie ziet u mogelijk ook kleine iconen voor <b>Premium verzending</b>, <b>Extra verpakking</b> en <b>Verzekering</b> wanneer u die voor die bestelling koos.

## Onbetaalde bestellingen

Een rode label <b>Onbetaald</b> betekent dat wij het volledige bedrag nog niet konden afschrijven. De bestelling blijft <b>Ingediend</b> en wordt niet naar het magazijn gestuurd.

Wanneer een bestelling uit uw winkel binnenkomt, betalen wij haar zo:

1. Eerst met uw saldo.
2. Is het saldo niet toereikend, dan met uw opgeslagen kaarten, te beginnen met uw standaardkaart.

Werkt geen van beide, dan wacht de bestelling en sturen wij u een e-mail dat ze on hold staat. Meestal gebeurt dit omdat er geen kaart is opgeslagen voor het kanaal. Om dit niet opnieuw te laten gebeuren, slaat u een kaart op: zie [Betalen voor uw bestellingen](/docs/topping-up-and-paying-with-balance).

Om een bestelling die wacht te betalen:

1. Vul uw saldo bij met minstens het verschuldigde bedrag. Zie [Betalen voor uw bestellingen](/docs/topping-up-and-paying-with-balance).
2. Open de bestelling opnieuw. Een geel vak zegt <b>Bestelling ... is nog niet betaald</b> en toont <b>Je saldo</b>.
3. Klik op de knop <b>Betaal ... met saldo</b>. Deze toont het verschuldigde bedrag.

De bestelling gaat dan naar het magazijn. De knop verschijnt alleen wanneer uw saldo het hele verschuldigde bedrag dekt, terwijl de bestelling <b>Ingediend</b> of <b>Picken</b> is.

<b>Let op:</b> wij proberen uw kaart niet zelf opnieuw. Een wachtende bestelling blijft wachten tot u haar betaalt.

## Binnen een bestelling

Klik op de bestelreferentie om deze te openen. U ziet:

- Bovenaan een tijdlijn met de stappen die de bestelling heeft doorlopen, en een label <b>Betaald</b> of <b>Onbetaald</b>.
- Uw klant: naam, e-mail, telefoon en afleveradres.
- <b>Gewicht</b>: het geschatte gewicht van alle producten.
- <b>Leveringsbonnen</b>: de pakketten, hun status, en onder <b>Zendingen</b> de koerier en het trackingnummer. Het PDF-icoon (<b>Picklijst downloaden</b>) downloadt de lijst met producten in het pakket.
- <b>Facturen</b>: onze factuur voor de bestelling, om te openen of als PDF te downloaden. Zie [Uw facturen](/docs/invoices).
- De prijssamenvatting: <b>Artikelen</b>, kosten, <b>Netto</b>, belasting en <b>Totaal</b>.

Dit zijn de extra kosten op deze website:

{order_charges}

- Het tabblad <b>Transacties</b>: elk product met zijn <b>Hoeveelheid</b>. Zijn er minder verstuurd dan besteld, dan wordt de verstuurde hoeveelheid rood boven de bestelde hoeveelheid getoond, die is doorgestreept.
- <b>Notities van personeel</b>, <b>Afleverinstructies</b> en <b>Overige instructies</b>. Leveringsinstructies worden op het verzendlabel afgedrukt.

<!-- screenshot: een bestelpagina met de tijdlijn, het vak Delivery Notes met een trackingnummer en het vak Invoices -->

## Wanneer niet alles is verstuurd

Soms kunnen wij niet elk product versturen, bijvoorbeeld wanneer er één op raakt terwijl we picken. De bestelpagina toont dan <b>Verzonden | Modified</b>, en in de lijst verschijnt een geel waarschuwingsicoon naast de status. Het tabblad <b>Transacties</b> toont welke producten niet zijn verstuurd. Het geld voor de producten die wij niet hebben verstuurd, gaat vanzelf terug naar uw saldo zodra de bestelling gefactureerd is.

## Geannuleerde bestellingen

Een geannuleerde bestelling toont bovenaan de status <b>Geannuleerd</b>, en een rood vak <b>Bestelling geannuleerd</b> wanneer er een reden is vastgelegd. Geld dat u er al voor betaalde, gaat terug naar uw saldo.

Bij een Shopify-bestelling staat bovenaan ook een synchronisatieknop (tooltip <b>Bestelstatus synchroniseren</b>). Klik erop om Shopify te laten weten dat de bestelling is geannuleerd. Ziet u <b>De bestelstatus op Shopify is actueel</b>, dan weet Shopify het al.

Er is geen annuleerknop. Om een bestelling te annuleren, vraag het ons in de chat op onze website met de bestelreferentie. Wij kunnen haar alleen annuleren voordat ze verzonden is. Zodra de bestelling verpakt is, kan het te laat zijn.

## Een beoordeling achterlaten

Op sommige van onze websites verschijnt, een tijdje nadat een bestelling is verzonden, een knop <b>Beoordeling</b> bovenaan de bestelling. Gebruik deze om de bestelling en de producten te beoordelen.

## Als er iets misgaat

**Een bestelling uit mijn winkel staat niet in de lijst.** Controleer dit, in deze volgorde:

- Alleen producten die in <b>Mijn producten</b> van dat kanaal staan, komen over. Staat geen enkel product van de bestelling in <b>Mijn producten</b>, dan verschijnt de bestelling niet in <b>Bestellingen</b>, omdat er niets is dat we kunnen versturen.
- Controleer of u naar het juiste kanaal kijkt. Elk kanaal heeft zijn eigen lijst.
- Het kanaal moet nog verbonden zijn. Zegt de kanaalpagina dat het niet verbonden is, verbind het dan eerst opnieuw.
- **Shopify**: alleen bestellingen die Shopify naar onze fulfilmentlocatie stuurt, komen over, en ze komen binnen als een fulfilmentverzoek. Staat een product in de bestelling niet in <b>Mijn producten</b>, dan wordt dat deel van het verzoek in Shopify geweigerd en komt de rest over. Wordt het hele verzoek geweigerd (geen van de producten staat in <b>Mijn producten</b>, of de bestelling heeft geen afleveradres), dan toont de bestelling in <b>Bestellingen</b> als <b>Geannuleerd</b>, met de reden onder <b>Notities van personeel</b>. Herstel de bestelling in Shopify en vraag opnieuw om fulfilment. Een bestelling die door uw eigen winkel wordt afgehandeld, al is afgehandeld, of waarvan het verzoek in Shopify is geannuleerd, komt niet over. Dit is meestal de reden dat een testbestelling niet aankomt: controleer in Shopify of de producten ervan op onze locatie op voorraad staan.

**Mijn Shopify-fulfilmentverzoek is geaccepteerd maar ik zie de bestelling niet om te betalen.** Kijk in <b>Bestellingen</b> van het Shopify-kanaal naar de status en een rode label <b>Onbetaald</b>. Staat ze er niet, vraag het ons dan in de chat op onze website met het Shopify-bestelnummer.

**De bestelling staat al lang op Ingediend.** Ze is bijna altijd onbetaald. Volg de stappen onder "Onbetaalde bestellingen" hierboven.

**De bestelling zegt "We kunnen niet leveren aan ...".** Wij versturen vanaf deze website niet naar dat land. Zie [Landen waar wij niet naartoe kunnen leveren](/docs/delivery-restrictions).

**Een product kwam kapot aan, of mijn koper wil iets terugsturen.** Vraag het ons in de chat op onze website met de bestelreferentie en foto's. Uw koper mag niets terugsturen voordat het is afgesproken met ons in de chat. Terugbetalingen gaan naar uw saldo.
