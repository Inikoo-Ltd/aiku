---
title: O canal Manual/API
summary: Cria um canal Manual/API para vender a partir do teu próprio site, marketplace ou aplicação, coloca encomendas à mão ou envia-as para nós através da nossa API.
date: 2027-01-02
source_date: 2027-01-02
tags: manual, api, canal de vendas, site próprio, token da api, integração
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
---

<aside class="tldr">
Usa um canal <b>Manual/API</b> quando a tua loja não está numa das plataformas a que nos ligamos, ou quando queres escrever encomendas tu mesmo. Vai a <b>Canais</b>, clica em <b>Adicionar canal de vendas</b>, depois em <b>Criar</b> no cartão <b>Manual/API</b> e dá-lhe um nome. Depois adicionas produtos a <b>Os meus produtos</b>, adicionas os teus compradores como <b>Clientes</b> e crias encomendas para eles, à mão ou através da API.
</aside>

## Quando usar um canal Manual/API

Um canal Manual/API não está ligado a nenhuma loja. Nada é carregado para um site e nenhuma encomenda chega sozinha. Usa-o quando:

- Vendes no teu próprio site, num marketplace a que não nos ligamos, nas redes sociais ou por telefone, e queres enviar-nos cada encomenda tu mesmo.
- Tens o teu próprio sistema ou programador e queres enviar-nos encomendas através da nossa API.

Se a tua loja está numa plataforma mostrada na página <b>Adicionar canal de vendas</b>, como Shopify, WooCommerce, eBay ou TikTok Shop, liga essa plataforma em vez disso. Depois os produtos são carregados por ti e as encomendas chegam sozinhas.

Podes ter mais do que um canal Manual/API, por exemplo um por site.

## Criar o canal

1. Abre <b>Canais</b> no menu. Vês a lista dos teus <b>Canais de Vendas</b>.
2. Clica em <b>Adicionar canal de vendas</b>. A página mostra <b>Selecione o canal que deseja criar</b>.
3. No cartão <b>Manual/API</b> clica em <b>Criar</b>.
4. Abre-se uma janela <b>Criar plataforma manual</b>. Escreve um nome para o canal, por exemplo o nome do teu site. O nome pode ter até 28 caracteres.
5. Clica em <b>Criar</b>.

<!-- screenshot: a página Add Sales Channel com o cartão Manual/API e o seu botão Create, e a janela Create platform manual -->

Vês a mensagem <b>A sua loja manual foi criada.</b> e a página do canal abre-se.

Cada um dos teus canais precisa do seu próprio nome. Se o nome já for usado por outro dos teus canais, a janela mostra um erro. Escolhe um nome diferente.

## A página do teu canal

A página do canal tem o nome do teu canal como título e o cabeçalho <b>Gestão de encomendas manuais/API</b>. Mostra três caixas, cada uma com uma ligação <b>Ver tudo</b>:

- <b>Encomendas</b>: as encomendas que colocaste neste canal.
- <b>Clientes</b>: as pessoas a quem envias encomendas.
- <b>Produtos</b>: os produtos na tua lista <b>Os meus produtos</b>.

No menu, por baixo do nome do canal, encontras:

- <b>Carrinhos</b>: encomendas que começaste e ainda não pagaste.
- <b>Os meus produtos</b>: os produtos que vendes neste canal. Vê [Gerir produtos no canal Manual/API](/docs/managing-products-on-the-manual-channel).
- <b>Clientes</b>: os teus compradores. Vê [Gerir clientes](/docs/managing-clients).
- <b>Encomendas</b>: as tuas encomendas colocadas. Vê [Colocar encomendas manualmente](/docs/placing-orders-manually).
- <b>API</b>: tokens e documentação para ligares o teu próprio sistema. O botão <b>API</b> no topo da página do canal, ao lado de <b>Editar</b>, abre a mesma página. Quando a janela é estreita ou o chat está aberto ao lado da página, o menu pode mostrar só ícones, sem os nomes: usa o botão ou procura o ícone da ficha elétrica.

A forma habitual de trabalhar é:

1. Adiciona os produtos que vendes a <b>Os meus produtos</b> com <b>Adicionar produtos</b>. Isto é necessário para a API. Para encomendas que escreves tu mesmo é opcional: o cesto deixa-te escolher qualquer produto que vendemos.
2. Quando recebes uma encomenda, abre <b>Clientes</b>, encontra o teu comprador ou adiciona-o.
3. Na página do cliente clica em <b>Criar encomenda</b>, adiciona os produtos e quantidades e paga.

## Mudar o nome ou fechar o canal

Para renomeares o canal, clica em <b>Editar</b> na página do canal e muda <b>Nome da loja</b>.

Para fechares um canal, vai a <b>Canais</b> e clica no botão de fechar na coluna <b>Ação</b> (dica <b>Fechar canal</b>). A janela <b>Fechar este canal?</b> explica o que significa fechar; escreve o nome do canal e clica em <b>Fechar canal</b>. Um canal fechado sai do menu. As tuas encomendas e faturas anteriores mantêm-se.

## Ligar o teu próprio sistema com a API

A API deixa o teu site ou aplicação fazer sozinho o que fazes nas páginas do canal: ler o nosso catálogo de produtos com preços em tempo real, adicionar produtos a <b>Os meus produtos</b>, criar e mudar clientes, criar encomendas, adicionar-lhes produtos, submetê-las e acompanhá-las. Também podes descarregar a tua lista <b>Os meus produtos</b> como um feed CSV ou JSON para carregar produtos para o teu próprio site. Os dois feeds dão também os dados de segurança de cada produto: pessoa responsável na UE, fabricante, avisos, modo de utilização e ligações para os documentos de segurança. Vê [Exportar dados e imagens de produtos](/docs/exporting-product-data).

