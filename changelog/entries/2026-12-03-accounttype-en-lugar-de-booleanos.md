---
title: "Tipo de cuenta: Estándar o Consultora"
date: "2026-12-03 12:59"
category: improvement
summary: "Los administradores eligen el tipo de cada cuenta en un desplegable y pueden verlo y filtrarlo en el listado de cuentas."
plan: 2026-12-03-accounttype-en-lugar-de-booleanos
manual: accounttype-en-lugar-de-booleanos.pdf
techManual: accounttype-en-lugar-de-booleanos.tech.md
published: true
---

## Qué cambia

Cada cuenta tiene ahora un único tipo: **Estándar** o **Consultora**. El desplegable **Tipo de cuenta** sustituye al antiguo campo «Es consultora».

- Al registrar una cuenta se elige su tipo; si no se cambia, es Estándar.
- Al editarla se puede cambiar de tipo.
- El listado incluye la columna **Tipo** y el filtro **Tipo de cuenta**.

Las cuentas que ya eran consultoras pasan a «Consultora» y las demás a «Estándar». Lo que puede hacer una consultora no cambia.

## A quién afecta

A los Administradores, que son quienes eligen y cambian el tipo. Los Propietarios trabajan igual que antes.

## Dónde se encuentra

En **Administración → Organización → Cuentas**.

## Qué conviene saber

- Una consultora con cuentas asignadas no puede cambiar de tipo: antes hay que dejar esas cuentas «Sin consultora».
- Una consultora no puede tener, a su vez, una consultora asignada. Se puede convertir una cuenta en consultora y quitarle la suya en el mismo guardado.
- Si aparece un error al guardar varios cambios a la vez, revisa la cuenta: algunos datos pueden haberse guardado.
- Renombrar, activar o desactivar una cuenta desde el asistente conserva su tipo y su consultora.
- Los enlaces guardados del listado filtrado por «Es consultora» dejan de filtrar así; hay que usar **Tipo de cuenta** y guardarlos de nuevo.
- Las integraciones existentes siguen funcionando igual y ahora reciben también el tipo de cuenta.
