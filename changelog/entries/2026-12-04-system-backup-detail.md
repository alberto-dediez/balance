---
title: "Detalle de cada copia de seguridad del sistema"
date: "2026-12-04 10:41"
category: improvement
summary: "Cada copia de seguridad del sistema tiene ahora su pantalla de detalle, donde se ve qué se guardó, dónde, cuánto tardó y qué falló exactamente."
plan: 2026-12-04-system-backup-detail
manual: system-backup-detail.pdf
techManual: system-backup-detail.tech.md
published: true
---

## Qué cambia

Hasta ahora, el listado de copias decía si una copia había ido bien o mal, pero apenas explicaba el motivo. Ahora cada copia tiene una pantalla de detalle con:

- Cuándo empezó y terminó, cuánto duró y en qué almacén y ubicación se guardó.
- Qué se copió: la información de la base de datos, las claves internas y los documentos copiados, sin cambios, eliminados del origen o con error.
- Cuántas copias antiguas se limpiaron en esa ocasión.
- Una tabla **Errores** con el origen y el mensaje de cada fallo, incluida la causa que lo provocó.

## A quién afecta

Solo a los Super administradores. Además, en **Seguridad → Auditoría → Registro**, los administradores y Super administradores ven resumidas en una frase las copias terminadas o fallidas.

## Dónde se encuentra

En **Seguridad → Auditoría → Copias de seguridad**, pulsando **Detalles** en la fila de la copia.

## Qué conviene saber

- Es una pantalla de consulta: no permite lanzar, descargar, recuperar ni eliminar copias.
- No se puede abrir mientras se trabaja dentro de otra cuenta con «Cambiar de cuenta».
- La etiqueta de estado del listado ya no muestra el motivo al pasar el ratón: se consulta en el detalle.
- Se guardan hasta 100 errores por copia y los mensajes muy largos se recortan.
- Los mensajes son técnicos, a menudo en inglés: conviene enviarlos completos al equipo técnico.
- Las copias anteriores a este cambio solo conservan su primer error, no indican destino ni ubicación y muestran cero en las limpiezas.
- En una copia «Fallida», las claves internas figuran siempre como «No copiados», aunque llegaran a guardarse.
