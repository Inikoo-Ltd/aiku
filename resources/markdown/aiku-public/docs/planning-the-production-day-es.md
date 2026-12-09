---
title: Planificar el día de producción
summary: Para el responsable de producción y el supervisor de planta - poner trabajos en el plan de un día sin nombrar a nadie, dar cada paso a un operario, y qué pasa con el trabajo que no se terminó en su día.
date: 2026-10-15
source_date: 2026-12-02
tags: production, planning, floor
category: production
series: Ordering from partners
order: 13
---

<aside class="tldr">
Dos personas, dos tareas. El <b>responsable</b> decide qué se fabrica un día: en el tablero <b>To produce</b> (Por producir) elige las tarjetas y pulsa <b>Plan for this day</b> (Planificar para este día), sin nombrar a nadie. El <b>supervisor</b> abre <b>Operations → Day plan</b> (Operaciones → Plan del día) y da cada paso de cada trabajo planificado a un operario. Cada operario ve entonces sus propios pasos en la pantalla de planta. Lo que no se termine en su día sigue en el plan, en ámbar, hasta que alguien lo confirme para un día nuevo.
</aside>

## El responsable planifica el día

En **Factory → To produce** (Fábrica → Por producir), el tablero funciona como siempre: las tarjetas van de **Backlog** (Pendientes) a **Preparing** (En preparación), donde se fija la cantidad, y de **Preparing** a **Assigned** (Asignados), donde se crea la orden de trabajo.

Cuando se suelta una tarjeta en **Assigned**, la ventana que pregunta *¿Quién lo hace?* empieza ahora con una fecha y un botón:

1. Elige el día. Se abre en hoy.
2. Pulsa **Plan for this day**.

Se crea una orden de trabajo para ese día sin nadie nombrado. Cada tarjeta se convierte en su propia orden de trabajo, de modo que cada una se puede ordenar y mover por separado. Varias tarjetas seleccionadas y soltadas juntas se planifican juntas, una orden de trabajo cada una.

Elegir un nombre de la lista de abajo sigue funcionando como siempre: el trabajo entero va a esa persona y no está en el plan de ningún día.

Un trabajo que ya tiene a alguien nombrado también se puede poner en un plan: pulsa el lápiz junto al nombre en su tarjeta y luego **Plan for this day**. Se quita el nombre del trabajo y el supervisor da sus pasos.

## El supervisor da los pasos

**Factory → Operations → Day plan** lista los trabajos planificados para el día, una fila por producto de cada trabajo.

| Columna | Significado |
| --- | --- |
| Order (Orden) | el lugar del trabajo en el día - escribe un número para moverlo |
| Job (Trabajo) | la orden de trabajo y su estado |
| Product (Producto) | lo que se fabrica |
| Qty (Cant.) | cuántos |
| Steps and operators (Pasos y operarios) | cada paso de la receta: hecho hasta ahora / pedido, y a quién se le da |
| Planned (Planificado) | el día para el que se planificó |

Cada paso tiene su propia lista de nombres. Elige uno y ese paso aparece en la pantalla de planta de esa persona, y en la de nadie más. Un paso con borde ámbar aún no tiene a nadie; la barra de arriba los cuenta, *3 pasos sin operario*, para que no se quede nada olvidado por error.

Debajo de un paso sin terminar, **Fastest** (los más rápidos) muestra hasta tres artesanos que hacen ese paso más deprisa, con su ritmo habitual por hora, las horas aproximadas que les llevaría lo que falta y de cuántas sesiones sale el dato. Pulsa un nombre para darle el paso. Es solo una guía: no se asigna nada hasta que pulsas, y los mismos nombres aparecen en la página de la orden de trabajo. El ritmo sale de los últimos 180 días en el mismo paso de la misma familia de productos, y solo para artesanos con al menos 3 sesiones. No cuentan las sesiones hechas cuando el objetivo del paso era muy distinto del actual (más de una vez y media mayor o menor), porque quizá entonces se contaba de otra forma, y los productos de la familia solo se comparan si tienen el mismo objetivo. Si el paso tiene objetivo, tampoco cuentan las sesiones registradas sin él. No cuentan las sesiones de menos de 15 minutos, el trabajo de desarrollo, los lotes combinados ni los trabajos que quedaron abiertos tras el turno y nadie ha corregido. *Not clocked in today* significa que el artesano aún no ha fichado hoy; aquí Aiku no comprueba las vacaciones. Si nadie tiene suficientes sesiones, no se muestra nada. Solo ven estos datos el responsable de producción y los supervisores de planta.

