---
title: Gestionar productos en Shopify
summary: Añade nuestros productos a tu canal de Shopify, créalos en tu tienda o enlázalos por SKU con productos que ya vendes, mantén el stock actualizado, desenlázalos o elimínalos, y arregla los errores de subida.
date: 2026-09-25
source_date: 2026-09-25
tags: shopify, productos, portafolio, emparejar, sku, subir, stock
category: products
series: shopify
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Abre tu canal de Shopify y ve a <b>Mis productos</b>. Pulsa <b>Añadir productos</b>, marca los productos que quieras y añádelos. Luego, para cada producto, pulsa <b>Crear nuevo producto</b> para crearlo en Shopify, o enlázalo a un producto que ya vendes con <b>Asignar a este producto</b>. Un apretón de manos verde significa que el producto está conectado: mantenemos su stock actualizado y te enviamos sus pedidos.
</aside>

## Antes de empezar

Tu canal de Shopify debe estar conectado, con la aplicación instalada. Consulta [Conectar tu tienda Shopify](/docs/connecting-shopify). Hasta entonces, <b>Mis productos</b> muestra <b>Haga clic aquí para instalar</b> en lugar de tus productos.

## Añadir productos a tu canal

1. Abre <b>Canales</b> y haz clic en tu tienda Shopify, o elígela en el menú izquierdo.
2. Abre <b>Mis productos</b>. También puedes hacer clic en <b>Ver todo</b> en el recuadro <b>Productos</b> del panel del canal.
3. Pulsa <b>Añadir productos</b>. Se abre una ventana: <b>Seleccione los productos que desea añadir a la tienda</b>.
4. Escribe en el cuadro de búsqueda. Usa los botones <b>Producto</b>, <b>Departamento</b>, <b>Subdepartamento</b> o <b>Familia</b> debajo para elegir qué muestra la lista.
5. Marca los productos que quieras y pulsa <b>Añadir</b>. El botón muestra cuántos has marcado.
6. La ventana se cierra y los productos se añaden a tu lista.

<!-- screenshot: la ventana Select products to be added to shop con algunos productos marcados -->

Los productos ya están en <b>Mis productos</b>. Todavía no están en Shopify: muestran un apretón de manos rojo, <b>No conectado</b>.

## Conectar cada producto: crear o emparejar

Cada producto debe conectarse a un producto de tu tienda Shopify. En la lista tienes dos formas.

**Crear nuevo producto.** Creamos un producto nuevo en Shopify con nuestro nombre, descripción, fotos, SKU, código de barras, peso y precio. Úsalo para productos que todavía no vendes. Consulta [Qué pasa con las descripciones de tus productos](/docs/product-descriptions-after-connecting).

**Asignar.** Úsalo cuando ya vendes este producto en Shopify, para no tener un duplicado. Buscamos un producto en tu tienda con el mismo SKU o código de barras.

- Si encontramos uno, lo ves con su foto y nombre. Pulsa <b>Asignar a este producto</b>.
- Si no es el correcto, pulsa <b>Elija otro producto de su tienda</b>.
- Si no encontramos nada, pulsa <b>Vincúlelo con un producto existente en su tienda</b>. Se abre una ventana con los productos de tu tienda. Busca en ella, elige el producto y pulsa <b>Vincular ... al artículo seleccionado en su plataforma</b>.

Cuando funciona, el apretón de manos se pone verde: <b>Producto conectado a Shopify</b>. Ves el nombre y la foto del producto de Shopify junto a él.

<!-- screenshot: una fila de producto con la sugerencia de emparejamiento, el botón Match with this product y el botón Create new product -->

Para cambiar el enlace más tarde, pulsa <b>Conectar con otro producto</b>.

## Varios productos a la vez

Cuando algunos productos no están conectados, ves <b>Tiene ... productos que aún no están sincronizados</b> encima de la lista, con dos botones:

- <b>Subir todos como productos nuevos</b>: los crea todos en Shopify. Una ventana muestra el progreso.
- <b>Emparejar todo con el producto por defecto</b>: enlaza cada producto cuyo SKU ya está en tu tienda Shopify. Los productos cuyo SKU no está en tu tienda se quedan como están.