Abre <b>API</b> no teu canal. A página tem estas abas:

- <b>Visão geral</b>: como ligar, o endereço base da API e o botão <b>Documentação da API</b>. A documentação lista todos os endpoints com exemplos.
- <b>Tokens de API</b>: os tokens deste canal.
- <b>Chamadas à API</b>: os pedidos que o teu sistema fez.
- <b>Histórico</b>: alterações feitas na tua conta.

Começa pelos clientes: cada encomenda da API pertence a um cliente, por isso o teu sistema cria primeiro o cliente. [Criar clientes com a API](/docs/creating-clients-with-the-api) tem um exemplo completo de pedido e resposta, todos os campos e o que significa cada erro.

### Obter um token

1. Clica em <b>Gerar token da API</b>.
2. Se o token for só para ler dados, marca <b>Só de leitura (não pode criar, alterar nem submeter encomendas)</b>.
3. Clica em <b>Clique para gerar</b>.
4. Copia o token com o ícone de copiar e guarda-o em local seguro. A janela diz <b>Guarde este token num lugar seguro, não poderá voltar a vê-lo.</b> O rótulo curto na lista de tokens é só um nome, não o token.

Envia o token com cada pedido no cabeçalho <b>Authorization: Bearer</b> seguido do teu token. Cada token pertence a um canal: os produtos, clientes e encomendas que o teu sistema criar vão para esse canal. Para deixares um token de funcionar, apaga-o na aba <b>Tokens de API</b>.

<!-- screenshot: a aba Overview da página API com os botões API documentation e Generate API token -->

### Testa primeiro em staging

A aba <b>Visão geral</b> também tem <b>Abrir espelho de staging</b>. O staging é uma cópia separada do site onde podes testar sem encomendas nem pagamentos reais. Faz login com o mesmo e-mail e palavra-passe. O staging é reposto regularmente com uma cópia nova, o que apaga o que aí criaste. Os tokens do site real não funcionam no staging: gera um token separado no staging, e um novo depois de cada reposição. O endereço base do staging aparece na aba <b>Visão geral</b>.

### Como as encomendas da API são pagas

Quando o teu sistema submete uma encomenda, pagamo-la primeiro a partir do saldo da tua conta, depois dos teus cartões guardados. Adiciona um cartão antes de começares. Assim que tiveres um token, o menu mostra <b>Cartões Guardados</b>. Enquanto nenhum cartão estiver guardado, a página API mostra <b>Ainda não tem nenhum cartão guardado.</b> com um botão <b>Adicionar cartão</b>.

Se nem o teu saldo nem os teus cartões cobrirem a encomenda, a encomenda fica marcada <b>Não pago</b> e não vai para o armazém. Adiciona dinheiro ao teu saldo com <b>Carregar saldo</b>, abre a encomenda e clica em <b>Pagar … com saldo</b>. O botão aparece quando o teu saldo cobre o valor em falta.

## Quando algo corre mal

- <b>O nome já está em uso quando crio o canal.</b> Outro dos teus canais abertos tem esse nome. Escreve um nome diferente. O nome de um canal fechado pode ser usado de novo.
- <b>As minhas encomendas não estão a chegar sozinhas.</b> Um canal Manual/API nunca recolhe encomendas de um site. Cria-as na página do cliente, ou envia-as do teu sistema através da API. Se vendes numa plataforma mostrada na página <b>Adicionar canal de vendas</b>, liga essa plataforma como o seu próprio canal.
- <b>Os meus produtos não estão no meu site.</b> Não carregamos nada a partir de um canal Manual/API. Carrega-os para o teu site tu mesmo, com a descarga CSV em <b>Os meus produtos</b> ou através da API.
- <b>Perdi o meu token da API.</b> Não pode voltar a ser mostrado. Gera um token novo, coloca-o no teu sistema e apaga o antigo.
- <b>A API recusa criar um cliente.</b> Envia a morada dentro de um objeto <b>address</b>, com o país como código ISO em <b>country_code</b>, por exemplo <b>GB</b>. Vê [Criar clientes com a API](/docs/creating-clients-with-the-api).
- <b>A API responde que não posso criar ou mudar encomendas.</b> O token é só de leitura. Gera um token sem <b>Só de leitura</b> marcado.
- <b>A API recusa os meus pedidos durante um pouco.</b> Cada token pode fazer até 120 pedidos por minuto. Abranda o teu sistema e tenta de novo passado um minuto.
- <b>A API diz "This order has no products yet".</b> ("Esta encomenda ainda não tem produtos.") Adiciona pelo menos um produto à encomenda antes de a submeteres.
- <b>A API diz "Unable to find related portfolio item".</b> ("Não foi possível encontrar o artigo de portefólio relacionado.") Através da API adicionas um produto a uma encomenda pelo seu artigo em <b>Os meus produtos</b>, não pelo próprio produto. Adiciona primeiro o produto a <b>Os meus produtos</b> e usa o id desse artigo.
- <b>A API diz que já existe outra transação com o mesmo produto.</b> O produto já está na encomenda. Muda a quantidade dessa linha em vez de o adicionares outra vez.
- <b>A API diz que a encomenda "is already in the 'submitted' state and cannot be updated".</b> ("já está no estado 'submitted' e não pode ser atualizada.") As encomendas submetidas não podem ser mudadas nem apagadas através da API. Pergunta-nos no chat do nosso site se a encomenda tiver de mudar.
- <b>A minha encomenda da API mostra Não pago.</b> O teu saldo e os cartões guardados não a cobriram. Recarrega o teu saldo, abre a encomenda e clica em <b>Pagar … com saldo</b>, e verifica que o teu cartão guardado ainda é válido.