**Fastest for the whole job** (los más rápidos para todo el trabajo) muestra una lista parecida allí donde se da un trabajo entero a un artesano: la ventana que pregunta quién lo hace en **To produce** y **To restock**, al cambiar el artesano de un trabajo en el tablero, en **Create job order** y en **For** en la página de la orden de trabajo. Suma las horas de todos los pasos que haría ese artesano, así que no cuenta los pasos limitados a ciertos artesanos ni los que ya tiene alguien, y solo muestra artesanos con suficientes sesiones en cada uno de esos pasos. Si no hay nadie, no se muestra nada: reparte los pasos uno a uno.

Para cambiar quién hace un paso durante el día, elige otro nombre. Para quitarle un paso a alguien, pulsa la crucecita de la lista. Si la persona ya había empezado, el trabajo que hizo queda registrado a su nombre: la lista solo decide quién ve el paso a partir de ahora.

La fecha de arriba cambia a otro día. El plan de mañana se puede repartir hoy.

## Dejar que Aiku proponga el plan

En **Day plan** (Plan del día), **Plan the day** (Planificar el día) abre una página donde Aiku propone quién hace cada paso. Es solo un borrador: nada cambia para los artesanos hasta que el responsable de producción pulsa **Approve** (Aprobar). Los supervisores de planta pueden ver el plan, pero no cambiarlo.

Pulsa **Propose a plan** (Proponer un plan). Aiku llena el día de cada artesano con las horas de su turno, hasta las indicadas en **Hours to fill per artisan** (Horas por artesano). No cuenta los festivos, las ausencias aprobadas ni a quien marques como ausente. Primero va lo que está atrasado o se necesita para ese día, después lo ya planificado y luego el resto, por fecha necesaria, prioridad y antigüedad. Un paso solo entra en el plan si los pasos que espera están terminados o van antes. No entran los trabajos en espera, las pruebas ni los trabajos planificados para un día posterior. Un lote combinado o una mezcla compartida cuenta una sola vez.

El tiempo sale de la velocidad del propio artesano. Si no tiene, sale del objetivo del paso o, si no hay, de la velocidad habitual del equipo, y el paso se marca como *Learning* (Aprendiendo). Los pasos sin temporizador siguen con su artesano, o quedan abiertos a los artesanos que pueden hacerlos, y no suman horas. Un trabajo largo muestra la parte que cabe en el día.

Un producto en desarrollo no tiene objetivo, así que Aiku solo planifica sus pasos cuando ya se han empezado. Siguen con el artesano que los tiene, o con quien trabajó en ellos por última vez, y el tiempo que falta sale del *Pace so far on this product step* (Ritmo hasta ahora en este paso del producto): lo hecho en ese paso del producto en los últimos 180 días, en este trabajo o en otros, dividido entre las horas trabajadas. Hasta que no se cierre una sesión en él no hay estimación. Un paso más largo que el día de su artesano dice *Too long for one day, it could be shared* (Demasiado largo para un día, se podría compartir) y muestra hasta tres artesanos con tiempo libre y cuánto podría hacer cada uno. Pulsa **Share** (Compartir) para dividir el trabajo entre ellos: hacen su parte en todos los pasos que quedan, llega a las tablets al momento, las dos partes quedan bloqueadas y el plan se vuelve a proponer. Solo aparece en un plan en borrador, en un paso aún no empezado, en un trabajo que no se ha dividido, pasado a otro trabajo ni recibido, y en el que ningún paso anterior está a medias. Si la fabricación ya está terminada, la nueva parte empieza en el empaquetado: las piezas ya hechas cuentan para ella.

