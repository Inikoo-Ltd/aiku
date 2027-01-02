---
title: Il canale Manual/API
summary: Crea un canale Manual/API per vendere dal tuo sito, marketplace o app, inserire ordini a mano o inviarceli tramite la nostra API.
date: 2027-01-02
source_date: 2027-01-02
tags: manuale, api, canale di vendita, sito personale, token api, integrazione
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
---

<aside class="tldr">
Usa un canale <b>Manual/API</b> quando il tuo negozio non è su una delle piattaforme a cui ci colleghiamo, oppure quando vuoi digitare gli ordini tu stesso. Vai su <b>Canali</b>, premi <b>Aggiungi canale di vendita</b>, poi <b>Crea</b> sulla card <b>Manual/API</b> e dagli un nome. Poi aggiungi prodotti a <b>I miei prodotti</b>, aggiungi i tuoi acquirenti come <b>Clienti finali</b> e crei ordini per loro, a mano o tramite l'API.
</aside>

## Quando usare un canale Manual/API

Un canale Manual/API non è collegato a nessun negozio. Non viene caricato nulla su un sito e nessun ordine arriva da solo. Usalo quando:

- Vendi sul tuo sito, su un marketplace a cui non ci colleghiamo, sui social o per telefono, e vuoi inviarci ogni ordine tu stesso.
- Hai un tuo sistema o sviluppatore e vuoi inviarci ordini tramite la nostra API.

Se il tuo negozio è su una piattaforma mostrata nella pagina <b>Aggiungi canale di vendita</b>, come Shopify, WooCommerce, eBay o TikTok Shop, collega invece quella piattaforma. Così i prodotti vengono caricati per te e gli ordini arrivano da soli.

Puoi avere più di un canale Manual/API, per esempio uno per ogni sito.

## Creare il canale

1. Apri <b>Canali</b> nel menu. Vedi l'elenco dei tuoi <b>Canali di vendita</b>.
2. Premi <b>Aggiungi canale di vendita</b>. La pagina mostra <b>Selezioni il canale da creare</b>.
3. Sulla card <b>Manual/API</b> premi <b>Crea</b>.
4. Si apre una finestra <b>Crea piattaforma manuale</b>. Digita un nome per il canale, per esempio il nome del tuo sito. Il nome può avere fino a 28 caratteri.
5. Premi <b>Crea</b>.

<!-- screenshot: la pagina Add Sales Channel con la card Manual/API e il suo pulsante Create, e la finestra Create platform manual -->

Vedi il messaggio <b>Il suo negozio manuale è stato creato.</b> e si apre la pagina del canale.

Ogni tuo canale ha bisogno del proprio nome. Se il nome è già usato da un altro dei tuoi canali, la finestra mostra un errore. Scegli un nome diverso.

## La pagina del tuo canale

La pagina del canale ha il nome del tuo canale come titolo e l'intestazione <b>Gestione degli ordini manuali/API</b>. Mostra tre riquadri, ciascuno con un link <b>Visualizza tutto</b>:

- <b>Ordini</b>: gli ordini che hai inserito in questo canale.
- <b>Clienti finali</b>: le persone a cui invii ordini.
- <b>Prodotti</b>: i prodotti nel tuo elenco <b>I miei prodotti</b>.

Nel menu, sotto il nome del canale, trovi:

- <b>Carrelli</b>: ordini che hai iniziato e non hai ancora pagato.
- <b>I miei prodotti</b>: i prodotti che vendi in questo canale. Vedi [Gestire i prodotti sul canale Manual/API](/docs/managing-products-on-the-manual-channel).
- <b>Clienti finali</b>: i tuoi acquirenti. Vedi [Gestire i clienti](/docs/managing-clients).
- <b>Ordini</b>: i tuoi ordini inseriti. Vedi [Inserire ordini manualmente](/docs/placing-orders-manually).
- <b>API</b>: token e documentazione per collegare il tuo sistema. Il pulsante <b>API</b> in alto nella pagina del canale, accanto a <b>Modifica</b>, apre la stessa pagina. Quando la finestra è stretta o la chat è aperta accanto alla pagina, il menu può mostrare solo le icone, senza i nomi: usa il pulsante o cerca l'icona della spina.