También puedes marcar productos en la lista. Aparecen botones encima de ella:

- <b>Crear nuevo (...)</b>: crea en Shopify los productos marcados. Aparece cuando al menos un producto marcado no está conectado todavía.
- <b>Emparejar (...)</b>: enlaza los productos marcados a tus productos de Shopify con el mismo SKU.
- <b>Editar precio (...)</b>: cambia el precio. Lee el aviso en [Qué pasa con las descripciones de tus productos](/docs/product-descriptions-after-connecting) primero.
- <b>Desvincular (...)</b> y <b>Desvincular y eliminar (...)</b>: ver más abajo.

<b>Consejo:</b> empieza con unos pocos productos. Compruébalos en Shopify, luego haz el resto.

## Emparejar por SKU en lugar de crear productos nuevos

Si ya vendes nuestros productos en Shopify, da a cada producto (o variante) de Shopify el mismo SKU que nuestro código de producto antes de emparejar. Luego usa <b>Emparejar todo con el producto por defecto</b>. Esto enlaza tus anuncios existentes y no crea nuevos.

Si vendes varios de nuestros productos como las variantes de un producto de Shopify, por ejemplo un producto con una variante por color, da a cada variante el SKU de su producto. No hay nada que activar: el emparejamiento enlaza cada producto con la variante con su SKU, y nunca cambiamos el precio, SKU o código de barras de tus variantes. Cada una de esas variantes debe tener stock solo en la ubicación <b>aiku-</b>. Quita de ella en Shopify cualquier otra ubicación, incluso una que muestre 0, o el emparejamiento se rechaza, porque Shopify podría enviar sus pedidos allí y nunca nos llegarían.

Un producto de Shopify con una sola variante no se enlaza así: el emparejamiento reemplaza su variante por la nuestra. Si esa variante tiene opciones propias, como la talla, conservamos las opciones y sus valores. Consulta [Qué pasa con las descripciones de tus productos](/docs/product-descriptions-after-connecting).

## Encontrar productos en la lista

Pulsa <b>Filtrar</b> encima de la lista para mostrar solo productos que están <b>Solo a la venta</b>, <b>No está a la venta</b>, <b>Descatalogado</b>, <b>Conectado a Shopify</b> o <b>No conectado</b>.

Cada fila muestra nuestro stock, peso, tamaño, precio y PVP. Un aviso rojo en la fila significa que el producto no está en venta ahora mismo, o está interrumpido. Los productos que no están en venta no se pueden crear ni emparejar. Elimina los productos interrumpidos de tu canal y de tu tienda Shopify.

## Stock, pesos y tamaños

- Stock: mientras <b>Actualización de stock</b> está activado, enviamos el stock de cada producto conectado a la ubicación <b>aiku-</b> en Shopify. Para cambiarlo, abre el canal y pulsa <b>Gestionar el canal de ventas</b>. Ahí también puedes fijar <b>Cantidad máxima para anunciar</b> y <b>Umbral de stock</b>.
- Pesos y tamaños: pulsa <b>Actualizar todas las dimensiones</b> encima de la lista para enviar el peso y el tamaño de todos tus productos a Shopify de nuevo.

## Desenlazar o eliminar un producto

- <b>Desvincular</b> (el icono de cadena rota en un producto conectado): el producto se queda en tu lista pero deja de estar conectado. Su apretón de manos se pone rojo. Dejamos de actualizar su stock en Shopify, así que el último stock que enviamos se queda ahí.
- <b>Quitar producto</b> (el icono de calavera en un producto que no está conectado): lo elimina de <b>Mis productos</b>.
- <b>Desvincular y eliminar (...)</b>: hace ambas cosas con los productos marcados.

El producto en sí se queda en tu tienda Shopify. Si ya no quieres venderlo, archívalo o bórralo en Shopify tú mismo.

## Cuando algo va mal

