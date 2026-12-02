---
title: "Copia de seguridad del sistema"
date: "2026-11-30 16:33"
category: feature
summary: "Cada noche la plataforma puede guardar una copia cifrada de su información y de sus documentos, y los Super administradores ven si ha ido bien y reciben un aviso cuando falla."
plan: 2026-11-30-copia-de-seguridad
manual: copia-de-seguridad.pdf
techManual: copia-de-seguridad.tech.md
published: true
---

## Qué cambia

La plataforma puede hacer ahora una copia diaria, automática y cifrada de lo necesario para recuperarse si se pierde o se estropea la información. Incluye todos los datos registrados, las claves internas que hacen falta para aprovecharlos y los documentos guardados fuera de la biblioteca, como los de firma o los adjuntos del asistente. De los documentos solo se copian cada día los nuevos y los modificados.

Los archivos de la biblioteca siguen a cargo de su propia copia de seguridad, si está activada. Si no lo está, esta copia solo incluye los guardados en el propio servidor; los que estén en un almacén externo no quedan copiados.

## A quién afecta y dónde está

Los **Super administradores** disponen de la pantalla **Seguridad → Auditoría → Copias de seguridad**, con la fecha, la duración, el estado y los recuentos de cada copia, y la posibilidad de filtrar por estado. Si una copia falla o termina con errores, reciben un aviso en sus notificaciones de la plataforma (no por correo electrónico), siempre que las notificaciones internas estén activadas. El resto de perfiles no ve cambios.

La pantalla es solo de consulta: no permite lanzar, descargar, recuperar ni eliminar copias.

## Qué conviene saber

- El equipo técnico tiene que activar el servicio. Mientras esté desactivado, la pantalla lo indica.
- La copia se programa a partir de las 4:30 UTC.
- Se conservan las copias de la información de los últimos 14 días y la primera correcta de cada mes durante 3 meses; la última correcta nunca se elimina. Estos plazos se pueden cambiar.
- Un documento modificado sustituye a su copia anterior. Si desaparece, su copia se conserva 3 meses desde que se detecta.
- Los archivos de importaciones y exportaciones no se incluyen salvo que el equipo técnico los añada.
- Recuperar información es tarea del equipo técnico, y lo registrado después de la copia elegida no está en ella. Si echas algo en falta, avisa cuanto antes.