Il modo abituale di lavorare è:

1. Aggiungi i prodotti che vendi a <b>I miei prodotti</b> con <b>Aggiungi prodotti</b>. Serve per l'API. Per gli ordini che digiti tu stesso è facoltativo: il carrello ti permette di scegliere qualsiasi prodotto che vendiamo.
2. Quando ricevi un ordine, apri <b>Clienti finali</b>, trova il tuo acquirente o aggiungilo.
3. Sulla pagina del cliente premi <b>Crea ordine</b>, aggiungi prodotti e quantità e paga.

## Cambiare il nome o chiudere il canale

Per rinominare il canale, premi <b>Modifica</b> sulla pagina del canale e cambia <b>Nome del negozio</b>.

Per chiudere un canale, vai su <b>Canali</b> e premi il pulsante di chiusura nella colonna <b>Azione</b> (tooltip <b>Chiudi canale</b>). La finestra <b>Chiudere questo canale?</b> spiega cosa comporta la chiusura; scrivi il nome del canale e premi <b>Chiudi canale</b>. Un canale chiuso esce dal menu. I tuoi ordini e fatture passati vengono conservati.

## Collegare il tuo sistema con l'API

L'API permette al tuo sito o alla tua app di fare da sola quello che fai nelle pagine del canale: leggere il nostro catalogo prodotti con prezzi in tempo reale, aggiungere prodotti a <b>I miei prodotti</b>, creare e cambiare clienti, creare ordini, aggiungervi prodotti, inviarli e seguirli. Puoi anche scaricare il tuo elenco <b>I miei prodotti</b> come feed CSV o JSON per caricare i prodotti nel tuo sito. Entrambi i feed danno anche i dati di sicurezza di ogni prodotto: persona responsabile nell'UE, produttore, avvertenze, istruzioni per l'uso e link ai documenti di sicurezza. Vedi [Esportare i dati e le immagini dei prodotti](/docs/exporting-product-data).

Apri <b>API</b> sotto il tuo canale. La pagina ha queste schede:

- <b>Panoramica</b>: come collegarsi, l'indirizzo base dell'API e il pulsante <b>Documentazione API</b>. La documentazione elenca ogni endpoint con esempi.
- <b>Token API</b>: i token di questo canale.
- <b>Chiamate API</b>: le richieste fatte dal tuo sistema.
- <b>Cronologia</b>: le modifiche fatte sul tuo account.

