---
title: Inserire ordini manualmente
summary: Crea un ordine per un cliente su un canale Manual/API, aggiungi prodotti, scegli le opzioni di consegna, paga al checkout e segui l'ordine fino alla spedizione.
date: 2026-09-25
source_date: 2026-09-25
tags: manuale, ordini, carrello, checkout, pagamento, saldo, ritiro, spedizione
category: orders
series: manual
order: 4
shops: awd, dssk, dse
---

<aside class="tldr">
Apri il cliente nel tuo canale Manual/API e premi <b>Crea ordine</b>. Si apre un carrello: aggiungi prodotti con <b>Aggiungi prodotti</b>, scegli le opzioni di consegna e premi <b>Continua al checkout</b>. Usiamo prima il saldo del tuo account e paghi il resto con carta. Quando l'ordine è pagato passa al magazzino e lo segui sotto <b>Ordini</b>.
</aside>

## Prima di iniziare

- Ti serve un canale Manual/API. Vedi [Il canale Manual/API](/docs/manual-and-api-channel).
- La persona a cui spedisci deve essere un cliente di quel canale. Vedi [Gestire i clienti](/docs/managing-clients).

## Creare l'ordine

1. Apri il tuo canale Manual/API e poi <b>Clienti finali</b>.
2. Clicca sul nome del cliente. Si apre la pagina del cliente.
3. Premi <b>Crea ordine</b>.

Si apre il carrello per il nuovo ordine. In cima mostra il cliente, i suoi dati di contatto e l'indirizzo di consegna. Controlla nome e indirizzo prima di proseguire.

## Aggiungere prodotti

- <b>Aggiungi prodotti</b> apre una finestra <b>Aggiungi prodotti all'ordine</b>. Cerca per nome o codice del prodotto, digita la quantità e aggiungi i prodotti. Puoi scegliere qualsiasi prodotto che vendiamo, non solo quelli in <b>I miei prodotti</b>.
- <b>Carica prodotti</b> aggiunge molti prodotti da un foglio di calcolo. Scarica il modello (.xlsx) nella finestra, compila le colonne <b>code</b> e <b>quantity</b>, e caricalo.

I prodotti compaiono nell'elenco. Puoi cambiare le quantità lì, oppure rimuovere una riga. Il peso stimato del pacco è mostrato accanto all'indirizzo.

<!-- screenshot: un carrello con cliente e indirizzo in cima, prodotti nell'elenco, le opzioni di consegna e il pulsante Continue to Checkout -->

## Scegliere le opzioni di consegna

- <b>Per il ritiro</b>: attivalo se tu, o un corriere che prenoti, ritirerete l'ordine dal nostro magazzino invece di spedirlo noi. Ha un costo aggiuntivo. Quando è disattivato, inviamo l'ordine all'indirizzo mostrato. Premi <b>Modifica</b> sotto l'indirizzo per cambiarlo per questo ordine.
- Spedizione più veloce: su AW Dropship UK l'opzione si chiama <b>Same Day Dispatch</b>, su AW Dropship Europe <b>Premium Dispatch</b> e su AW Dropship España <b>Envío Premium</b>. Ha un costo aggiuntivo. Leggi l'icona informativa accanto per le condizioni.
- <b>Extra protective packing for fragile items</b> (solo AW Dropship UK): imballaggio extra per prodotti fragili. Ha un costo aggiuntivo.
- <b>Istruzioni per la consegna</b>: una nota per il corriere. <b>Questo messaggio verrà stampato sull'etichetta di spedizione</b>, quindi scrivila per il corriere, non per noi.
- <b>Altre istruzioni</b>: una nota per il nostro team.

I costi e il totale dell'ordine si aggiornano quando attivi un'opzione.

Questi sono i costi aggiuntivi su questo sito:

{order_charges}

## Pagare

Se il saldo del tuo account copre l'intero ordine, il carrello mostra <b>Effettua l'ordine</b> invece di <b>Continua al checkout</b>. Premilo e l'ordine viene pagato dal tuo saldo. La nota dice <b>Questa è la sua conferma definitiva. Può pagare l'intero importo con il suo saldo attuale.</b>

Altrimenti:

1. Premi <b>Continua al checkout</b>.
2. Il checkout mostra il numero d'ordine. Se hai del saldo, ti dice quanto viene pagato con il saldo, e ti chiede di pagare il resto.
3. In <b>Pagamenti online</b>, inserisci i dati della tua carta e conferma. La tua banca potrebbe chiederti di approvare il pagamento nella sua app o con un codice.
4. Quando il pagamento è completato, la pagina dice <b>Pagamento effettuato. In attesa di conferma...</b> e poi apre l'ordine.

Premi <b>Torna al carrello</b> nella pagina di checkout per cambiare l'ordine prima di pagare.

## Ordini non completati: Carrelli

Un ordine che hai creato ma non hai pagato resta in <b>Carrelli</b> sotto il tuo canale. Il numero accanto a <b>Carrelli</b> nel menu mostra quanti ne hai. Aprine uno per completarlo, oppure premi <b>Elimina</b> sulla sua riga (tooltip <b>Elimina carrello</b>) per rimuoverlo. Un carrello non viene inviato al magazzino finché non è pagato.

## Seguire i tuoi ordini

Apri <b>Ordini</b> sotto il tuo canale. L'elenco mostra <b>Stato</b>, <b>Riferimento</b>, cliente, <b>Data</b>, articoli e totale. Clicca su un ordine per vedere i suoi prodotti, le note di consegna, le spedizioni con i link di tracking e le fatture.

L'icona di stato indica a che punto è l'ordine. Passaci sopra con il mouse per vederne il nome:

- <b>Inviato</b>: abbiamo ricevuto l'ordine.
- <b>In magazzino</b>, <b>Prelievo</b>, <b>Prelevato</b>, <b>In imballaggio</b>, <b>Imballato</b>: il nostro team lo sta preparando.
- <b>In attesa</b>: è in sospeso nel magazzino.
- <b>Finalizzato</b>: pronto a partire.
- <b>Spedito</b>: spedito. Il link di tracking è sull'ordine.
- <b>Annullato</b>: l'ordine è stato annullato.

Le icone in cima a un ordine mostrano le opzioni scelte: una stella per <b>Spedizione Premium</b>, una scatola per <b>Imballaggio extra</b>.

Se non possiamo spedire alcuni articoli, l'ordine mostra <b>Alcuni articoli non vengono spediti</b>. I soldi per quegli articoli vengono rimborsati automaticamente.

La pagina dell'ordine elenca le sue fatture con un pulsante di download. Tutte le tue fatture sono anche sotto <b>Fatture</b> nel menu.

## Quando qualcosa non funziona

- <b>Non vedo Crea ordine nella pagina del cliente.</b> Il pulsante è solo sui clienti di un canale Manual/API. Sui canali connessi, gli ordini arrivano dal tuo negozio.
- <b>Il carrello dice "Non possiamo consegnare in …".</b> Non spediamo in quel paese. Cambia l'indirizzo di consegna, oppure attiva <b>Per il ritiro</b> se organizzi tu il trasporto.
- <b>Il carrello dice che il tuo indirizzo di fatturazione è segnato come vietato.</b> Aggiorna l'indirizzo di fatturazione nel tuo account, oppure chiedici nella chat del nostro sito.
- <b>Continua al checkout è disattivato e mi chiede di caricare un file.</b> Hai scelto un inserto stampato che richiede la tua grafica. Carica il file, oppure rimuovi l'inserto, prima di procedere al checkout.
- <b>Il pagamento con carta è fallito.</b> Il checkout dice <b>Qualcosa è andato storto</b>. Controlla i dati della carta e che la tua banca abbia approvato il pagamento, poi riprova. Puoi anche ricaricare il tuo saldo e pagare con quello.
- <b>Il checkout dice "Pagamento ancora in elaborazione".</b> Non pagare di nuovo. L'ordine viene inviato automaticamente una volta confermato il pagamento.
- <b>Il checkout dice "Ordine già inviato".</b> L'ordine è già pagato. Aprilo sotto <b>Ordini</b>.
- <b>Il mio ordine mostra Non pagato.</b> Il pagamento non ha coperto l'ordine. Ricarica il tuo saldo con <b>Ricarica</b>, apri l'ordine e premi <b>Paga … con saldo</b>. Il pulsante compare quando il tuo saldo copre l'importo dovuto. L'ordine passa quindi al magazzino.
- <b>Devo cambiare o annullare un ordine che ho già pagato.</b> Non c'è un pulsante di annullamento. Chiedici nella chat del nostro sito il prima possibile. Possiamo annullarlo o cambiarlo solo prima che sia spedito. Una volta imballato potrebbe essere troppo tardi.