Al lado aparece lo que quedó fuera y por qué: faltan materiales, no hay tiempo estimado, está en desarrollo, no queda tiempo, no hay artesano o espera un paso anterior. Elige un nombre en **Give to…** (Dar a…) para añadir el paso de todos modos. *Materials not checked* significa que la receta no tiene materiales. Aiku solo avisa de un retraso si el trabajo tiene fecha necesaria.

Arrastra un paso por su tirador a otro artesano o lugar, cambia sus horas con el lápiz o quítalo con la cruz. Un paso movido queda bloqueado, y **Propose again** (Proponer de nuevo) lo deja donde lo pusiste. Pulsa el candado para desbloquearlo.

A partir de 5 sesiones, las más recientes cuentan más en la velocidad del artesano, aquí y en las listas **Fastest**: una sesión cuenta la mitad por cada 30 días de antigüedad. Con 3 o 4 sesiones, todas cuentan igual. A partir de 5 también ves el rango habitual, por ejemplo *usually 60–75* (normalmente 60–75): ahí está más o menos la mitad de su trabajo, y un rango estrecho indica un ritmo constante. El rango es solo informativo. Aiku no lo usa para elegir.

Para que Aiku no elija a un artesano para un producto, pulsa el círculo tachado de su paso y luego **Don't suggest** (No sugerir). Se aplica a las listas Fastest y a los planes nuevos. Un borrador se vuelve a proponer enseguida; un plan aprobado no cambia. El trabajo ya empezado sigue con esa persona y tú aún puedes darle el trabajo, con un aviso. No se lo impide: un paso abierto a los artesanos indicados sigue apareciendo en su tableta. Tampoco cambia a quién da Aiku un trabajo nuevo cuando no eliges a nadie. No se puede excluir al artesano asignado al propio producto. **Products not suggested for an artisan** (Productos no sugeridos para un artesano), arriba, muestra a quién se excluyó, quién lo hizo y cuándo. **Suggest again** (Volver a sugerir) lo deshace. Solo puede hacerlo el responsable de producción.

Si tu cuenta puede ver las ganancias de los artesanos (responsables de producción con acceso a contabilidad, y contabilidad), cada artesano muestra también una estimación, en las fábricas que pagan por bandas de velocidad. Los supervisores de planta no la ven. **Speed bonus** (Plus por velocidad) es lo que añadirían a las horas planificadas las bandas que alcanzan sus velocidades habituales, y el rango sale de sus velocidades habituales baja y alta. **Day** (Día) suma ese plus y el plus Guru, si lo hay, a las horas pagadas del turno a la tarifa básica. Es una orientación, no la paga: una velocidad cerca del límite puede cambiar de banda, y deciden las horas reales. Un paso sin velocidad propia, sin temporizador o sin objetivo, con horas escritas a mano, en desarrollo o compartido con otros trabajos cuenta como *not estimated* (sin estimar). Con menos de 5 sesiones no hay rango. Los artesanos por horas no tienen plus por velocidad. No se incluyen las horas extra, las ausencias pagadas ni los cambios de nómina. Si hay pasos sin estimar, el día indica *part estimated* (estimado en parte) y cuántas de las horas planificadas cubre el plus, así que no lo compares con el día de otro artesano. Las ganancias se ocultan cuando empieza el primer turno del día. No se guarda nada ni cambia nada en la nómina.

Al aprobar, Aiku vuelve a comprobar cada paso y muestra por qué alguno no se pudo aplicar. Lo que alguien está haciendo ahora sigue con esa persona. Aprobar el plan de un día posterior reparte sus pasos de inmediato. Después, cada cambio llega enseguida a las tabletas y queda en el historial. Un paso quitado vuelve a no tener a nadie, salvo que todo el trabajo tenga un artesano, que lo conserva. **Look for new work** (Buscar trabajo nuevo) añade los pasos creados después: los que no tienen temporizador entran en el plan y los demás esperan al lado para que los repartas.

