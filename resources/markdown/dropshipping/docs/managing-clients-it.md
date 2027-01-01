---
title: Gestire i clienti
summary: Aggiungi come clienti gli acquirenti a cui spedisci, in un canale Manual/API, uno alla volta o da un foglio di calcolo, e modificali o disattivali più avanti.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, clients, customers, delivery address, import
category: orders
series: manual
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Un cliente è la persona a cui vendi: inviamo il pacco all'indirizzo del cliente. In un canale Manual/API, apri <b>Clienti finali</b> e premi <b>Crea cliente finale</b> per aggiungerne uno, oppure <b>Carica file</b> per aggiungerne molti da un foglio di calcolo. Ogni ordine in un canale Manual/API viene creato dalla pagina di un cliente.
</aside>

## Dove si trovano i clienti

I clienti appartengono a un canale. Apri il tuo canale Manual/API nel menu e poi <b>Clienti finali</b>, oppure premi <b>Visualizza tutto</b> sul riquadro <b>Clienti finali</b> della pagina del canale.

L'elenco mostra <b>Nome</b>, <b>E-mail</b>, <b>telefono</b>, <b>ubicazione</b> e <b>Da</b> (da quando li hai aggiunti). Ha due schede:

- <b>Attivo</b>: i tuoi clienti attuali.
- <b>Inattivo</b>: i clienti che hai disattivato.

Solo i canali Manual/API hanno una pagina <b>Clienti finali</b>. Nei canali collegati, i dati dell'acquirente arrivano con ogni ordine dal tuo negozio.

## Aggiungere un cliente

1. Nella pagina <b>Clienti finali</b> premi <b>Crea cliente finale</b>.
2. Si apre il modulo <b>Nuovo cliente finale</b>. Compila:
   - <b>Azienda</b>: se il tuo acquirente è un'azienda.
   - <b>Contatto di riferimento</b>: il nome per l'etichetta di spedizione.
   - <b>E-mail</b>
   - <b>telefono</b>: almeno 6 caratteri, se lo compili.
   - <b>Indirizzo</b>: l'indirizzo di consegna. Il paese parte con il paese del nostro negozio. Cambialo se il tuo acquirente vive altrove.
3. Premi <b>Salva</b>.

<!-- screenshot: il modulo New client con Company, Contact name, Email, phone e Address -->

Si apre la pagina del cliente. Da qui puoi premere <b>Crea ordine</b>. Vedi [Creare ordini manualmente](/docs/placing-orders-manually).

L'indirizzo deve essere completo per il paese scelto. Il modulo indica cosa manca, ad esempio <b>L'indirizzo è obbligatorio</b>, <b>La città è obbligatoria</b>, <b>Il codice postale è obbligatorio</b> o <b>La provincia è obbligatoria</b>. Alcuni paesi non hanno codice postale o città, e in quel caso il modulo non li richiede.

## Aggiungere molti clienti da un foglio di calcolo

1. Nella pagina <b>Clienti finali</b> premi <b>Carica file</b>.
2. Nella finestra <b>Importi i Suoi clienti finali</b>, scarica il modello.
3. Compila un cliente per riga, con queste colonne: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Ogni colonna tranne address_line_2 deve essere compilata, e l'email deve essere un indirizzo email valido.
4. Per country_code usa il codice paese di due lettere, ad esempio GB, ES, DE o FR.
5. Carica il file.

## Modificare un cliente

Apri il cliente e premi <b>Modifica</b>. La pagina <b>Modifica cliente finale</b> ti permette di cambiare <b>Azienda</b>, <b>Contatto di riferimento</b>, <b>E-mail</b>, <b>telefono</b> e <b>Indirizzo di consegna</b>.

Un nuovo indirizzo viene usato per i nuovi ordini. Per un ordine ancora nel carrello, puoi anche cambiare l'indirizzo di consegna nella pagina del carrello con <b>Modifica</b> sotto l'indirizzo.

## Disattivare un cliente

Nella pagina <b>Modifica cliente finale</b>, disattiva <b>stato</b>. Il cliente si sposta nella scheda <b>Inattivo</b>. I suoi ordini passati restano. Riattiva <b>stato</b> per usarli di nuovo.

## Clienti tramite l'API

Il tuo sistema può elencare, creare, modificare e disattivare i clienti tramite l'API, e creare ordini per loro. Vedi [Il canale Manual/API](/docs/manual-and-api-channel).

## Quando qualcosa non funziona

- <b>Non trovo Create Customer Client.</b> Il pulsante è presente solo nei canali Manual/API, e solo mentre il canale è aperto. Gli altri canali non hanno una pagina <b>Clienti finali</b>.
- <b>Il modulo dice che città, codice postale o provincia sono obbligatori.</b> L'indirizzo non è completo per quel paese. Compila il campo indicato. Controlla che il paese sia corretto.
- <b>Il modulo dice che l'email non è valida.</b> Controlla che non ci siano spazi e che non manchi una @ o un punto. Puoi anche lasciare l'email vuota.
- <b>Il mio cliente non è nell'elenco.</b> Guarda nella scheda <b>Inattivo</b>. Controlla anche di essere nel canale giusto: i clienti di un canale non compaiono in un altro.
- <b>Il caricamento del mio foglio di calcolo è fallito per alcune righe.</b> Controlla che ogni colonna obbligatoria sia compilata (solo address_line_2 può essere vuota), che l'email sia valida, che country_code sia un codice di due lettere e che l'indirizzo abbia i campi richiesti dal paese.
