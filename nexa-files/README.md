# Nexa Files — los archivos de tu PC, por web y API

Componente de la suite **Acceso Agente**: un explorador de archivos en
PHP que corre en tu servidor local (ej. Laragon en Windows) y le da a
tu agente acceso completo y con token a tus unidades.

## Qué hace (v2.6.1)

- Explorar, leer, crear, editar, renombrar y borrar archivos (con
  papelera), subir y descargar, operaciones por lote y ZIP
- Editor de código en el navegador (resaltado, buscar/reemplazar)
- Consola de comandos y API JSON con token para el agente
- **Búsqueda global en toda la PC**: instantánea con Everything
  (voidtools); **sin Everything usa la búsqueda compatible** de
  Windows (más lenta, con aviso en pantalla). Nunca se rompe.
- **Multimedia con FFmpeg** (opcional): reproducir video/audio en el
  navegador (streaming), información técnica, miniaturas y fotogramas
- **Convertidor profesional con cola**: trabajos en segundo plano
  (uno a uno, como FormatFactory), progreso animado en vivo,
  cancelar en cualquier momento. Formatos: MP4, MP4 720p, WebM,
  GIF, MP3, M4A, WAV, OGG
- **Compresor de imágenes** estilo OptiPhoto: presets de calidad
  (30/65/85/100%) + deslizador, salida WebP/JPEG/PNG, ancho máximo,
  por lote, con % de ahorro por imagen
- Botón **A MP3** de un clic junto a cada video en el explorador
- Interfaz con iconos **Phosphor** (incluidos en `assets/`)

## Requisitos

**Obligatorio:** Windows + un servidor local con PHP 8.x
(Laragon recomendado; sirve XAMPP/WAMP ajustando la ruta).

**Opcionales (la app funciona sin ellos, con menos funciones):**

| Dependencia | Para qué | Si falta | Cómo instalarla |
|---|---|---|---|
| Everything (voidtools) | Búsqueda global instantánea | Búsqueda compatible (lenta, con aviso) | Gratis en voidtools.com; dejalo abierto para que indexe |
| FFmpeg | Multimedia, convertidor y compresor de imágenes | Esas pantallas avisan que no está; el resto funciona | `winget install Gyan.FFmpeg` |

`es.exe` (la CLI oficial de Everything) **ya viene incluido** en
esta carpeta; solo hace falta que Everything esté instalado y
abierto para la búsqueda instantánea.

## Instalación

Opción fácil: ejecutá `instalar-nexa-files.ps1` (copia todo a
`C:\laragon\www\nexa-files`, crea `config.php` y `secret.php` desde
los ejemplos con un token aleatorio, y revisa las dependencias).

A mano:

1. Copiá esta carpeta a tu servidor local
   (ej. `C:\laragon\www\nexa-files\`).
2. Copiá `config.php.ejemplo` como `config.php` y
   `secret.php.ejemplo` como `secret.php`, y poné TU token en
   `secret.php`. **secret.php nunca se comparte ni se sube.**
3. Abrí `http://localhost/nexa-files/` y entrá con tu token.

## Seguridad

- El `.htaccess` incluido limita el acceso a esta PC, tu red local
  y el rango de Tailscale (100.64.0.0/10). No lo quites ni abras
  puertos del router: Nexa Files da acceso total a tus archivos a
  quien tenga el token.
- `media-jobs/` y `media-cache/` llevan su propio `.htaccess` de
  denegación total: no los borres.
- Todo lo multimedia se procesa **localmente** con FFmpeg; nada se
  sube a ningún servidor externo.

Sin credenciales reales en este paquete: solo código y ejemplos.
