---
title: "Exportaciones: permisos revisados por dentro"
date: "2026-12-02 14:14"
category: security
summary: "Se refuerza y unifica la comprobación de permisos al exportar a hoja de cálculo, sin cambios en lo que cada perfil puede descargar."
plan: 2026-12-02-export-authorization-hydra-contract
manual: export-authorization-hydra-contract.pdf
techManual: export-authorization-hydra-contract.tech.md
published: true
---

## Qué cambia

Hemos revisado por dentro cómo la plataforma decide si puedes exportar unos datos a hoja de cálculo. Para ti no cambia nada: las pantallas, los botones «Exportar» y los permisos son los mismos que ya conocías. Ahora la comprobación sigue un único criterio en todos los listados exportables, y además se verifica que quien pide la exportación tiene permiso sobre la cuenta con la que está trabajando.

## A quién afecta

- **Administradores:** pueden exportar datos de cualquier cuenta, en los listados donde ya tenían permiso. Si actúan dentro de otra cuenta (impersonación), las exportaciones que inicien se refieren a esa cuenta.
- **Propietarios y Usuarios:** solo pueden exportar datos de la cuenta con la que están trabajando, y únicamente en los listados que ya les muestran el botón «Exportar».

## Dónde se encuentra

En los botones «Exportar» de los listados de la plataforma. El proceso es el de siempre: abres el listado, eliges columnas y formato en la pantalla de exportación y confirmas. El fichero se prepara en segundo plano y recibes un correo con el enlace de descarga.

## Qué conviene saber

- Nadie puede descargar datos de una cuenta que no es la suya, ni siquiera con un enlace copiado.
- Los permisos se comprueban al pedir la exportación y de nuevo cuando se prepara el fichero.
- Si tu perfil no puede exportar un listado, la pantalla de exportación te deniega el acceso.
- Si ves el mensaje «No se ha podido iniciar la exportación.», la plataforma ha rechazado la petición, por ejemplo porque no tienes permiso sobre esos datos. Vuelve al listado y revisa los filtros; si crees que deberías poder exportar, consulta con un Administrador.
