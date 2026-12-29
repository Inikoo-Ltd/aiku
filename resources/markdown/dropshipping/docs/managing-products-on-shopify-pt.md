---
title: Gerir produtos no Shopify
summary: Adiciona os nossos produtos ao teu canal Shopify, cria-os na tua loja ou liga-os por SKU a produtos que já vendes, mantém o stock atualizado, desliga-os ou remove-os, e corrige erros de carregamento.
date: 2026-09-25
source_date: 2026-09-25
tags: shopify, produtos, portfólio, associar, sku, carregamento, stock
category: products
series: shopify
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Abre o teu canal Shopify e vai a <b>My Products</b>. Clica em <b>Add products</b>, marca os produtos que queres e adiciona-os. Depois, para cada produto, clica em <b>Create new product</b> para o criares no Shopify, ou liga-o a um produto que já vendes com <b>Match with this product</b>. Um aperto de mão verde significa que o produto está ligado: mantemos o seu stock atualizado e enviamos-te as suas encomendas.
</aside>

## Antes de começares

O teu canal Shopify tem de estar ligado, com a aplicação instalada. Vê [Ligar a tua loja Shopify](/docs/connecting-shopify). Até lá, <b>My Products</b> mostra <b>Click here to install</b> em vez dos teus produtos.

## Adicionar produtos ao teu canal

1. Abre <b>Channels</b> e clica na tua loja Shopify, ou escolhe-a no menu esquerdo.
2. Abre <b>My Products</b>. Também podes clicar em <b>View all</b> na caixa <b>Products</b> do painel do canal.
3. Clica em <b>Add products</b>. Abre-se uma janela: <b>Select products to be added to shop</b>.
4. Escreve na caixa de procura. Usa os botões <b>Product</b>, <b>Department</b>, <b>Sub-department</b> ou <b>Family</b> por baixo para escolheres o que a lista mostra.
5. Marca os produtos que queres e clica em <b>Add</b>. O botão mostra quantos marcaste.
6. A janela fecha-se e os produtos são adicionados à tua lista.

<!-- screenshot: a janela Select products to be added to shop com alguns produtos marcados -->

Os produtos estão agora em <b>My Products</b>. Ainda não estão no Shopify: mostram um aperto de mão vermelho, <b>Not connected</b>.

## Ligar cada produto: criar ou associar

Todos os produtos têm de ser ligados a um produto na tua loja Shopify. Na lista tens duas opções.

**Create new product.** Criamos um produto novo no Shopify com o nosso nome, descrição, fotos, SKU, código de barras, peso e preço. Usa isto para produtos que ainda não vendes. Vê [O que acontece às descrições dos teus produtos](/docs/product-descriptions-after-connecting).

**Match.** Usa isto quando já vendes este produto no Shopify, para não teres um duplicado. Procuramos um produto na tua loja com o mesmo SKU ou código de barras.

- Se encontrámos um, vês a sua foto e nome. Clica em <b>Match with this product</b>.
- Se não for o certo, clica em <b>Choose another product from your shop</b>.
- Se não encontrámos nada, clica em <b>Match it with an existing product in your shop</b>. Abre-se uma janela com os produtos da tua loja. Procura nela, escolhe o produto e clica em <b>Link ... to selected item on your platform</b>.

Quando funciona, o aperto de mão fica verde: <b>Product connected to shopify</b>. Vês o nome e a foto do produto Shopify ao lado.

<!-- screenshot: uma linha de produto com a correspondência sugerida, o botão Match with this product e o botão Create new product -->

Para mudar a ligação mais tarde, clica em <b>Connect with other product</b>.

## Vários produtos de uma vez

Quando alguns produtos não estão ligados, vês <b>You have ... products not synced yet</b> ("Tens ... produtos ainda não sincronizados") acima da lista, com dois botões:

- <b>Upload all as new product</b>: cria todos no Shopify. Uma janela mostra o progresso.
- <b>Match all with default product</b>: liga todos os produtos cujo SKU já está na tua loja Shopify. Os produtos cujo SKU não está na tua loja ficam como estão.

