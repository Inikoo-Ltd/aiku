---
title: Gestire i prodotti sul canale Manual/API
summary: Aggiungi i prodotti che vendi a My Products su un canale Manual/API, importali da un foglio di calcolo o da un altro canale, scarica i tuoi dati e le tue immagini prodotto, e rimuovi i prodotti che non vendi più.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, my products, portfolio, add products, import, csv, images
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
<b>I miei prodotti</b> è l'elenco dei prodotti che vendi in un canale. Aprilo sotto il tuo canale Manual/API e premi <b>Aggiungi prodotti</b> per scegliere prodotti dal nostro catalogo. Su un canale Manual/API non viene caricato nulla da nessuna parte: l'elenco è per il tuo uso personale e per l'API. Non ti serve per inserire ordini a mano. Per smettere di vendere un prodotto, premi il pulsante <b>X</b> sulla sua riga.
</aside>

## Aprire I miei prodotti

Vai al tuo canale Manual/API nel menu e apri <b>I miei prodotti</b>. Puoi anche premere <b>Visualizza tutto</b> sul riquadro <b>Prodotti</b> della pagina del canale.

Se l'elenco è vuoto, la pagina dice <b>Non ha nessun articolo nel suo portfolio</b> e mostra un pulsante <b>Aggiungi prodotto</b>.

Ogni riga prodotto mostra l'immagine, il nome e il codice, la scorta disponibile (<b>Stock:</b>), il peso, il tuo prezzo (<b>Prezzo:</b>) e il prezzo di vendita consigliato (<b>Prezzo consigliato:</b>).

## Aggiungere prodotti

1. Premi <b>Aggiungi prodotti</b>.
2. Si apre una finestra <b>Aggiungi prodotti al prodotto</b>.
3. Scegli come cercare: <b>Prodotto</b> cerca nomi e codici prodotto, <b>Reparto</b>, <b>Sottoreparto</b> e <b>Famiglia</b> trovano i prodotti in un gruppo con quel nome.
4. Digita nel campo di ricerca e spunta i prodotti che vuoi.
5. Premi <b>Aggiungi … products and close</b>. Il numero indica quanti ne hai spuntati.

<!-- screenshot: la finestra Add products con il filtro Product / Department / Sub-department / Family e il pulsante Add products and close -->

Vedi <b>Portfolio aggiunti con successo</b> e i prodotti compaiono nell'elenco.

## Aggiungere molti prodotti insieme

### Da un foglio di calcolo

1. Premi il pulsante di caricamento accanto a <b>Aggiungi prodotti</b> (tooltip <b>Importa da file xlsx</b>).
2. Nella finestra <b>Importazione in blocco dei portfolio</b>, premi <b>Scarica modello (.xlsx)</b>.
3. Compila la colonna <b>sku</b> con i nostri codici prodotto, uno per riga. La colonna <b>title</b> è facoltativa.
4. Carica il file.

Le righe vengono saltate quando il codice non esiste nel nostro negozio o il prodotto non è in vendita. La cronologia del caricamento mostra cosa è stato aggiunto e cosa è fallito.

### Da un altro canale

Se hai già prodotti in un altro canale, puoi copiarli. Premi il pulsante con i tre puntini accanto a <b>Aggiungi prodotti</b>. Sotto <b>Clona il portfolio dal canale:</b> scegli il canale da cui copiare. Il numero tra parentesi indica quanti prodotti ha. La copia viene eseguita in background e la pagina si ricarica quando è terminata.

## Trovare prodotti nel tuo elenco

Usa il campo di ricerca, o i pulsanti filtro sopra l'elenco:

- <b>Solo in vendita</b>: prodotti che puoi ordinare ora.
- <b>Non in vendita</b>: prodotti che non stiamo vendendo al momento.
- <b>Fuori produzione</b>: prodotti che non venderemo più.
- <b>Esaurito</b>: prodotti senza scorta al momento.

