---
title: Registrar el tiempo del personal en trabajo de logística
summary: La página Mano de obra de logística — un supervisor asigna personal del almacén a un trabajo de logística desde su propia pantalla, con la actividad y el cliente, y lo detiene cuando pasan a otra cosa. El panel muestra quién está ahora en trabajo de logística y cuántas horas llevó por persona, actividad y cliente, y un trabajo terminado se puede cobrar en la factura abierta del cliente.
date: 2026-12-15
source_date: 2026-12-15
tags: fulfilment, warehouse, labour, clocking, billing
category: warehouse
---

<aside class="tldr">
Abre <b>tu logística → Mano de obra</b> en la barra lateral. Pulsa <b>Asignar personal</b>, elige las personas, la actividad y, si lo sabes, el cliente, y el reloj empieza; pulsa <b>Detener</b> cuando vuelvan a otro trabajo. La pestaña <b>Dashboard</b> muestra quién está ahora en trabajo de logística y las horas que llevó hoy, ayer, en 7 o 30 días, repartidas por persona, actividad y cliente. La pestaña <b>Trabajo registrado</b> lista todos los trabajos, y es donde un trabajo terminado se cobra al cliente. Nadie necesita una tableta: el supervisor lo registra todo desde su propia pantalla.
</aside>

## Para qué sirve

El personal del almacén se presta a logística unas horas cada vez: descargar un contenedor, ubicar palés, preparar y embalar para un cliente. Esas horas no quedaban apuntadas en ningún sitio, así que nadie podía decir cuánto tiempo del almacén se lleva logística. Esta página las registra.

Un trabajo aquí no es un fichaje. La gente sigue fichando la entrada y la salida como siempre; el trabajo solo dice qué parte de ese tiempo fue para logística.

## Asignar personas a un trabajo

Pulsa **Asignar personal** en la parte superior de la página.

1. **Personas**: elige una o varias. Quienes están fichados ahora salen primero; los demás muestran **Sin fichar**.
2. **Actividad**: Preparación y embalaje, Recepción de mercancías, Ubicación de mercancía, Carga y descarga u Otro trabajo manual.
3. **Cliente** (opcional): para quién es el trabajo. Déjalo vacío si no es para ningún cliente en concreto.
4. **Empieza ahora** o **Ya realizado**:
   - **Empieza ahora** pone el reloj en marcha en este momento. Sigue hasta que pulses **Detener**. Quien ya esté en otro trabajo de logística pasa al nuevo, y el anterior termina.
   - **Ya realizado** pide **De** y **A**, para trabajo que registras después. No puede solaparse con otro trabajo de la misma persona ni estar en el futuro.
5. **Nota** (opcional), p. ej. "descarga del contenedor de 40 pies".

Pulsa **Iniciar el reloj** o **Registrar el trabajo**.

## Detener y corregir

- **Detener**, en la tarjeta de la persona o en su fila de **Trabajo registrado**, termina el trabajo ahora.
- **Editar** cambia la actividad, el cliente, la nota y las horas. **Eliminar** está en el mismo cuadro y pide pulsar dos veces.
- Si alguien ficha la salida y el trabajo sigue en marcha dos horas después, aiku lo termina a la hora de su salida.
- Un trabajo que lleva 16 horas en marcha sin un fichaje de salida que seguir se termina y se marca **Se quedó en marcha: indica el final**. Aparece en un cuadro amarillo en el panel hasta que alguien lo abre e indica cuándo terminó de verdad.

## Cómo se cuentan las horas

- Solo cuenta el tiempo fichado. Un trabajo de 9:00 a 14:00 con una pausa de comida sin fichar de 12:00 a 12:30 cuenta 4 h 30 min.
- Quien no tiene ningún fichaje durante el trabajo cuenta toda su duración.
- Una entrada que nunca se cerró cuenta hasta ahora durante 18 horas y después se ignora. Si alguien olvida fichar la salida, las horas del trabajo de ese día bajan hasta que se corrija el fichaje.
- Cuando se corrige un fichaje, las horas del trabajo cambian solas.
- Un trabajo pertenece al día en que empezó.

## La pestaña Dashboard

- **Ahora en trabajo de logística**: una tarjeta por persona con la actividad, el cliente y un reloj en marcha.
- **Hoy**, **Ayer**, **7 días**, **30 días** cambian el periodo, y el cuadro de fechas de al lado admite cualquier intervalo, como una semana o un mes naturales. Lo siguen tres cifras, cada una junto al periodo anterior: **Horas en logística**, **Personas que trabajaron en ello** y **Parte de su tiempo fichado**, que es la parte de todo lo que ficharon esas personas que fue para logística.
- **Por persona**, **Por actividad** y **Por cliente** reparten las horas. Por cliente muestra también las horas en trabajos ya cobrados.
- **Últimos 30 días** son las horas por día.

## Cobrar un trabajo al cliente

En **Trabajo registrado**, un trabajo terminado que tiene cliente muestra **Cargo**.

1. Pulsa **Cargo**. El cuadro muestra el cliente, la persona, la actividad y las horas trabajadas.
2. Elige el **Servicio** que se cobra. Cada uno muestra su precio.
3. Escribe la **Cantidad**. Aiku no la rellena ni la redondea: cuántas unidades vale el trabajo lo decides tú.
4. Pulsa **Añadir a la factura**.

El trabajo muestra ahora lo que se cobró, y hay una línea de ese servicio en la factura abierta del cliente.

- Un trabajo cobrado no se puede editar ni eliminar. Antes pulsa **Quitar el cargo** dos veces; la línea sale de la factura.
- El cargo solo se puede quitar mientras la factura sigue abierta. Una vez facturada, se queda.
- Si la línea se elimina desde la propia factura, el trabajo vuelve a estar sin cobrar.
- A un cliente sin factura abierta no se le puede cobrar de esta forma.
- La cantidad cobrada no cambia cuando después se corrige un fichaje, solo cambian las horas que se muestran.

<aside class="wayfinder"><strong>Dónde hacer clic en aiku</strong>
<ul>
<li><b>Asignar personas a un trabajo:</b> tu logística → <b>Mano de obra</b> → <b>Asignar personal</b>.</li>
<li><b>Desde el almacén:</b> tu almacén → <b>Equipo</b> → <b>Mano de obra de logística</b>.</li>
<li><b>Detener un trabajo:</b> <b>Mano de obra</b> → <b>Detener</b> en la tarjeta de la persona.</li>
<li><b>Registrar trabajo después:</b> <b>Asignar personal</b> → <b>Ya realizado</b>.</li>
<li><b>Cobrar un trabajo:</b> <b>Mano de obra</b> → <b>Trabajo registrado</b> → <b>Cargo</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permisos que necesitas</strong>
<ul>
<li>Ver la página requiere permiso de ver la logística, o permiso de ver contabilidad en la organización.</li>
<li>Asignar personal, detener y editar es para los supervisores de logística y los supervisores de los almacenes de esa logística.</li>
<li>Cobrar y quitar un cargo es para los supervisores de logística y quienes pueden editar la logística. Los supervisores de almacén registran el trabajo pero no lo cobran.</li>
</ul>
</aside>

Relacionado: <a href="/docs/running-the-warehouse-team">Gestionar el equipo del almacén</a> para ver quién está en el centro y sus fichajes, y <a href="/docs/correcting-a-clocking">Corregir un fichaje</a> cuando falta una salida.
