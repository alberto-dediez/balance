---
title: "Suplantación de usuarios más controlada y sin firma"
date: "2026-12-03 13:05"
category: security
summary: "Cada instalación decide quién puede suplantar a otros usuarios, y mientras se suplanta no se puede firmar ni cambiar sus claves de acceso."
plan: 2026-12-03-impersonacion-de-usuarios
manual: impersonacion-de-usuarios.pdf
techManual: impersonacion-de-usuarios.tech.md
published: true
---

## Qué cambia

Suplantar a un usuario sirve para ver la plataforma como la ve esa persona y darle soporte. Ahora tiene reglas más claras:

- **Quién puede hacerlo** depende de la configuración de cada instalación: solo super administradores (lo habitual), también administradores, o nadie. Un administrador autorizado no puede suplantar a administradores ni a super administradores.
- **A quién no se puede suplantar:** a uno mismo, a usuarios eliminados ni a usuarios de una cuenta inactiva.
- **Sin firmas en nombre de otro.** Mientras suplantas no puedes abrir documentos para firmar, usar códigos de verificación, firmar ni solicitar firmas.
- **Sin cambios en sus accesos.** Tampoco puedes cambiar la contraseña, gestionar el segundo factor ni crear tokens de API.
- **Constancia.** El inicio y el fin de la suplantación, y los cambios hechos mientras dura, incluidas las tareas que terminan más tarde, quedan anotados con tu nombre.

## A quién afecta

A super administradores y administradores. A los firmantes se les garantiza que nadie firma suplantándoles.

## Dónde está

La acción «Suplantar» está en Seguridad → Organización → Usuarios. Las anotaciones se consultan en Seguridad → Auditoría → Registro.

## Qué conviene saber

- El inicio y el fin de la suplantación aparecen solo en el Registro, no en el «Histórico» del usuario.
- Con «Cambiar de cuenta» tampoco se puede firmar, aunque sí solicitar firmas.
- La persona suplantada no recibe ningún aviso.
- Si la sesión caduca sin salir de la suplantación, el final no queda anotado.
- Solo se anotan los cambios, no lo que se consulta.