**Tablets only show work from approved plans** (Las tabletas solo muestran trabajo de planes aprobados) está desactivado hasta que lo active el responsable de producción. Al activarlo, los artesanos solo ven y pueden empezar los pasos de planes aprobados, además de los pasos ya empezados y las pruebas. **Los pedidos nuevos de clientes por llenar no aparecen hasta que pulses Look for new work.** Los responsables de producción y los supervisores de planta siguen viendo todo.

## ¿Salió el día según el plan?

Al aprobar un plan, Aiku guarda una copia que no cambia. Desde el día del plan, **Planned vs actual** (Planificado y real), en **Plan the day**, la compara con el trabajo registrado ese día; el día de hoy indica *So far today* (hasta ahora). Lo ven los responsables de producción y los supervisores de planta. Muestra horas y cantidades, nunca la paga. Los planes aprobados antes de añadir esta función no tienen copia para comparar.

Abre un artesano para ver cada trabajo: hecho, hecho con otros, hecho antes de ese día, hecho en parte, sin empezar o no asignado. Un paso hecho en parte o sin empezar ese día indica *now finished* (ya terminado) si luego se terminó o se cerró con menos cantidad. Si se movió, se quitó o se borró después de aprobar el plan, se indica. También aparece el resto de su trabajo: añadido después, fuera del plan, hecho antes de aprobarlo o sin orden de trabajo, como la limpieza. Las líneas de cada artesano suman su total, salvo por el redondeo. El trabajo hecho para varias órdenes a la vez se reparte entre ellas, así que su tiempo no se cuenta dos veces. El trabajo abierto a varios artesanos está agrupado al final, y quien lo hizo también lo ve en su lista.

**Planned for what was made** (Planificado para lo hecho) es el tiempo planificado para la cantidad hecha de verdad: la mitad del trabajo en la mitad del tiempo cuenta como según el plan. Arriba, los tiempos planificados se agrupan según su origen (velocidad propia, objetivo, equipo o escrito a mano), para ver cuáles son realistas. El trabajo sin temporizador no tiene horas. Un trabajo que quedó abierto tras el turno tiene cantidad, pero no horas hasta que alguien revise sus tiempos en **Performance**. Las correcciones posteriores también aparecen aquí. Aiku ya aprende las velocidades de estas mismas sesiones, así que no hay que enviarle nada.

## Seguir el día

La misma página muestra cómo va el día y se actualiza sola:

- la barra de arriba: cuántos trabajos, *12 de 18 pasos hechos*, pasos sin operario, trabajos no terminados en su día;
- junto a cada paso: un círculo gris (sin empezar), un indicador ámbar girando (empezado) o una marca verde (hecho), con la cuenta hecha hasta ahora;
- *trabajando ahora* y el nombre, cuando alguien tiene el paso abierto en la planta.

Quien puede ver la página pero no dirige la planta ve los nombres, no las listas.

## Cuando el supervisor no está

El responsable abre la misma página y da los pasos él mismo. Planificar y dar pasos requieren el mismo puesto.

## Lo que no se terminó

Un trabajo planificado con pasos aún abiertos después de su día no se descarta. Desde el día siguiente aparece en el Day plan con su fecha antigua en ámbar, y la barra lo cuenta como *no terminado en su día*. Para cada uno, elige:

- **Confirm for** (Confirmar para) el día que estás mirando - el trabajo pasa al plan de ese día, al final del orden;
- **Take off the plan** (Quitar del plan) - el trabajo sigue como orden de trabajo pero no está en el plan de ningún día.

Hasta que se pulse una de las dos, el trabajo sigue delante de ti cada día. Sus pasos también siguen en las pantallas de planta de los operarios a quienes se dieron, así que quien pausó una mezcla ayer puede seguir esta mañana.

Cuando un operario cierra un trabajo corto y pasa el resto a uno nuevo (ver [Trabajar la pantalla de planta](/docs/working-the-floor-screen-es)), el trabajo nuevo conserva el día planificado, el lugar en el orden y el operario de cada paso.

## Cuando un producto se fabrica a partir de otro producto

