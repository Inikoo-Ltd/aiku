---
title: Países para onde não entregamos
summary: O que significa a mensagem "We cannot deliver to" num cesto ou numa encomenda, e como corrigir checkouts do Shopify que recusam enviar os nossos produtos para um país.
date: 2026-10-28
source_date: 2026-10-28
tags: entrega, países, envio, shopify, perfil de envio, morada proibida
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Cada um dos nossos sites tem uma lista de países para onde não entrega. Quando a morada de entrega de uma encomenda está num deles, vês <b>Não podemos entregar no país ...</b>, não consegues pagar, e a encomenda não segue para o armazém. Uma encomenda do Shopify para um destes países é recusada no Shopify e fica na tua loja. Muda a morada enquanto a encomenda ainda é um cesto, ou pergunta-nos no chat do nosso site. Um problema diferente é um checkout do Shopify que não envia os nossos produtos para um país: isso é uma definição de envio na tua loja Shopify.
</aside>

## "Não podemos entregar no país ..." no teu cesto ou encomenda

Se a morada de entrega estiver num país para onde o site não entrega, vês isto a vermelho:

<b>Não podemos entregar no país (país). Atualize a morada ou contacte o suporte.</b>

O que acontece então:

- Num cesto, os botões <b>Continuar para o pagamento</b> e <b>Fazer encomenda</b> ficam escondidos.
- **Shopify**: recusamos o pedido de fulfilment no Shopify com a mensagem <b>Não fazemos entregas para (país).</b> A encomenda fica na tua loja Shopify, por isso és tu que decides o que dizer ao teu comprador. Aqui aparece com o estado <b>Cancelado</b> e o mesmo motivo.
- **Outras lojas** (WooCommerce, eBay, Wix, TikTok Shop e as restantes): a encomenda não é paga e fica <b>Submetido</b>, com <b>Em espera: Não fazemos entregas para (país).</b> nas notas. Não é enviada ao armazém, e enviamos-te um e-mail a avisar que está em espera.
- Na página da encomenda, a caixa amarela a pedir-te para carregares o saldo e o botão <b>Pagar ... com saldo</b> ficam escondidos, porque a encomenda não pode ser enviada. A encomenda continua a mostrar <b>Não pago</b>.

O que fazer:

- **Cesto (canal Manual/API)**: clica em <b>Editar</b> junto à morada de entrega e altera-a, se a morada estava errada.
- **Encomenda do Shopify**: se a morada estava errada, corrige-a no Shopify e pede o fulfilment de novo. O novo pedido substitui aqui a encomenda cancelada.
- **Encomenda de outra loja**: não podes alterar a morada na encomenda. Avisa o teu comprador e cancela a encomenda na tua loja, ou pergunta-nos no chat do nosso site com a referência da encomenda.

Alguns países são bloqueados só em parte, por código postal. Mostra-se a mesma mensagem.

A lista é diferente em cada site. Este site não entrega nestes países:

{blocked_delivery_countries}

## "A sua morada de faturação atual não é permitida"

Esta mensagem é sobre a tua própria morada de faturação, não a do teu comprador. Atualiza a morada na tua conta, ou pergunta-nos no chat do nosso site.

## Shopify: "unable to deliver" no checkout da tua loja

Isto acontece na tua loja Shopify, antes de a encomenda chegar até nós. O Shopify bloqueia o checkout quando não tem uma tarifa de envio da localização do produto até ao país do comprador. Produtos feitos por ti podem continuar a funcionar, porque usam uma localização diferente.

Os nossos produtos estão em stock no Shopify na nossa localização de fulfilment. O seu nome é <b>aiku-</b> seguido do código do site, depois o código do teu canal entre parêntesis, por exemplo <b>aiku-awd (my-store)</b>. Consulta [A localização de fulfilment da AW no Shopify](/docs/shopify-fulfilment-location). Verifica estas definições no teu admin do Shopify:

1. **Locations** (Settings → Locations): a nossa localização tem de estar ativa. Remove localizações de dropshipping antigas ou duplicadas que já não uses.
2. **Shipping profile** (Settings → Shipping and delivery): abre o perfil que tem os nossos produtos e verifica se a nossa localização está lá.
3. **Zones and rates**: nesse perfil, o país do comprador tem de estar numa zona de envio, e a zona precisa de pelo menos uma tarifa (paga ou grátis).
4. **Product**: abre o produto que falha e verifica que perfil de envio usa. Move-o para o perfil do passo 2 se for preciso.

<!-- captura de ecrã: perfil de envio do Shopify com a localização aiku- e uma zona que contém o país do comprador -->

Se os quatro pontos estiverem corretos e o checkout continuar a falhar, contacta o suporte do Shopify. As zonas e tarifas de envio são definidas na tua loja, por isso não as podemos alterar por ti.

Mesmo quando o Shopify permite o checkout, só conseguimos enviar a encomenda se o país não estiver na nossa lista acima.

## Quando algo corre mal

**A minha encomenda está como Submetido há dias e não há botão de pagar.** Abre a encomenda. Se vires <b>Não podemos entregar no país ...</b>, o país está bloqueado. Pergunta-nos no chat do nosso site com a referência da encomenda.

**O comprador deu um país errado por engano.** No Shopify, corrige a morada e pede o fulfilment de novo. Noutras lojas, pergunta-nos no chat do nosso site com a referência da encomenda e a morada correta.
