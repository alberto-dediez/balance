---
title: "Los envíos cortados al almacén en la nube se repiten solos"
date: "2026-12-04 09:30"
category: fix
summary: "Si el almacén en la nube corta un envío, la plataforma lo repite sola antes de darlo por fallido, sin que tengas que hacer nada."
plan: 2026-12-04-ovh-s3-request-timeout-retry
manual: ovh-s3-request-timeout-retry.pdf
techManual: ovh-s3-request-timeout-retry.tech.md
published: true
---

## Qué cambia

El almacén en la nube a veces corta un envío porque deja de recibir datos durante un rato. Es un fallo pasajero, pero hasta ahora uno solo de esos cortes podía dejar un archivo grande sin copiar y la copia de seguridad del sistema terminaba en «Completada con errores». Ahora la plataforma vuelve a enviarlo sola:

- Los archivos de hasta 100 MB se vuelven a enviar enteros.
- En los archivos más grandes, que viajan en trozos, se repite solo el trozo que ha fallado y el envío continúa donde iba.

## A quién afecta

A quienes suben archivos a la biblioteca y a los Super administradores, que revisan las copias de seguridad. Solo se aplica cuando el equipo técnico ha elegido el almacén en la nube compatible con esta mejora para la biblioteca o para sus copias. No cambia lo que se guarda en el propio servidor o en Google Drive.

## Dónde se ve

No hay pantallas, botones ni opciones nuevas. El resultado de la copia del sistema se consulta en **Seguridad → Auditoría → Copias de seguridad**: en «Estado» debe poner «Completada».

## Qué conviene saber

- Los intentos se acaban: si el almacén sigue sin responder, el envío se da por fallido, como antes.
- Cuando el almacén va mal, el aviso de fallo puede tardar más en llegar.
- Si un archivo grande acaba fallando, la próxima vez se envía desde el principio.
- Un error permanente, como un acceso mal configurado, seguirá fallando y debe resolverlo el equipo técnico.
- La plataforma no indica en ninguna pantalla que un envío haya necesitado repetirse.