Algunos productos se fabrican a partir de otro producto de la fábrica: una bomba de baño jumbo de Puckator (PuckJBB-04) es una bomba de baño JBB-04 del stock, envuelta en film retráctil y etiquetada. Cuando no hay suficientes JBB-04 en stock para fabricarla, la tarjeta del tablero **To produce** y su trabajo en el **Day plan** lo dicen en ámbar, por ejemplo *Needs 3 SKO JBB-04, not in stock: make JBB-04 first* (Necesita 3 SKO de JBB-04, sin stock: fabrica primero JBB-04). Los trabajos que ya están en el plan toman el stock primero, y después las tarjetas de **Backlog**, de la más antigua a la más reciente.

Pulsa **Create JBB-04 job** (Crear trabajo de JBB-04) junto al mensaje: se abre la ventana **Create job order** (Crear orden de trabajo) con JBB-04 y los SKO que faltan ya rellenados, y una nota que dice para qué producto es. Revísala, elige al artesano y guarda. Cuando ya hay un trabajo de JBB-04 hecho para stock, el mensaje se vuelve azul, *Waits for 3 SKO JBB-04 from* (Espera 3 SKO de JBB-04 de) el nuevo trabajo, hasta que las bombas de baño estén fabricadas. Un trabajo de JBB-04 hecho para un pedido de cliente o de socio no cuenta, porque esas bombas de baño ya están comprometidas.

El mensaje desaparece cuando se hace el paso que usa JBB-04.

## Reenvasar stock o hacer solo algunos pasos

A veces un producto se fabrica a partir de stock que ya tienes, sin pasar por toda su receta: unas bombas de baño de piedras preciosas sin etiquetar, envasadas de 8 en 8 (GBBBUL-04), que se reenvasan como GBBB-04 en cajas de 4, solo necesitan **Packing** (Embalando). No cambies la receta para esto: cambiaría también todos los trabajos de GBBB-04 que estén abiertos.

En **Create job order** (Crear orden de trabajo), añade GBBB-04 y pulsa **Repack from stock / only some steps** (Reenvasar desde stock / solo algunos pasos) bajo la línea:

- **Steps in this job** (Pasos de este trabajo): desmarca los pasos que el trabajo se salta, aquí **Mixing** (Mezclando) y **Making** (Fabricando). El último paso de la receta siempre se queda, porque es el que mete el producto en stock. Los pasos omitidos no llegan nunca a las pantallas de planta y no hacen falta para terminar el trabajo.
- **Take the pieces from** (Tomar las piezas de): elige GBBBUL-04. Al recibir el trabajo, por cada bomba de baño GBBB-04 fabricada sale del stock una bomba de baño GBBBUL-04 (un paquete de 8 GBBBUL-04 da dos cajas de 4), junto con los materiales de los pasos que el trabajo sí hace, como la caja de **Packing**. Los materiales de los pasos omitidos se quedan en stock.

También puede salir del stock una sola parte de un set de regalo. Si las estrellas de XBB-03 ya están en stock pero los copos de nieve se hacen en el trabajo, desmarca solo **Mixing**, **Making** y **Shrinking** de la estrella, elige el SKO de la estrella en **Take the pieces from** y pon 2 en **Pieces of it for each piece made**, porque cada set lleva 2 estrellas. Los pasos del copo y **Packing** se hacen como siempre. La estrella necesita su propio SKO y artefacto, y la receta un paso con etiqueta para cada parte. Se indica al crear el trabajo; no se puede añadir después.

También pueden salir del stock todas las partes de un set. Para empaquetar XBB-02 con bombas que ya están en stock, deja solo **Packing**, elige XBB-Tree en **Take the pieces from** y escribe 2 en la casilla de al lado; luego pulsa **Another part from stock**, elige XBB-Star y escribe 2. Al recibir el trabajo salen del stock 2 XBB-Tree y 2 XBB-Star por cada set hecho, junto con los materiales de Packing.

Un trabajo de reenvasado se crea exactamente para los SKO que pides, nunca redondeado a un lote de mezcla. Los objetivos y la paga de sus pasos funcionan como en cualquier otro trabajo. La receta y los demás trabajos del producto no cambian.