Un'icona a scatola barrata significa che il prodotto è fuori produzione. Il suo tooltip dice <b>Questa linea di prodotti è fuori produzione. La preghiamo di rimuovere questo articolo</b>. Un'icona di denaro barrata significa <b>Questa linea di prodotti non è attualmente in vendita</b>. Togli questi prodotti dal tuo sito web, così i tuoi acquirenti non possono ordinarli.

## Ottenere dati e immagini dei prodotti per il tuo sito

Su un canale Manual/API non carichiamo prodotti sul tuo sito. Prendi i dati da qui:

- <b>CSV</b>: scarica il tuo elenco prodotti con prezzi, scorte e descrizioni.
- Il pulsante con i tre puntini accanto a <b>CSV</b> apre <b>Opzioni di esportazione</b>. Scegli le colonne, lo <b>Stato del prodotto</b> e lo <b>Stato di vendita del prodotto</b> che vuoi, poi premi <b>Esporta proprietà estese</b>. Spunta <b>Includi bundle</b> per aggiungere i tuoi bundle.
- <b>Immagini</b>: prepara un download delle immagini dei tuoi prodotti. Quando è pronto, premi <b>Scarica le immagini</b>. Il link funziona solo per un tempo limitato, indicato nel tooltip del pulsante.
- Tramite l'API, il tuo sistema può leggere lo stesso elenco, e scaricarlo come feed CSV o JSON. Vedi [Il canale Manual/API](/docs/manual-and-api-channel).

Le scorte e i prezzi cambiano. Scarica di nuovo l'elenco, o leggilo tramite l'API, abbastanza spesso da mantenere corretto il tuo sito web.

## Rimuovere un prodotto

Premi il pulsante <b>X</b> sulla riga del prodotto (tooltip <b>Rimuovi il prodotto dall'elenco</b>). Il prodotto lascia il tuo elenco. Gli ordini già effettuati con esso non vengono modificati. Puoi aggiungerlo di nuovo più avanti con <b>Aggiungi prodotti</b>.

## Quando qualcosa non funziona

- <b>Non trovo un prodotto nella finestra Aggiungi prodotti.</b> Controlla di cercare nella scheda giusta: <b>Prodotto</b> cerca nomi e codici prodotto, <b>Famiglia</b> e <b>Reparto</b> cercano nomi di gruppo. La finestra non mostra i prodotti già presenti nel tuo elenco, i prodotti non in vendita e i prodotti fuori produzione.
- <b>Il caricamento del mio foglio di calcolo ha saltato righe con "SKU non trovato in questo negozio".</b> Il codice nella colonna <b>sku</b> non è uno dei nostri codici prodotto su questo sito. Copia il codice esattamente come mostrato sul prodotto.
- <b>Il caricamento del mio foglio di calcolo ha saltato righe con "Il prodotto non è in vendita".</b> Non vendiamo quel prodotto al momento. Lascialo fuori.
- <b>Un prodotto risulta fuori produzione o non in vendita.</b> Non puoi ordinarlo. Rimuovilo dal tuo sito web e da <b>I miei prodotti</b>.
- <b>Un prodotto è esaurito.</b> Resta nel tuo elenco. Usa <b>Esaurito</b> per trovare questi prodotti e nasconderli sul tuo sito finché non tornano disponibili.
- <b>Il link di download delle immagini non funziona più.</b> Il link scade. Premi di nuovo <b>Immagini</b> per crearne uno nuovo.
- <b>I miei prodotti non sono sul mio sito.</b> Non carichiamo mai nulla da un canale Manual/API. Caricali tu stesso con il download CSV o l'API. Se vendi su una piattaforma mostrata nella pagina <b>Aggiungi canale di vendita</b>, come Shopify, WooCommerce, eBay o TikTok Shop, collega quella piattaforma come proprio canale e i prodotti vengono caricati per te.
