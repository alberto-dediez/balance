---
title: "Carpetas excluidas de la copia de seguridad del sistema"
date: "2026-12-02 14:02"
category: improvement
summary: "La copia de seguridad del sistema puede dejar fuera carpetas con información temporal o regenerable, para ahorrar espacio y tiempo sin dejar de copiar todo lo demás."
plan: 2026-12-02-system-backup-excluded-directories
manual: system-backup-excluded-directories.pdf
techManual: system-backup-excluded-directories.tech.md
published: true
---

## Qué cambia

La copia de seguridad del sistema ya no tiene que guardar todo lo que hay en las carpetas de documentos. El equipo técnico puede indicar carpetas concretas que se dejan fuera, por ejemplo las que contienen información temporal o que la plataforma puede volver a generar. Todo lo demás, incluidas las carpetas que se creen en el futuro, se sigue copiando como hasta ahora.

## A quién afecta

A los Super administradores, que ven la pantalla **Copias de seguridad** y reciben los avisos cuando una copia falla o termina con errores. El resto de usuarios no nota ningún cambio. No hay pantalla para configurarlo: las carpetas excluidas las decide y las activa el equipo técnico.

## Dónde se ve

En el menú lateral, **Seguridad → Auditoría → Copias de seguridad**. La columna «Ficheros copiados» deja de contar los documentos de las carpetas excluidas.

## Qué conviene saber

- Desde la siguiente copia diaria, los documentos de una carpeta excluida dejan de copiarse.
- Si la carpeta ya se había copiado antes, esas copias antiguas se eliminan en esa misma pasada, sin esperar los tres meses habituales. El borrado no se puede deshacer, aunque al quitar la exclusión los documentos se vuelven a copiar.
- En una recuperación del sistema, los documentos de una carpeta excluida no se vuelven a colocar, porque la copia ya no los tiene.
- Solo se pueden excluir carpetas completas, no documentos sueltos ni tipos de documento.
- Si la exclusión está mal indicada (coincide con una carpeta copiada entera, la contiene o está fuera del proyecto), la copia aparece como «Completada con errores»: la información de la base de datos se guarda, pero no se copia ni se borra ningún documento, y los Super administradores reciben un aviso.
- Si no se pueden borrar las copias antiguas, la copia también aparece «Completada con errores». No se pierde nada y la siguiente copia diaria lo vuelve a intentar.
- Si la limpieza de copias antiguas está desactivada, los documentos excluidos no se borran de la copia: solo se dejan de tener en cuenta.
- Al activar la copia propia de la biblioteca, las copias de sus archivos que hizo la copia del sistema también se borran en la siguiente pasada.

Si ves el aviso «La copia de seguridad del sistema ha fallado» y la causa puede ser una exclusión, comunícalo al equipo técnico para que revise las carpetas excluidas.