## Pedir materiales al almacén

Siempre que la fábrica necesita algo del almacén, cualquiera que trabaje en producción lo pide arriba en **Factory → Operations → Materials check** (Fábrica → Operaciones → Revisión de materiales), bajo **Ask the warehouse** (Pedir al almacén). Cada línea es:

| Campo | Qué poner |
| --- | --- |
| SKO | escribe el código o el nombre; la lista muestra cuántos SKO tienen el almacén y la fábrica |
| Quantity and unit (Cantidad y unidad) | como se lo dirías al almacén: *3 Boxes*, *1 Pallet*, *80 Bags*, *2 SKOs* o *All there is* |
| Drop point (Punto de entrega) | dónde dejarlo en la fábrica (*Storage room*, *Clean room*, *Bath bomb area*...) |
| Urgent (Urgente) | el almacén ve primero las líneas urgentes |
| Note (Nota) | cualquier cosa que el almacén deba saber (*250ml*, *fuera en palés, por favor*) |

**Add line** (Añadir línea) pide varias cosas a la vez, y **Send to warehouse** (Enviar al almacén) las envía. **Asked this week** (Pedido esta semana), debajo, muestra cada petición con quién la hizo y cuándo, y de cada línea si está *To bring* (Por traer), *Delivered* (Entregado; cuántos SKO, por quién, cuándo) o *Can't bring* (No se puede traer) con el motivo del almacén.

El responsable y el supervisor mantienen la lista de puntos de entrega con el botón **Drop points** (Puntos de entrega): añadir, renombrar, subir y bajar o borrar. Un punto de entrega borrado conserva su nombre en las peticiones ya enviadas allí.

## La revisión de materiales de la mañana

El almacén lleva los materiales a la fábrica en cajas enteras, no en las cantidades exactas del día. **Factory → Operations → Materials check** (Fábrica → Operaciones → Revisión de materiales) lista lo que el plan del día aún necesita, para que la fábrica compruebe lo que hay y pida al almacén el resto en una sola lista clara.

Cada línea es un material, sumado entre todos los trabajos del día, con los trabajos que lo necesitan (*JOaroma-0141, JOaroma-0145*). Solo cuenta los pasos aún sin hacer: cuando el llenado está terminado y solo falta el embalaje, la línea muestra las cajas y las etiquetas y ya no los frascos. Las mezclas se hacen en la fábrica y no aparecen en la lista. Las cantidades salen de las recetas, así que un trabajo cuya receta no lista materiales no necesita nada: la barra ámbar sobre la lista nombra esos trabajos, para que se vea el hueco en la receta.

| Columna | Significado |
| --- | --- |
| Material | el material y el código de stock del almacén |
| For jobs (Para trabajos) | los trabajos del día que lo necesitan |
| Needed (Necesario) | cuántos gastan los pasos que faltan por hacer |
| At the factory (En la fábrica) | cuántos hay ahora en la ubicación de la fábrica, y cuántos se pidieron ya hoy |
| Check (Revisión) | marca **Have enough** (Hay suficiente), o escribe aproximadamente cuántos faltan |

Al escribir un número que falta, la línea muestra lo que traerá el almacén, redondeado a sus cajas: faltan 1.200 con 500 por caja es *traer 3 cajas (1.500)*. Un *Warehouse short* (Almacén sin existencias) en rojo significa que el almacén no tiene tantas, así que lo sabes al instante.

Pulsa **Send to warehouse** (Enviar al almacén). Las líneas que faltan van al almacén como una sola petición, y la petición aparece bajo **Asked this week** con cada material marcado *To bring* (Por traer), *Delivered* (Entregado) o *Can't bring*. Marcar todo como suficiente y enviar deja registrado que la revisión se hizo. Una segunda revisión más tarde en el día solo añade lo que aún falta.

El responsable o el supervisor hace la revisión, o se la da a un operario con **Checked by** (Revisado por) arriba. Ese operario ve entonces en la pantalla de planta un recordatorio que abre la revisión.

## El almacén trae los materiales

