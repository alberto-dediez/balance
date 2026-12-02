---
title: "Más seguridad en la plataforma"
date: "2026-12-02 16:19"
category: security
summary: "Exportaciones, archivos de la biblioteca, sesiones, códigos de verificación y recuperación de contraseña quedan más protegidos."
plan: 2026-12-02-security-hardening
manual: security-hardening.pdf
techManual: security-hardening.tech.md
published: true
---

## Qué cambia

La plataforma refuerza su seguridad en nueve puntos. No hay pantallas nuevas ni nada que configurar, pero algunos cambios se notan en el día a día.

- **Exportar usuarios.** El botón Exportar de Seguridad → Organización → Usuarios es solo para Administradores. Propietarios y Usuarios verán un aviso de acceso denegado.
- **Archivos de la biblioteca.** Las imágenes (PNG, JPEG, GIF, WebP, AVIF, BMP), los PDF, los vídeos, el audio y los textos planos se siguen viendo en el navegador. Cualquier otro tipo, incluidos los documentos HTML y las imágenes SVG, se descarga en lugar de abrirse.
- **Editar un archivo.** Solo se puede abrir su edición si tienes permiso para editarlo. Un Usuario solo edita los archivos que ha subido él mismo.
- **Contraseña.** Al cambiarla o recuperarla se cierran las demás sesiones abiertas con tu usuario; la actual continúa.
- **Códigos de verificación.** Tanto el de la verificación en dos pasos como el que recibe un firmante tienen ahora un máximo de 10 intentos por hora. Al superarlo aparece «Demasiados intentos. Por favor espere.».
- **Firma de documentos.** Un documento ya firmado no vuelve a firmarse; el firmante ve la página «Este documento ya ha sido firmado».
- **Recuperar contraseña.** Hay un límite de correos de recuperación: 3 por hora por usuario y 5 cada 15 minutos por conexión.
- **Hojas de cálculo.** En las exportaciones, los textos que empiezan por =, +, - o @ se muestran como texto y no se ejecutan como fórmulas.

## A quién afecta

A Administradores, Propietarios, Usuarios y firmantes, cada uno en los puntos indicados arriba.

## Qué conviene saber

- Al activarse el cambio se cierran una vez todas las sesiones: cada persona tendrá que iniciar sesión de nuevo.
- Las integraciones con la API ya no mantienen sesión: cada petición debe llevar su clave.
- Los archivos HTML y SVG subidos antes siguen en la biblioteca, pero ahora se descargan con el botón Descargar.
- Los límites de intentos también afectan a la persona legítima: si alguien prueba repetidamente con tu usuario, tendrás que esperar una hora o pedir ayuda a un Administrador.
- Si eres Propietario y necesitas la lista de tus usuarios, pídesela a un Administrador.