Também podes marcar produtos na lista. Aparecem botões acima dela:

- <b>Create New (...)</b>: cria os produtos marcados no Shopify. Aparece quando pelo menos um produto marcado ainda não está ligado.
- <b>Match (...)</b>: liga os produtos marcados aos teus produtos Shopify com o mesmo SKU.
- <b>Edit Price (...)</b>: muda o preço. Lê primeiro o aviso em [O que acontece às descrições dos teus produtos](/docs/product-descriptions-after-connecting).
- <b>Unlink (...)</b> e <b>Unlink & Delete (...)</b>: vê abaixo.

<b>Sugestão:</b> começa com poucos produtos. Verifica-os no Shopify, depois faz o resto.

## Associar por SKU em vez de criar produtos novos

Se já vendes os nossos produtos no Shopify, dá a cada produto Shopify (ou variante) o mesmo SKU que o nosso código de produto antes de associares. Depois usa <b>Match all with default product</b>. Isto liga os teus anúncios existentes e não cria novos.

Se vendes vários dos nossos produtos como as variantes de um produto Shopify, por exemplo um produto com uma variante por cor, dá a cada variante o SKU do seu produto. Não há nada para ativar: a associação liga cada produto à variante com o seu SKU, e nunca mudamos o preço, o SKU ou o código de barras das tuas variantes. Cada uma dessas variantes só pode ter stock na localização <b>aiku-</b>. Remove-lhe no Shopify todas as outras localizações, mesmo uma que mostre 0, ou a associação é recusada, porque o Shopify poderia enviar as suas encomendas para lá e elas nunca chegariam até nós.

Um produto Shopify com uma só variante não é ligado desta forma: a associação substitui a sua variante pela nossa. Se essa variante tiver opções próprias, como o tamanho, mantemos as opções e os seus valores. Vê [O que acontece às descrições dos teus produtos](/docs/product-descriptions-after-connecting).

## Encontrar produtos na lista

Clica em <b>Filter</b> acima da lista para mostrares só produtos que estão <b>Only For Sale</b>, <b>Not For Sale</b>, <b>Discontinued</b>, <b>Connected to Shopify</b> ou <b>Not Connected</b>.

Cada linha mostra o nosso stock, peso, tamanho, preço e RRP. Um sinal vermelho na linha significa que o produto não está à venda neste momento, ou está descontinuado. Produtos que não estão à venda não podem ser criados nem associados. Remove os produtos descontinuados do teu canal e da tua loja Shopify.

## Stock, pesos e tamanhos

- Stock: enquanto <b>Stock Update</b> está ativo, enviamos o stock de cada produto ligado para o local <b>aiku-</b> no Shopify. Para o mudar, abre o canal e clica em <b>Manage Sales Channel</b>. Aí também podes definir <b>Max Quantity To Advertise</b> e <b>Stock Threshold</b>.
- Pesos e tamanhos: clica em <b>Update all dimensions</b> acima da lista para enviares de novo o peso e o tamanho de todos os teus produtos ao Shopify.

## Desligar ou remover um produto

- <b>Unlink</b> (o ícone de corrente partida num produto ligado): o produto mantém-se na tua lista mas deixa de estar ligado. O seu aperto de mão fica vermelho. Deixamos de atualizar o seu stock no Shopify, por isso o último stock que enviámos mantém-se lá.
- <b>Remove product</b> (o ícone de caveira num produto que não está ligado): remove-o de <b>My Products</b>.
- <b>Unlink & Delete (...)</b>: faz as duas coisas para os produtos marcados.

O próprio produto mantém-se na tua loja Shopify. Se já não o quiseres vender, arquiva-o ou apaga-o no Shopify tu mesmo.

## Quando algo corre mal

Para veres o que aconteceu com cada carregamento, abre a aba <b>Logs</b> em <b>My Products</b>: o ícone de relógio à direita, junto à aba <b>My Products</b>.

**O aperto de mão continua vermelho depois de "Create new product".** Abre a aba <b>Logs</b> e lê a mensagem. As mais comuns estão abaixo.

