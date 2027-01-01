---
title: Gerir clientes
summary: Adiciona os compradores para quem envias como clientes de um canal Manual/API, um a um ou a partir de uma folha de cálculo, e edita-os ou desativa-os mais tarde.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, clientes, endereço de entrega, importar
category: orders
series: manual
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Um cliente é a pessoa a quem vendes: enviamos a encomenda para o endereço do cliente. Num canal Manual/API, abre <b>Clientes</b> e clica em <b>Criar cliente final</b> para adicionar um, ou <b>Carregar ficheiro</b> para adicionar vários a partir de uma folha de cálculo. Toda encomenda num canal Manual/API é criada a partir de uma página de cliente.
</aside>

## Onde vivem os clientes

Os clientes pertencem a um canal. Abre o teu canal Manual/API no menu e depois <b>Clientes</b>, ou clica em <b>Ver tudo</b> na caixa <b>Clientes</b> da página do canal.

A lista mostra <b>Nome</b>, <b>E-mail</b>, <b>telefone</b>, <b>localização</b> e <b>desde</b> (quando os adicionaste). Tem duas abas:

- <b>Ativo</b>: os teus clientes atuais.
- <b>Inativo</b>: clientes que desativaste.

Só os canais Manual/API têm uma página <b>Clientes</b>. Nos canais ligados, os dados do comprador chegam com cada encomenda da tua loja.

## Adicionar um cliente

1. Na página <b>Clientes</b> clica em <b>Criar cliente final</b>.
2. Abre-se o formulário <b>Novo cliente</b>. Preenche:
   - <b>Empresa</b>: se o teu comprador for uma empresa.
   - <b>Nome do contacto</b>: o nome para a etiqueta de envio.
   - <b>E-mail</b>
   - <b>telefone</b>: pelo menos 6 caracteres se o preencheres.
   - <b>Endereço</b>: o endereço de entrega. O país começa por ser o país da nossa loja. Muda-o se o teu comprador viver noutro sítio.
3. Clica em <b>Guardar</b>.

<!-- screenshot: o formulário New client com Company, Contact name, Email, phone e Address -->

Abre-se a página do cliente. A partir daqui podes clicar em <b>Criar encomenda</b>. Vê [Colocar encomendas manualmente](/docs/placing-orders-manually).

O endereço tem de estar completo para o país que escolheres. O formulário diz-te o que falta, por exemplo <b>A morada é obrigatória</b>, <b>A localidade é obrigatória</b>, <b>O código postal é obrigatório</b> ou <b>A província é obrigatória</b>. Alguns países não têm código postal nem localidade, e nesse caso o formulário não os pede.

## Adicionar vários clientes a partir de uma folha de cálculo

1. Na página <b>Clientes</b> clica em <b>Carregar ficheiro</b>.
2. Na janela <b>Importe os seus clientes</b>, descarrega o modelo.
3. Preenche um cliente por linha, com estas colunas: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Todas as colunas exceto address_line_2 têm de estar preenchidas, e o email tem de ser um endereço de email válido.
4. Para country_code usa o código de país de duas letras, por exemplo GB, ES, DE ou FR.
5. Carrega o ficheiro.

## Alterar um cliente

Abre o cliente e clica em <b>Editar</b>. A página <b>Editar cliente</b> deixa-te mudar <b>Empresa</b>, <b>Nome do contacto</b>, <b>E-mail</b>, <b>telefone</b> e <b>Endereço de entrega</b>.

Um endereço novo é usado nas encomendas novas. Para uma encomenda que ainda está na cesta, também podes mudar o endereço de entrega na página da cesta com <b>Editar</b> por baixo do endereço.

## Desativar um cliente

Na página <b>Editar cliente</b>, desliga <b>estado</b>. O cliente passa para a aba <b>Inativo</b>. As suas encomendas anteriores mantêm-se. Volta a ligar <b>estado</b> para o usares de novo.

## Clientes através da API

O teu próprio sistema pode listar, criar, alterar e desativar clientes através da API, e criar encomendas para eles. Vê [O canal Manual/API](/docs/manual-and-api-channel).

## Quando algo corre mal

- <b>Não encontro Create Customer Client.</b> O botão só existe nos canais Manual/API, e só enquanto o canal está aberto. Os outros canais não têm página <b>Clientes</b>.
- <b>O formulário diz que a localidade, o código postal ou a província são obrigatórios.</b> O endereço não está completo para esse país. Preenche o campo indicado. Confirma que o país está correto.
- <b>O formulário diz que o email não é válido.</b> Verifica se há espaços e um @ ou ponto em falta. Também podes deixar o email vazio.
- <b>O meu cliente não está na lista.</b> Procura na aba <b>Inativo</b>. Confirma também que estás no canal certo: os clientes de um canal não aparecem noutro.
- <b>O carregamento da minha folha de cálculo falhou em algumas linhas.</b> Verifica se todas as colunas obrigatórias estão preenchidas (só address_line_2 pode ficar vazia), o email é válido, o country_code é um código de duas letras e o endereço tem os campos que o país exige.
