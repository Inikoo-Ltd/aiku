---
title: Exportar dados e imagens de produtos
summary: Descarrega os produtos de um canal como um ficheiro CSV, escolhe as tuas próprias colunas e filtros, e descarrega todas as fotos de produtos como um único ficheiro zip.
date: 2027-01-02
source_date: 2027-01-02
tags: produtos, exportar, csv, imagens, download, feed de dados
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
Em <b>Os meus produtos</b> de um canal há três botões de download: <b>CSV</b> dá os dados completos de todos os produtos da lista, <b>⋮</b> deixa-te escolher as colunas e filtros para um CSV mais pequeno, e <b>Imagens</b> junta todas as fotos num único ficheiro zip. Também podes descarregar um produto, família, departamento ou coleção a partir da sua página no <b>Catálogo</b>.
</aside>

## Onde estão os botões

1. Abre <b>Canais</b> no menu, clica no teu canal e abre <b>Os meus produtos</b>.
2. No canto superior direito vês um grupo de botões: <b>CSV</b>, <b>⋮</b> e <b>Imagens</b>.

Os botões só aparecem quando o canal tem produtos e não está fechado, e não na aba <b>Os meus pacotes</b>. Os ficheiros contêm só os produtos deste canal. Para exportar outro canal, abre o seu <b>Os meus produtos</b>.

<!-- screenshot: o grupo de botões CSV / ⋮ / Images no topo de My Products -->

## Dados completos do produto (CSV)

Clica em <b>CSV</b>. O ficheiro é descarregado de imediato. Abre-o no Excel, Google Sheets ou noutro programa de folha de cálculo. Cada linha é um produto, cada coluna um detalhe.

As colunas são:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> ou <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (a tua própria referência para o produto, se definiste uma).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (número de cosméticos da UE, quando o produto tem um).
- <b>Price</b>: o teu preço por uma embalagem exterior (o pack que encomendas). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: o nome do produto.
- <b>Unit RRP</b>: preço de venda recomendado por unidade.
- <b>Unit net weight</b> e <b>Package weight (shipping)</b>, em quilogramas. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> e <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: um nível de stock, não um número: <b>Normal</b>, <b>Low</b> (menos de 20), <b>VeryLow</b> (menos de 5), <b>OutofStock</b>, <b>Discontinuing</b> ou <b>Discontinued</b>.
- <b>Images</b>: ligações para as fotos em tamanho completo, separadas por vírgulas.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: quando cada parte mudou pela última vez.
- <b>Available Quantity</b>: a quantidade deste produto que podemos enviar agora, contada nas embalagens que encomendas (não nas unidades soltas dentro de uma embalagem). Os produtos que fabricamos ou encomendamos a pedido mostram sempre 250. É 0 quando o produto não está à venda.
- <b>For sale</b>: <b>Yes</b> ou <b>No</b>.
- <b>EU responsible person</b>: nome, morada e e-mail da empresa que responde pelo produto na UE.
- <b>Manufacturer</b>: quem fabricou o produto. Está vazia quando não temos esse dado.
- <b>Warnings</b> e <b>How to use</b>: os textos de segurança que temos do produto. Alguns estão escritos numa língua diferente da língua da loja.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: ligações para os documentos publicados do produto. Se houver várias ligações, estão separadas por vírgulas, a mais recente primeiro.

Os conjuntos (bundles) ficam de fora. Para os incluir, abre <b>⋮</b> e marca <b>Incluir pacotes</b> primeiro.

## As tuas próprias colunas e filtros

Clica em <b>⋮</b> (<b>Outras opções de exportação</b>). Abre-se um painel:

- <b>Pacotes</b>: marca <b>Incluir pacotes</b> para adicionares os teus conjuntos. Está desligado por predefinição e aplica-se aos dois downloads em CSV.
- <b>Colunas para exportar</b>: marca as colunas que queres. <b>Selecionar tudo</b> e <b>Desmarcar tudo</b> estão no topo. As colunas são os códigos e nomes de produto, departamento, subdepartamento e família, código de barras, materiais, dimensões, pesos, códigos de origem e aduaneiros, <b>Stock</b> (um número), <b>Estado</b> (<b>Em stock</b> ou <b>Fora de stock</b>), <b>À venda</b> e <b>Dados atualizados</b>. As últimas colunas são os dados de segurança do CSV completo: pessoa responsável, fabricante, avisos, modo de utilização e ligações para os documentos.
- <b>Estado do produto</b>: <b>Ativo</b>, <b>Em descontinuação</b>, <b>Descontinuado</b>. Só <b>Ativo</b> está marcado no início.
- <b>Estado de venda do produto</b>: <b>Excluir os produtos que não estão à venda</b>, <b>Excluir os produtos esgotados</b>, <b>Apenas produtos que não estão à venda</b>.

Clica em <b>Exportar propriedades alargadas</b>. O ficheiro abre num novo separador e é descarregado. Este ficheiro não tem preços, descrições nem ligações de imagens: usa o <b>CSV</b> completo para isso.

<!-- screenshot: o painel Export Options com Columns to Export, Product State e Product Sale Status -->

## Todas as fotos de produtos (zip)

1. Clica em <b>Imagens</b>. Uma janela diz <b>Your download images request is being processed.</b> Reunimos as fotos de todos os produtos da lista.
2. Quando estiver pronto, a janela diz <b>As suas imagens estão prontas para transferir.</b> Clica em <b>Transferir</b> e guarda o ficheiro zip.
3. O botão passa a dizer <b>Transferir imagens</b>. Passa o rato sobre ele para veres quanto tempo a ligação ainda funciona. A ligação expira um dia depois de ser criada.

Cada foto tem o nome do código do produto e um número, por exemplo <b>abc-01__12345.jpg</b>, para saberes a que produto pertence.

Sempre que produtos do canal são adicionados ou alterados, o zip antigo é eliminado. Clica em <b>Imagens</b> outra vez para criares um novo.

Não há vídeos de produtos neste download.

## Um produto, família ou coleção

Em <b>Catálogo</b>, abre um produto, família, subdepartamento, departamento ou coleção. No canto superior direito:

- <b>CSV</b> descarrega os seus produtos com as mesmas colunas do CSV completo.
- Nas páginas de produto, família e coleção, clica em <b>⋮</b> e escolhe <b>Imagens</b> em <b>Selecione outro tipo de ficheiro para transferir</b> para descarregar as suas fotos como um ficheiro zip.

Nas páginas de catálogo do nosso site, cada família e produto na lista tem dois ícones de download: <b>Transferir produtos (csv)</b> e <b>Transferir imagens (zip)</b>.

## Quando algo corre mal

- **Não vejo os botões CSV e Images.** O canal ainda não tem produtos, o canal está fechado, ou estás na aba <b>Os meus pacotes</b>. Adiciona produtos primeiro, ou volta à aba <b>Os meus produtos</b>.
- **O CSV tem menos produtos do que Os meus produtos.** O <b>CSV</b> completo deixa de fora os conjuntos. O ficheiro <b>Exportar propriedades alargadas</b> também usa os filtros <b>Estado do produto</b> e <b>Estado de venda do produto</b>: marca todos os estados para obteres tudo.
- **"Selecione pelo menos uma coluna".** Marca pelo menos uma coluna em <b>Colunas para exportar</b>.
- **A ligação das imagens diz Expired ou não abre.** Clica em <b>Imagens</b> outra vez para criares um novo zip.
- **O zip só tem um ficheiro chamado error.txt.** Nenhum dos produtos da lista tem foto. Confirma que o canal tem produtos.
- **Manufacturer, Warnings ou uma coluna de documentos está vazia.** Não temos esse dado do produto. Nem todos os produtos precisam de todos os documentos. Um conjunto formado por vários produtos não tem ligações para documentos: vê cada produto que o compõe.
- **O Excel mostra letras estranhas.** Abre o ficheiro com <b>Data → From Text/CSV</b> e escolhe UTF-8, ou abre-o no Google Sheets.
- **"O feed de dados para ... ainda não está disponível; tente novamente mais tarde."** O ficheiro dessa família ou departamento ainda está a ser criado. Tenta de novo dentro de alguns minutos.
