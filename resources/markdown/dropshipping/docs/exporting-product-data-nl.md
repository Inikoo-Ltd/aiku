---
title: Productgegevens en afbeeldingen exporteren
summary: Download de producten van een kanaal als een CSV-bestand, kies uw eigen kolommen en filters, en download alle productfoto's als één zip-bestand.
date: 2027-01-02
source_date: 2027-01-02
tags: producten, export, csv, afbeeldingen, downloaden, data-feed
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
Op <b>Mijn producten</b> van een kanaal staan drie downloadknoppen: <b>CSV</b> geeft de volledige gegevens van elk product in de lijst, <b>⋮</b> laat u de kolommen en filters kiezen voor een kleinere CSV, en <b>Afbeeldingen</b> plaatst alle foto's in één zip-bestand. U kunt ook één product, familie, afdeling of collectie downloaden vanaf de pagina ervan in de <b>Catalogus</b>.
</aside>

## Waar de knoppen staan

1. Open <b>Kanalen</b> in het menu, klik op uw kanaal en open <b>Mijn producten</b>.
2. Rechtsboven ziet u een groep knoppen: <b>CSV</b>, <b>⋮</b> en <b>Afbeeldingen</b>.

De knoppen verschijnen alleen wanneer het kanaal producten heeft en niet gesloten is, en niet op het tabblad <b>Mijn bundels</b>. De bestanden bevatten alleen de producten van dit kanaal. Om een ander kanaal te exporteren, opent u de <b>Mijn producten</b> daarvan.

<!-- screenshot: de knoppengroep CSV / ⋮ / Images bovenaan Mijn producten -->

## Volledige productgegevens (CSV)

Druk op <b>CSV</b>. Het bestand wordt meteen gedownload. Open het in Excel, Google Sheets of een ander rekenbladprogramma. Elke rij is één product, elke kolom één detail.

De kolommen zijn:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> of <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (uw eigen referentie voor het product, indien ingesteld).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (EU-cosmeticanummer, als het product er een heeft).
- <b>Price</b>: uw prijs voor één outer (het pak dat u bestelt). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: de productnaam.
- <b>Unit RRP</b>: adviesverkoopprijs voor één eenheid.
- <b>Unit net weight</b> en <b>Package weight (shipping)</b>, in kilogram. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> en <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: een voorraadniveau, geen getal: <b>Normal</b>, <b>Low</b> (onder 20), <b>VeryLow</b> (onder 5), <b>OutofStock</b>, <b>Discontinuing</b> of <b>Discontinued</b>.
- <b>Images</b>: links naar de foto's op volledige grootte, gescheiden door komma's.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: wanneer elk onderdeel voor het laatst veranderde.
- <b>Available Quantity</b>: hoeveel van dit product we nu kunnen leveren, geteld in de verpakkingen die u bestelt (niet in de losse eenheden binnen een verpakking). Producten die we op bestelling maken of inkopen, tonen altijd 250. Dit is 0 wanneer het product niet te koop is.
- <b>For sale</b>: <b>Yes</b> of <b>No</b>.
- <b>EU responsible person</b>: naam, adres en e-mailadres van het bedrijf dat in de EU verantwoordelijk is voor het product.
- <b>Manufacturer</b>: wie het product heeft gemaakt. De kolom is leeg als wij dit gegeven niet hebben.
- <b>Warnings</b> en <b>How to use</b>: de veiligheidsteksten die wij van het product hebben. Sommige zijn in een andere taal geschreven dan die van de winkel.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: links naar de gepubliceerde documenten van het product. Meerdere links zijn gescheiden door komma's, de nieuwste eerst.

Bundels worden weggelaten. Om ze op te nemen, opent u <b>⋮</b> en vinkt u eerst <b>Bundels opnemen</b> aan.

## Uw eigen kolommen en filters

Druk op <b>⋮</b> (<b>Andere exportopties</b>). Er opent een paneel:

- <b>Bundels</b>: vink <b>Bundels opnemen</b> aan om uw bundels toe te voegen. Dit staat standaard uit en geldt voor beide CSV-downloads.
- <b>Kolommen om te exporteren</b>: vink de kolommen aan die u wilt. <b>Alles selecteren</b> en <b>Alles deselecteren</b> staan bovenaan. De kolommen zijn de codes en namen van product, afdeling, subafdeling en familie, barcode, materialen, afmetingen, gewichten, oorsprong en douanecodes, <b>Voorraad</b> (een getal), <b>Status</b> (<b>Op voorraad</b> of <b>Niet op voorraad</b>), <b>Te koop</b> en <b>Gegevens bijgewerkt</b>. De laatste kolommen zijn de veiligheidsgegevens uit de volledige CSV: verantwoordelijke persoon, fabrikant, waarschuwingen, gebruiksaanwijzing en links naar de documenten.
- <b>Productstatus</b>: <b>Actief</b>, <b>Stopzetten</b>, <b>Stopgezet</b>. Alleen <b>Actief</b> staat aan het begin aangevinkt.
- <b>Productverkoopstatus</b>: <b>Sluit producten uit die niet te koop zijn.</b>, <b>Sluit producten uit die niet op voorraad zijn.</b>, <b>Alleen producten die niet te koop zijn</b>.

Druk op <b>Exporteer uitgebreide eigenschappen</b>. Het bestand opent in een nieuw tabblad en wordt gedownload. Dit bestand heeft geen prijzen, beschrijvingen of afbeeldingslinks: gebruik de volledige <b>CSV</b> daarvoor.

<!-- screenshot: het paneel Export Options met Columns to Export, Product State en Product Sale Status -->

## Alle productfoto's (zip)

1. Druk op <b>Afbeeldingen</b>. Een venster meldt <b>Your download images request is being processed.</b> Wij verzamelen de foto's van elk product in de lijst.
2. Zodra het klaar is, meldt het venster <b>Je afbeeldingen staan klaar om te downloaden.</b> Druk op <b>Download</b> en bewaar het zip-bestand.
3. De knop toont nu <b>Afbeeldingen downloaden</b>. Houd de muis erboven om te zien hoe lang de link nog werkt. De link verloopt één dag nadat hij is aangemaakt.

Elke foto heeft als naam de productcode en een nummer, bijvoorbeeld <b>abc-01__12345.jpg</b>, zodat u kunt zien bij welk product hij hoort.

Wanneer producten in het kanaal worden toegevoegd of gewijzigd, wordt de oude zip verwijderd. Druk opnieuw op <b>Afbeeldingen</b> om een nieuwe te maken.

Er zitten geen productvideo's in deze download.

## Eén product, familie of collectie

Open in <b>Catalogus</b> een product, familie, subafdeling, afdeling of collectie. Rechtsboven:

- <b>CSV</b> downloadt de producten ervan met dezelfde kolommen als de volledige CSV.
- Druk op product-, familie- en collectiepagina's op <b>⋮</b> en kies <b>Afbeeldingen</b> onder <b>Selecteer een ander downloadbestandstype</b> om hun foto's als zip-bestand te downloaden.

Op de cataloguspagina's van onze website heeft elke familie en elk product in de lijst twee downloadicoontjes: <b>Producten downloaden (csv)</b> en <b>Afbeeldingen downloaden (zip)</b>.

## Als er iets misgaat

- **Ik zie de knoppen CSV en Images niet.** Het kanaal heeft nog geen producten, het kanaal is gesloten, of u bevindt zich op het tabblad <b>Mijn bundels</b>. Voeg eerst producten toe, of ga terug naar het tabblad <b>Mijn producten</b>.
- **De CSV heeft minder producten dan Mijn producten.** De volledige <b>CSV</b> laat bundels weg. Het bestand <b>Exporteer uitgebreide eigenschappen</b> gebruikt ook de filters <b>Productstatus</b> en <b>Productverkoopstatus</b>: vink alle statussen aan om alles te krijgen.
- **"Selecteer ten minste één kolom".** Vink minstens één kolom aan onder <b>Kolommen om te exporteren</b>.
- **De link van de afbeeldingen zegt Expired of opent niet.** Druk opnieuw op <b>Afbeeldingen</b> om een nieuwe zip te maken.
- **De zip bevat alleen een bestand genaamd error.txt.** Geen van de producten in de lijst heeft een foto. Controleer of het kanaal producten heeft.
- **Manufacturer, Warnings of een documentkolom is leeg.** Wij hebben dit gegeven niet voor het product. Niet elk product heeft elk document nodig. Een bundel van meerdere producten heeft geen documentlinks: bekijk elk product in de bundel.
- **Excel toont vreemde tekens.** Open het bestand met <b>Data → From Text/CSV</b> en kies UTF-8, of open het in Google Sheets.
- **"De datafeed voor ... is nog niet beschikbaar, probeer het later opnieuw."** Het bestand voor die familie of afdeling wordt nog gemaakt. Probeer het over een paar minuten opnieuw.