Parti dai clienti: ogni ordine API appartiene a un cliente, quindi il tuo sistema crea prima il cliente. [Creare clienti con l'API](/docs/creating-clients-with-the-api) ha un esempio completo di richiesta e risposta, ogni campo e il significato di ogni errore.

### Ottenere un token

1. Premi <b>Genera token API</b>.
2. Se il token serve solo per leggere i dati, spunta <b>Sola lettura (non è possibile creare, modificare o inviare ordini)</b>.
3. Premi <b>Clicca per generare</b>.
4. Copia il token con l'icona di copia e conservalo al sicuro. La finestra dice <b>Conservi questo token in un luogo sicuro, non potrà più vederlo.</b> La breve etichetta nell'elenco token è solo un nome, non il token.

Invia il token con ogni richiesta nell'header <b>Authorization: Bearer</b> seguito dal tuo token. Ogni token appartiene a un canale: prodotti, clienti e ordini che il tuo sistema crea vanno a quel canale. Per far smettere di funzionare un token, eliminalo nella scheda <b>Token API</b>.

<!-- screenshot: la pagina API, scheda Overview con i pulsanti API documentation e Generate API token -->

### Prova prima su staging

La scheda <b>Panoramica</b> ha anche <b>Apri staging mirror</b>. Staging è una copia separata del sito dove puoi fare test senza ordini o pagamenti reali. Accedi con la stessa email e password. Staging viene reimpostato regolarmente con una copia nuova, il che cancella ciò che hai creato lì. I token del sito reale non funzionano su staging: genera un token separato su staging, e uno nuovo dopo ogni reset. L'indirizzo base di staging è mostrato nella scheda <b>Panoramica</b>.

### Come vengono pagati gli ordini dall'API

Quando il tuo sistema invia un ordine, lo paghiamo prima dal saldo del tuo account, poi dalle tue carte salvate. Aggiungi una carta prima di iniziare. Una volta che hai un token, il menu mostra <b>Carte salvate</b>. Finché non è salvata nessuna carta, la pagina API mostra <b>Non ha ancora salvato nessuna carta.</b> con un pulsante <b>Aggiungi carta</b>.

Se né il tuo saldo né le tue carte coprono l'ordine, l'ordine viene segnato <b>Non pagato</b> e non passa al magazzino. Ricarica il tuo saldo con <b>Ricarica</b>, apri l'ordine e premi <b>Paga … con saldo</b>. Il pulsante compare quando il tuo saldo copre l'importo dovuto.

## Quando qualcosa non funziona

- <b>Il nome è già usato quando creo il canale.</b> Un altro dei tuoi canali aperti ha quel nome. Digita un nome diverso. Il nome di un canale chiuso può essere riusato.
- <b>I miei ordini non arrivano da soli.</b> Un canale Manual/API non raccoglie mai ordini da un sito. Creali nella pagina del cliente, oppure inviali dal tuo sistema tramite l'API. Se vendi su una piattaforma mostrata nella pagina <b>Aggiungi canale di vendita</b>, collega quella piattaforma come canale a sé.
- <b>I miei prodotti non sono sul mio sito.</b> Non carichiamo nulla da un canale Manual/API. Caricali tu stesso nel tuo sito, con lo scarico CSV in <b>I miei prodotti</b> o tramite l'API.
- <b>Ho perso il mio token API.</b> Non può essere mostrato di nuovo. Genera un nuovo token, mettilo nel tuo sistema ed elimina quello vecchio.
- <b>L'API rifiuta di creare un cliente.</b> Invia l'indirizzo dentro un oggetto <b>address</b>, con il paese come codice ISO in <b>country_code</b>, per esempio <b>GB</b>. Vedi [Creare clienti con l'API](/docs/creating-clients-with-the-api).
- <b>L'API risponde che non posso creare o cambiare ordini.</b> Il token è di sola lettura. Genera un token senza <b>Sola lettura</b> spuntato.
- <b>L'API rifiuta le mie richieste per un po'.</b> Ogni token può fare fino a 120 richieste al minuto. Rallenta il tuo sistema e riprova dopo un minuto.
- <b>L'API dice "This order has no products yet".</b> Aggiungi almeno un prodotto all'ordine prima di inviarlo.
- <b>L'API dice "Unable to find related portfolio item".</b> Tramite l'API aggiungi un prodotto a un ordine tramite il suo elemento <b>I miei prodotti</b>, non tramite il prodotto stesso. Aggiungi prima il prodotto a <b>I miei prodotti</b> e usa l'id di quell'elemento.
- <b>L'API dice che esiste già un'altra transazione con lo stesso prodotto.</b> Il prodotto è già nell'ordine. Cambia la quantità di quella riga invece di aggiungerlo di nuovo.
- <b>L'API dice che l'ordine "is already in the 'submitted' state and cannot be updated".</b> Gli ordini inviati non possono essere cambiati o eliminati tramite l'API. Chiedici nella chat del nostro sito se l'ordine deve cambiare.
- <b>Il mio ordine API mostra Non pagato.</b> Il tuo saldo e le tue carte salvate non lo coprivano. Ricarica il tuo saldo, apri l'ordine e premi <b>Paga … con saldo</b>, e controlla che la tua carta salvata sia ancora valida.