En el almacén, la tarjeta **For production** (Para producción) bajo **Action needed** (Requiere acción) en **Inventory** (Inventario) muestra cuántas líneas espera la fábrica, con las urgentes en la insignia pequeña. Abre **Inventory → For production**: cada línea que falta por traer, primero las urgentes y luego las más antiguas, con lo que se pidió, el punto de entrega, quién lo pidió y cuándo, la nota y la estantería de la que cogerlo. El preparador elige la estantería, escribe los SKO traídos y pulsa **Delivered**. Cuando el almacén no puede traerlo, **Can't bring** pregunta el motivo (*out of stock*, *ordered from supplier*) y avisa a la fábrica. **Done** (Hecho) lista lo que se trajo o se rechazó, con cuánto se tardó.

Si Aiku muestra menos SKO en la estantería de los que se trajeron, la entrega se hace igualmente: lo que Aiku tenía pasa a la fábrica y el resto se marca como *not in Aiku, count it* (no está en Aiku, contarlo), para que se cuente el SKO.

El stock entregado pasa de la estantería a la ubicación de la fábrica. Sigue siendo stock: se cuenta y se ve como antes, y un pedido de cliente aún puede prepararlo allí cuando las estanterías del almacén están vacías, siempre primero las estanterías. Los materiales sin usar se pueden devolver a una estantería desde la página de la ubicación de la fábrica, como cualquier otro movimiento entre ubicaciones.

Cuando se recibe en stock un trabajo terminado, sus materiales se gastan primero de la ubicación de la fábrica, con las cantidades de la receta, y solo después de otras ubicaciones. Cuenta la ubicación de la fábrica de vez en cuando para corregir roturas y mermas.

<aside class="wayfinder"><strong>Dónde pulsar en aiku</strong>
<ul>
<li><b>Planificar un trabajo para un día:</b> <b>Factory</b> → <b>To produce</b> → suelta la tarjeta en <b>Assigned</b> → elige el día → <b>Plan for this day</b>.</li>
<li><b>Dar un paso a un operario:</b> <b>Factory</b> → <b>Operations</b> → <b>Day plan</b> → la lista junto al paso.</li>
<li><b>Cambiar el orden del día:</b> escribe un número en <b>Order</b>.</li>
<li><b>Trabajo sin terminar de ayer:</b> <b>Confirm for</b> el día, o <b>Take off the plan</b>.</li>
<li><b>Del tablero al plan:</b> el enlace <b>Day plan</b> sobre el tablero.</li>
<li><b>Pedir algo al almacén:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Ask the warehouse</b> → <b>Send to warehouse</b>.</li>
<li><b>Cambiar los puntos de entrega:</b> <b>Materials check</b> → <b>Drop points</b>.</li>
<li><b>Revisar los materiales del día:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Have enough</b> o un número que falta → <b>Send to warehouse</b>.</li>
<li><b>Dar la revisión a un operario:</b> <b>Materials check</b> → <b>Checked by</b>.</li>
<li><b>Traer los materiales (almacén):</b> <b>Inventory</b> → <b>For production</b> → <b>Delivered</b>, o <b>Can't bring</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permisos que necesitas</strong>
<ul>
<li>Los puestos se asignan en la ficha del empleado en Human Resources y llevan los permisos consigo.</li>
<li>Planificar un día, dar pasos, cambiar el orden: el puesto <b>Floor supervisor</b> para la fábrica.</li>
<li>Proponer, cambiar y aprobar un plan, y el ajuste de las tabletas: <b>Production manager</b>; un <b>Floor supervisor</b> puede verlo.</li>
<li>Ver el Day plan sin cambiarlo: <b>Foreman</b>.</li>
<li>Trabajar un paso que te han dado: <b>Operative</b>, en la pantalla de planta.</li>
<li>Pedir materiales al almacén: cualquiera que vea Operations de la fábrica.</li>
<li>La revisión de materiales y los puntos de entrega: <b>Floor supervisor</b>; la revisión también el operario a quien se le dio.</li>
<li>Traer materiales a la fábrica: un puesto de almacén que trabaje en el almacén.</li>
</ul>
</aside>