**O produto está no meu painel Shopify mas não na minha loja online.** Criamos o produto na tua loja, mas o Shopify não o ativa nos teus canais de venda. No Shopify, abre o produto, confirma que <b>Status</b> está em <b>Active</b>, depois em <b>Publishing</b> seleciona <b>Online Store</b> e qualquer outro canal de venda que queiras, e guarda. Para vários produtos, assinala-os na lista de produtos do Shopify e escolhe <b>Make products available</b>.

**Já existe um produto com o mesmo SKU na minha loja.** Não o cries de novo. Usa antes <b>Match with this product</b> ou <b>Match it with an existing product in your shop</b>. Ou muda o SKU do produto no Shopify.

**"No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** ("Não há local Shopify, o serviço de expedição AW não está instalado nesta loja, por isso o stock não pode ser enviado.") A aplicação não está totalmente instalada. Abre o canal e usa <b>Click here to install</b>. Vê [O local de expedição AW no Shopify](/docs/shopify-fulfilment-location).

**"No variant on Shopify matches this sku".** ("Nenhuma variante no Shopify corresponde a este sku.") O produto está ligado, mas já não conseguimos encontrar o seu SKU no Shopify. O SKU foi mudado, ou o produto ou a variante foi apagado no Shopify. Volta a colocar o SKU, ou liga o produto de novo com <b>Connect with other product</b>.

**"None of the variants of this Shopify product has the SKU ..."**. Associaste a um produto Shopify que tem opções, como cores, e nenhuma das suas variantes tem o nosso SKU. Dá à variante o SKU do nosso produto e associa de novo, ou associa a um produto sem opções.

**"Shopify did not accept our variant because this product has options ...".** O Shopify não nos deixou substituir a variante de um produto com opções próprias, como o tamanho. No Shopify, remove as opções do produto e associa de novo. Se o produto tiver várias variantes, dá antes à certa o SKU do nosso produto.

**"This Shopify variant is also stocked at your location ...".** ("Esta variante do Shopify também tem stock na tua localização ...") A variante também tem stock numa das tuas próprias localizações, por isso o Shopify poderia enviar as suas encomendas para lá e nós nunca as receberíamos. Remove essa localização da variante no Shopify, mesmo que mostre 0, e associa de novo.

**"More than one variant of this Shopify product has the sku ...".** ("Mais do que uma variante deste produto Shopify tem o sku ...") Duas variantes têm o mesmo SKU. Dá a cada variante o seu próprio SKU.

**"Throttled".** ("Limitado.") O Shopify pediu-nos para abrandar porque muitas alterações foram enviadas de uma vez. Espera alguns minutos e tenta de novo.

**"Error in API response: HTTP 502" ou "504".** O Shopify não respondeu a tempo. Isto é do lado do Shopify. Tenta de novo mais tarde.

**"Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate".** ("Não foi possível verificar se este produto já está no Shopify, nada foi criado para evitar um duplicado.") Não conseguimos aceder à tua loja nesse momento, por isso não criámos nada. Tenta de novo mais tarde.

**As descrições no Shopify não mudam quando as nossas mudam.** É normal. Vê [O que acontece às descrições dos teus produtos](/docs/product-descriptions-after-connecting).

<aside class="wayfinder"><strong>Onde clicar</strong>
<ul>
<li><b>Adicionar produtos:</b> o teu canal → <b>My Products</b> → <b>Add products</b>.</li>
<li><b>Criar no Shopify:</b> <b>My Products</b> → <b>Create new product</b>, ou marca produtos → <b>Create New (...)</b>.</li>
<li><b>Ligar a um produto que já vendes:</b> <b>My Products</b> → <b>Match with this product</b>, ou <b>Match all with default product</b>.</li>
<li><b>Ver erros de carregamento:</b> <b>My Products</b> → <b>Logs</b>.</li>
<li><b>Definições de stock:</b> o teu canal → <b>Manage Sales Channel</b>.</li>
</ul>
</aside>
