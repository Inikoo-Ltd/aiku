---
title: Cartões e opções de pagamento
summary: Como pagas as encomendas, que métodos de pagamento o checkout oferece, e como guardar um cartão para que as encomendas das tuas lojas ligadas sejam pagas automaticamente.
date: 2026-09-25
source_date: 2026-09-25
tags: pagamento, cartão, cartões guardados, checkout, paypal, apple pay, google pay, pagamento automático
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
O teu saldo é sempre usado primeiro. O que o saldo não cobrir, pagas no checkout em <b>Pagamentos online</b>: cartão, Apple Pay, Google Pay, PayPal e outros métodos, consoante o teu país e dispositivo. As encomendas que chegam das tuas lojas ligadas são pagas sem a tua intervenção: primeiro a partir do teu saldo, depois de um cartão que guardaste em <b>Cartões Guardados</b>. Guarda um cartão, ou mantém o teu saldo carregado, para que estas encomendas não fiquem por pagar.
</aside>

## Duas formas de as encomendas serem pagas

- <b>Encomendas que crias tu próprio</b> (encomendas manuais): pagas no checkout enquanto assistes.
- <b>Encomendas das tuas lojas ligadas</b> (Shopify, WooCommerce, eBay, TikTok e as outras, ou pela API): não está ninguém no checkout, por isso cobramos nós o dinheiro. Usamos primeiro o teu saldo, depois os teus cartões guardados. Consulta [Carregar e pagar com saldo](/docs/topping-up-and-paying-with-balance).

## Pagar no checkout

1. No <b>Painel</b>, em <b>Links rápidos (Atalhos)</b>, prime <b>Criar encomenda manual</b>.
2. Em <b>Selecione o cliente final</b>, escolhe a pessoa para quem estás a enviar, ou prime <b>Crie um novo cliente aqui</b>. Prime <b>Criar encomenda</b>.
3. Adiciona produtos ao cesto, verifica a morada, e prime <b>Continuar para o pagamento</b>. Se o teu saldo cobrir toda a encomenda, o cesto mostra <b>Fazer encomenda</b> em vez disso: prime-o e a encomenda é paga a partir do teu saldo.
4. O checkout mostra o teu <b>Número da encomenda</b> e o resumo. Se tiveres dinheiro no teu saldo, é usado primeiro: vês quanto vai ser pago com o saldo e <b>Por favor, efetue o pagamento restante utilizando o método da sua preferência abaixo:</b>.
5. Em <b>Pagamentos online</b>, escolhe como pagar o resto e segue os passos. O teu banco pode pedir-te para confirmares o pagamento na sua aplicação ou com um código.
6. Depois de pagares, vês <b>Pagamento efetuado. A aguardar a confirmação...</b>. Quando o pagamento for confirmado, a encomenda é enviada para o nosso armazém.

Se o teu saldo cobrir toda a encomenda, não há formulário de pagamento: só vês <b>Fazer encomenda</b>.

<!-- captura de ecrã: a página de checkout com o resumo da encomenda e o formulário Online payments a mostrar cartão, Apple Pay e PayPal -->

## Que métodos de pagamento podes usar

O formulário <b>Pagamentos online</b> mostra os métodos que funcionam para o teu país, moeda e dispositivo. Os clientes usam:

- Cartões de débito e crédito
- Apple Pay (em dispositivos Apple) e Google Pay
- PayPal
- Klarna
- Nalguns países europeus: iDEAL, Przelewy24 e Bancontact

Se não vires um método que esperavas, não está disponível para o teu país, moeda ou dispositivo. A transferência bancária e o pagamento na entrega não são oferecidos no checkout de dropshipping.

## Guardar um cartão para pagamentos automáticos

Os cartões guardados são usados para pagar encomendas das tuas lojas ligadas quando o teu saldo não é suficiente.

O item <b>Cartões Guardados</b> aparece no menu esquerdo assim que ligares uma loja, criares um token de API ou guardares um cartão. Um pequeno ponto no item significa que ainda não tens nenhum cartão guardado.

Para guardar um cartão:

1. Prime <b>Cartões Guardados</b> no menu esquerdo. A página chama-se <b>Painel do cartão de crédito</b>.
2. Prime <b>Guardar cartão de crédito</b> no topo (ou <b>Adicionar cartão de crédito</b> por cima da tua lista de cartões).
3. Introduz os dados do teu cartão. O teu banco vai pedir-te para confirmares. Isto é necessário para podermos cobrar o cartão mais tarde sem a tua presença.
4. O cartão aparece na lista, que mostra o seu <b>Tipo de cartão</b>, o estado <b>Expirado</b>, os <b>Últimos 4 dígitos</b> e a <b>Data de adição</b>.

Só podem ser guardados cartões aqui. O Apple Pay, o Google Pay e o PayPal não podem ser guardados para pagamentos automáticos.

<!-- captura de ecrã: o Credit Card Dashboard com um cartão guardado marcado como predefinido e os botões Set as default e Unlink -->

## Mais do que um cartão

- O cartão predefinido tem um visto verde. Prime <b>Definir como predefinido</b> noutro cartão para o usar primeiro.
- Quando precisamos de pagar uma encomenda, tentamos primeiro o cartão predefinido, depois os teus outros cartões, um a um, até um funcionar.
- Para remover um cartão, prime <b>Desvincular</b> e confirma.

Verifica a data de validade dos teus cartões. Quando um cartão expira, guarda o novo e desliga o antigo.

## Quando algo corre mal

- <b>Ocorreu um erro</b> / <b>Falha na comunicação com o serviço de pagamento.</b>: o pagamento não começou. Atualiza a página do checkout e tenta de novo, ou escolhe outro método.
- <b>Pagamento ainda em processamento</b> / <b>A sua encomenda será submetida automaticamente assim que o pagamento for confirmado.</b>: o teu banco ainda não confirmou. Não pagues outra vez. Verifica a encomenda dentro de alguns minutos.
- <b>Encomenda já submetida</b> / <b>Esta encomenda já foi submetida e não pode ser paga novamente.</b>: a encomenda já está paga. És levado para a página da encomenda.
- <b>Os pagamentos online estão temporariamente indisponíveis</b>: o serviço de pagamento não está a responder. Tenta mais tarde, ou carrega o teu saldo e paga com ele.
- <b>Ficheiro do encarte em falta</b>: um encarte na tua encomenda não tem ficheiro. Volta ao cesto e carrega o ficheiro antes do checkout.
- <b>Não podemos entregar no país …</b> ou <b>A sua morada de faturação atual (…) não é permitida</b>: não podemos cobrar o pagamento para esta morada. Muda a morada, ou pergunta-nos no chat do nosso site.
- Uma encomenda da tua loja mostra <b>Não pago</b> e recebeste um email a dizer que está suspensa: o teu saldo não foi suficiente e nenhum cartão guardado funcionou. Carrega o teu saldo e prime <b>Pagar … com saldo</b> na encomenda. Consulta [Carregar e pagar com saldo](/docs/topping-up-and-paying-with-balance).
- O teu cartão foi recusado num pagamento automático: o teu banco recusou a cobrança. Verifica-o em <b>Cartões Guardados</b> — pode estar recusado ou expirado — depois carrega o teu saldo e paga com ele, ou guarda outro cartão e define-o como predefinido.