Para ver qué pasó con cada subida, abre la pestaña <b>Registros</b> en <b>Mis productos</b>: el icono de reloj a la derecha, junto a la pestaña <b>Mis productos</b>.

**El apretón de manos sigue en rojo después de "Crear nuevo producto".** Abre la pestaña <b>Registros</b> y lee el mensaje. Los más comunes están más abajo.

**El producto está en mi panel de Shopify pero no en mi tienda online.** Creamos el producto en tu tienda, pero Shopify no lo activa en tus canales de venta. En Shopify, abre el producto, comprueba que <b>Status</b> está en <b>Active</b>, luego en <b>Publishing</b> selecciona <b>Online Store</b> y cualquier otro canal de venta que quieras, y guarda. Para varios productos, márcalos en la lista de productos de Shopify y elige <b>Make products available</b>.

**Ya existe un producto con el mismo SKU en mi tienda.** No lo crees de nuevo. Usa <b>Asignar a este producto</b> o <b>Vincúlelo con un producto existente en su tienda</b> en su lugar. O cambia el SKU del producto en Shopify.

**"No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent".** La aplicación no está completamente instalada. Abre el canal y usa <b>Haga clic aquí para instalar</b>. Consulta [La ubicación de logística de AW en Shopify](/docs/shopify-fulfilment-location).

**"No variant on Shopify matches this sku".** El producto está enlazado, pero ya no encontramos su SKU en Shopify. El SKU se cambió, o el producto o variante se borró en Shopify. Vuelve a poner el SKU, o enlaza el producto de nuevo con <b>Conectar con otro producto</b>.

**"None of the variants of this Shopify product has the SKU ..."**. Emparejaste con un producto de Shopify que tiene opciones, como colores, y ninguna de sus variantes lleva nuestro SKU. Da a la variante el SKU de nuestro producto y empareja de nuevo, o empareja con un producto sin opciones.

**"Shopify did not accept our variant because this product has options ...".** Shopify no nos dejó reemplazar la variante de un producto con opciones propias, como la talla. En Shopify, quita las opciones del producto y empareja de nuevo. Si el producto tiene varias variantes, da a la correcta el SKU de nuestro producto.

**"This Shopify variant is also stocked at your location ...".** La variante también tiene stock en una de tus propias ubicaciones, así que Shopify podría enviar sus pedidos allí y nunca los recibiríamos. Quita esa ubicación de la variante en Shopify, aunque muestre 0, y empareja de nuevo.

**"More than one variant of this Shopify product has the sku ...".** Dos variantes tienen el mismo SKU. Da a cada variante su propio SKU.

**"Throttled".** Shopify nos pidió que fuéramos más despacio porque se enviaron muchos cambios a la vez. Espera unos minutos e inténtalo de nuevo.

**"Error in API response: HTTP 502" o "504".** Shopify no respondió a tiempo. Esto es cosa de Shopify. Inténtalo de nuevo más tarde.

**"Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate".** No pudimos acceder a tu tienda en ese momento, así que no creamos nada. Inténtalo de nuevo más tarde.

**Las descripciones de Shopify no cambian cuando cambian las nuestras.** Esto es normal. Consulta [Qué pasa con las descripciones de tus productos](/docs/product-descriptions-after-connecting).

<aside class="wayfinder"><strong>Dónde hacer clic</strong>
<ul>
<li><b>Añadir productos:</b> tu canal → <b>Mis productos</b> → <b>Añadir productos</b>.</li>
<li><b>Crear en Shopify:</b> <b>Mis productos</b> → <b>Crear nuevo producto</b>, o marca productos → <b>Crear nuevo (...)</b>.</li>
<li><b>Enlazar con un producto que ya vendes:</b> <b>Mis productos</b> → <b>Asignar a este producto</b>, o <b>Emparejar todo con el producto por defecto</b>.</li>
<li><b>Ver errores de subida:</b> <b>Mis productos</b> → <b>Registros</b>.</li>
<li><b>Configuración de stock:</b> tu canal → <b>Gestionar el canal de ventas</b>.</li>
</ul>
</aside>
