---
title: Tarjetas y opciones de pago
summary: Cómo pagas los pedidos, qué métodos de pago ofrece el checkout, y cómo guardar una tarjeta para que los pedidos de tus tiendas conectadas se paguen automáticamente.
date: 2026-09-25
source_date: 2026-09-25
tags: pago, tarjeta, tarjetas guardadas, checkout, paypal, apple pay, google pay, pago automático
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Tu saldo se usa siempre primero. Lo que el saldo no cubre lo pagas en el checkout en <b>Pagos en línea</b>: tarjeta, Apple Pay, Google Pay, PayPal y otros métodos, según tu país y tu dispositivo. Los pedidos que llegan de tus tiendas conectadas se pagan sin ti: primero con tu saldo, luego con una tarjeta que hayas guardado en <b>Tarjetas guardadas</b>. Guarda una tarjeta, o mantén tu saldo recargado, para que estos pedidos no se queden sin pagar.
</aside>

## Dos formas de pagar los pedidos

- <b>Pedidos que creas tú mismo</b> (pedidos manuales): pagas en el checkout mientras lo ves.
- <b>Pedidos de tus tiendas conectadas</b> (Shopify, WooCommerce, eBay, TikTok y las demás, o por la API): nadie está en el checkout, así que cobramos nosotros. Usamos primero tu saldo, luego tus tarjetas guardadas. Consulta [Recargar y pagar con saldo](/docs/topping-up-and-paying-with-balance).

## Pagar en el checkout

1. En el <b>Panel</b>, en <b>Enlaces rápidos (Accesos directos)</b>, pulsa <b>Crear pedido manual</b>.
2. En <b>Seleccionar cliente final</b>, elige la persona a la que envías, o pulsa <b>Crear un nuevo cliente aquí</b>. Pulsa <b>Crear pedido</b>.
3. Añade productos a la cesta, comprueba la dirección y pulsa <b>Continuar con el pago</b>. Si tu saldo cubre todo el pedido, la cesta muestra <b>Realizar pedido</b> en su lugar: púlsalo y el pedido se paga con tu saldo.
4. El checkout muestra tu <b>Número de pedido</b> y el resumen. Si tienes dinero en tu saldo, se usa primero: ves cuánto se pagará con saldo y <b>Por favor pague el resto con su método preferido a continuación:</b>.
5. En <b>Pagos en línea</b>, elige cómo pagar el resto y sigue los pasos. Tu banco puede pedirte que confirmes el pago en su app o con un código.
6. Después de pagar, ves <b>Pago realizado. Esperando confirmación...</b>. Cuando se confirma el pago, el pedido se envía a nuestro almacén.

Si tu saldo cubre todo el pedido, no hay formulario de pago: solo ves <b>Realizar pedido</b>.

<!-- captura de pantalla: la página de checkout con el resumen del pedido y el formulario Online payments mostrando tarjeta, Apple Pay y PayPal -->

## Qué métodos de pago puedes usar

El formulario <b>Pagos en línea</b> muestra los métodos que funcionan para tu país, moneda y dispositivo. Los clientes usan:

- Tarjetas de débito y crédito
- Apple Pay (en dispositivos Apple) y Google Pay
- PayPal
- Klarna
- En algunos países europeos: iDEAL, Przelewy24 y Bancontact

Si no ves un método que esperabas, no está disponible para tu país, moneda o dispositivo. La transferencia bancaria y el contra reembolso no se ofrecen en el checkout de dropshipping.

## Guardar una tarjeta para pagos automáticos

Las tarjetas guardadas se usan para pagar los pedidos de tus tiendas conectadas cuando tu saldo no es suficiente.

El elemento <b>Tarjetas guardadas</b> aparece en el menú de la izquierda en cuanto conectas una tienda, creas un token de API o guardas una tarjeta. Un punto pequeño indica que aún no tienes ninguna tarjeta guardada.

Para guardar una tarjeta:

1. Pulsa <b>Tarjetas guardadas</b> en el menú de la izquierda. La página se llama <b>Panel de control de tarjetas de crédito</b>.
2. Pulsa <b>Guardar tarjeta de crédito</b> arriba (o <b>Añadir tarjeta de crédito</b> encima de tu lista de tarjetas).
3. Introduce los datos de tu tarjeta. Tu banco te pedirá que confirmes. Esto es necesario para poder cobrar la tarjeta más adelante sin que estés presente.
4. La tarjeta aparece en la lista, que muestra su <b>Tipo de tarjeta</b>, estado <b>Caducado</b>, <b>Últimos 4 dígitos</b> y <b>Fecha de adición</b>.

Aquí solo se pueden guardar tarjetas. Apple Pay, Google Pay y PayPal no se pueden guardar para pagos automáticos.

<!-- captura de pantalla: el Credit Card Dashboard con una tarjeta guardada marcada como predeterminada y los botones Set as default y Unlink -->

## Más de una tarjeta

- La tarjeta predeterminada tiene un tic verde. Pulsa <b>Establecer por defecto</b> en otra tarjeta para usarla primero.
- Cuando necesitamos pagar un pedido, probamos primero la tarjeta predeterminada, luego tus otras tarjetas, una por una, hasta que una funcione.
- Para eliminar una tarjeta, pulsa <b>Desvincular</b> y confirma.

Revisa la fecha de caducidad de tus tarjetas. Cuando una tarjeta caduque, guarda la nueva y elimina la antigua.

## Cuando algo falla

- <b>Algo salió mal</b> / <b>No se pudo comunicar con el servicio de pago.</b>: el pago no llegó a iniciarse. Actualiza la página del checkout e inténtalo de nuevo, o elige otro método.
- <b>Pago aún en proceso</b> / <b>Su pedido se enviará automáticamente en cuanto se confirme el pago.</b>: tu banco aún no ha confirmado. No pagues de nuevo. Comprueba el pedido en unos minutos.
- <b>Pedido ya enviado</b> / <b>Este pedido ya se ha enviado y no se puede pagar de nuevo.</b>: el pedido ya está pagado. Se te lleva a la página del pedido.
- <b>Los pagos en línea no están disponibles temporalmente</b>: el servicio de pago no responde. Inténtalo más tarde, o recarga tu saldo y paga con él.
- <b>Falta el archivo de inserto</b>: un inserto de tu pedido no tiene archivo. Vuelve a la cesta y sube el archivo antes de pagar.
- <b>No podemos realizar envíos a …</b> o <b>Su dirección de facturación actual (…) está marcada como no permitida</b>: no podemos cobrar para esta dirección. Cambia la dirección o contacta con nosotros.
- Un pedido de tu tienda muestra <b>No pagado</b> y te llegó un correo diciendo que está en espera: tu saldo no era suficiente y ninguna tarjeta guardada funcionó. Recarga tu saldo y pulsa <b>Pagar … con saldo</b> en el pedido. Consulta [Recargar y pagar con saldo](/docs/topping-up-and-paying-with-balance).
- Tu tarjeta fue rechazada en un pago automático: tu banco rechazó el cobro. Compruébala en <b>Tarjetas guardadas</b> — puede estar rechazada o caducada — luego recarga tu saldo y paga con él, o guarda otra tarjeta y ponla como predeterminada.
