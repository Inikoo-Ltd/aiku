---
title: Esportare i dati e le immagini dei prodotti
summary: Scarica i prodotti di un canale come file CSV, scegli le tue colonne e i tuoi filtri, e scarica tutte le foto dei prodotti come un unico file zip.
date: 2027-01-02
source_date: 2027-01-02
tags: products, export, csv, images, download, data feed
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
Su <b>I miei prodotti</b> di un canale ci sono tre pulsanti di download: <b>CSV</b> fornisce i dettagli completi di ogni prodotto nell'elenco, <b>⋮</b> ti permette di scegliere le colonne e i filtri per un CSV più piccolo, e <b>Immagini</b> mette tutte le foto in un unico file zip. Puoi anche scaricare un singolo prodotto, famiglia, dipartimento o collezione dalla sua pagina in <b>Catalogo</b>.
</aside>

## Dove si trovano i pulsanti

1. Apri <b>Canali</b> nel menu, clicca sul tuo canale e apri <b>I miei prodotti</b>.
2. In alto a destra vedi un gruppo di pulsanti: <b>CSV</b>, <b>⋮</b> e <b>Immagini</b>.

I pulsanti compaiono solo quando il canale ha prodotti e non è chiuso, e non nella scheda <b>I miei Bundles</b>. I file contengono solo i prodotti di questo canale. Per esportare un altro canale, apri il suo <b>I miei prodotti</b>.

<!-- screenshot: il gruppo di pulsanti CSV / ⋮ / Images in alto in My Products -->

## Dettagli completi dei prodotti (CSV)

Premi <b>CSV</b>. Il file si scarica subito. Aprilo in Excel, Google Sheets o qualsiasi programma di fogli di calcolo. Ogni riga è un prodotto, ogni colonna un dettaglio.

Le colonne sono:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> o <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (il tuo riferimento personale per il prodotto, se ne hai impostato uno).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (numero cosmetico UE, quando il prodotto ne ha uno).
- <b>Price</b>: il tuo prezzo per un cartone esterno (la confezione che ordini). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: il nome del prodotto.
- <b>Unit RRP</b>: prezzo di vendita consigliato per un'unità.
- <b>Unit net weight</b> e <b>Package weight (shipping)</b>, in chilogrammi. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> e <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: un livello di scorta, non un numero: <b>Normal</b>, <b>Low</b> (sotto 20), <b>VeryLow</b> (sotto 5), <b>OutofStock</b>, <b>Discontinuing</b> o <b>Discontinued</b>.
- <b>Images</b>: link alle foto a dimensione piena, separati da virgole.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: quando ciascuna parte è stata modificata l'ultima volta.
- <b>Available Quantity</b>: la quantità di questo prodotto che possiamo spedire ora, contata nelle confezioni che ordini (non nelle singole unità dentro una confezione). I prodotti che realizziamo o ordiniamo su richiesta mostrano sempre 250. È 0 quando il prodotto non è in vendita.
- <b>For sale</b>: <b>Yes</b> o <b>No</b>.
- <b>EU responsible person</b>: nome, indirizzo ed e-mail dell'azienda che risponde del prodotto nell'UE.
- <b>Manufacturer</b>: chi ha fabbricato il prodotto. È vuota quando non abbiamo il dato.
- <b>Warnings</b> e <b>How to use</b>: i testi di sicurezza che abbiamo per il prodotto. Alcuni sono scritti in una lingua diversa da quella del negozio.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: link ai documenti pubblicati del prodotto. Se i link sono più di uno, sono separati da virgole, il più recente per primo.

I bundle sono esclusi. Per includerli, apri <b>⋮</b> e spunta prima <b>Includi bundle</b>.

## Le tue colonne e i tuoi filtri

Premi <b>⋮</b> (<b>Altre opzioni di esportazione</b>). Si apre un pannello:

- <b>Pacchetti</b>: spunta <b>Includi bundle</b> per aggiungere i tuoi bundle. È disattivato per impostazione predefinita e si applica a entrambi i download CSV.
- <b>Colonne da esportare</b>: spunta le colonne che vuoi. <b>Seleziona tutto</b> e <b>Deseleziona tutto</b> sono in alto. Le colonne sono i codici e i nomi di prodotto, dipartimento, sottodipartimento e famiglia, codice a barre, materiali, dimensioni, pesi, codici di origine e doganali, <b>Stock</b> (un numero), <b>Stato</b> (<b>Disponibile</b> o <b>Esaurito</b>), <b>In vendita</b> e <b>Dati aggiornati</b>. Le ultime colonne sono i dati di sicurezza del CSV completo: persona responsabile, produttore, avvertenze, istruzioni per l'uso e link ai documenti.
- <b>Stato del prodotto</b>: <b>Attivo</b>, <b>In dismissione</b>, <b>Fuori produzione</b>. Solo <b>Attivo</b> è spuntato all'inizio.
- <b>Stato di vendita del prodotto</b>: <b>Escludi i prodotti che non sono in vendita</b>, <b>Escludi i prodotti esauriti</b>, <b>Solo prodotti non in vendita</b>.

Premi <b>Esporta proprietà estese</b>. Il file si apre in una nuova scheda e si scarica. Questo file non ha prezzi, descrizioni o link alle immagini: usa il <b>CSV</b> completo per quelli.

<!-- screenshot: il pannello Export Options con Columns to Export, Product State e Product Sale Status -->

## Tutte le foto dei prodotti (zip)

1. Premi <b>Immagini</b>. Una finestra dice <b>Your download images request is being processed.</b> Raccogliamo le foto di ogni prodotto nell'elenco.
2. Quando è pronto, la finestra dice <b>Le Sue immagini sono pronte per il download.</b> Premi <b>Scarica</b> e salva il file zip.
3. Il pulsante ora dice <b>Scarica le immagini</b>. Tieni il mouse sopra per vedere per quanto tempo il link funziona ancora. Il link scade un giorno dopo essere stato creato.

Ogni foto è nominata con il codice prodotto e un numero, ad esempio <b>abc-01__12345.jpg</b>, così puoi vedere a quale prodotto appartiene.

Ogni volta che i prodotti nel canale vengono aggiunti o modificati, il vecchio zip viene eliminato. Premi di nuovo <b>Immagini</b> per crearne uno nuovo.

Non ci sono video dei prodotti in questo download.

## Un singolo prodotto, famiglia o collezione

In <b>Catalogo</b>, apri un prodotto, una famiglia, un sottodipartimento, un dipartimento o una collezione. In alto a destra:

- <b>CSV</b> scarica i suoi prodotti con le stesse colonne del CSV completo.
- Sulle pagine di prodotto, famiglia e collezione, premi <b>⋮</b> e scegli <b>Immagini</b> sotto <b>Seleziona un altro tipo di file da scaricare</b> per scaricare le loro foto come file zip.

Sulle pagine del catalogo del nostro sito, ogni famiglia e prodotto nell'elenco ha due icone di download: <b>Scarica prodotti (CSV)</b> e <b>Scarica immagini (ZIP)</b>.

## Quando qualcosa non funziona

- **Non vedo i pulsanti CSV e Images.** Il canale non ha ancora prodotti, il canale è chiuso, oppure sei nella scheda <b>I miei Bundles</b>. Aggiungi prima i prodotti, oppure torna alla scheda <b>I miei prodotti</b>.
- **Il CSV ha meno prodotti rispetto a I miei prodotti.** Il <b>CSV</b> completo esclude i bundle. Il file <b>Esporta proprietà estese</b> usa anche i filtri <b>Stato del prodotto</b> e <b>Stato di vendita del prodotto</b>: spunta tutti gli stati per ottenere tutto.
- **"Seleziona almeno una colonna".** Spunta almeno una colonna sotto <b>Colonne da esportare</b>.
- **Il link delle immagini dice Expired o non si apre.** Premi di nuovo <b>Immagini</b> per creare un nuovo zip.
- **Lo zip contiene solo un file chiamato error.txt.** Nessuno dei prodotti nell'elenco ha una foto. Controlla che il canale abbia prodotti.
- **Manufacturer, Warnings o una colonna dei documenti è vuota.** Non abbiamo questo dato per il prodotto. Non tutti i prodotti hanno bisogno di tutti i documenti. Un bundle composto da più prodotti non ha link ai documenti: guarda ogni prodotto che contiene.
- **Excel mostra lettere strane.** Apri il file con <b>Data → From Text/CSV</b> e scegli UTF-8, oppure aprilo in Google Sheets.
- **"Il feed di dati per ... non è ancora disponibile, riprovi più tardi."** Il file per quella famiglia o dipartimento è ancora in preparazione. Riprova tra qualche minuto.
