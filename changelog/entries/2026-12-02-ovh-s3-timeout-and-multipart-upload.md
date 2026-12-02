---
title: "Archivos grandes en el almacén en la nube"
date: "2026-12-02 17:02"
category: fix
summary: "Los archivos muy grandes se envían al almacén en la nube por trozos y con más tiempo de espera, para que no fallen por tardar demasiado."
plan: 2026-12-02-ovh-s3-timeout-and-multipart-upload
manual: ovh-s3-timeout-and-multipart-upload.pdf
techManual: ovh-s3-timeout-and-multipart-upload.tech.md
published: true
---

## Qué cambia

Los archivos muy grandes podían fallar al guardarse en el almacén en la nube porque el envío tardaba demasiado. Por ejemplo, un solo archivo de varios cientos de megas podía dejar la copia de seguridad del sistema en «Completada con errores». Ahora cada envío dispone de más tiempo y los archivos de más de 100 MB se mandan en trozos de 64 MB. Si falla un trozo, se vuelve a intentar solo ese envío.

## A quién afecta

A quienes suben archivos a la biblioteca y a los Super administradores, que revisan las copias de seguridad. Solo se aplica cuando el equipo técnico ha elegido el almacén en la nube compatible con esta mejora para la biblioteca o para sus copias. No cambia lo que se guarda en el propio servidor o en Google Drive.

## Dónde se ve

No hay pantallas, botones ni opciones nuevas. El resultado de la copia del sistema se consulta en **Seguridad → Auditoría → Copias de seguridad**: en «Estado» debe poner «Completada».

## Qué conviene saber

- Un archivo solo se da por guardado cuando han llegado todos sus trozos.
- Cada envío dispone de hasta 10 minutos. Con una conexión del servidor muy lenta puede no bastar; el equipo técnico puede ampliar el plazo.
- Si un archivo grande acaba fallando, la próxima vez se envía desde el principio.
- El máximo por archivo en el almacén pasa de 5 GB a unos 640 GB. El tamaño máximo que se puede subir desde el navegador no cambia.
- Si el servidor se detiene a mitad de un envío, pueden quedar restos ocupando espacio, que limpia el equipo técnico.
