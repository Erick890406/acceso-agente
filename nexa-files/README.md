# Nexa Files v2.9 — control de la PC de Erick vía Laragon

> **v2.9.0 — Fase visual premium (arrastrar y soltar)**
> - En **Compartir**, los archivos se **arrastran de un panel
>   al otro** (el panel destino se ilumina en ámbar) y la copia
>   entra en la misma cola con progreso de siempre. También se
>   pueden soltar archivos del escritorio sobre el panel de
>   esta computadora para subirlos.
> - En el **explorador**, arrastrar archivos desde el
>   escritorio o el Explorador de Windows muestra una pantalla
>   «Soltá los archivos para subirlos a esta carpeta» y los
>   sube en fila, con aviso al terminar.
> - Pulido general en toda la app: animación de entrada de las
>   tarjetas, botones y navegación con transiciones y foco
>   visible, barras de desplazamiento finas a juego y respeto
>   a «reducir movimiento» del sistema.
>
> **v2.8.0 — Compartir sin lenguaje técnico**
> - La pantalla **Compartir** ahora habla como la gente:
>   «Buscar computadoras cerca», tocar **Conectar**, y en la
>   otra PC comparar un **código de 6 dígitos** y tocar
>   **Permitir**. Nada de IPs ni tokens a mano: la búsqueda
>   recorre las redes locales de la PC y encuentra las demás
>   computadoras con Nexa Files (`whoami` público de solo
>   identidad), y el vínculo se aprueba entre las dos PCs
>   (`pair_request`/`pair_poll` públicos + decisión humana).
> - Al aprobar, la PC anfitriona crea una **clave de invitado
>   exclusiva para esa computadora** (aceptada por `token_ok`
>   junto a la principal) y la otra la guarda sola en su
>   servidor. En «¿Quién puede entrar a esta computadora?»
>   se ve la lista de invitados y se **revoca** el acceso con
>   un toque. Forma avanzada con código copiable y formulario
>   manual en la misma pantalla, por si la búsqueda no aplica.
>
> **v2.7.0 — Compartir entre PCs (panel doble)**
> - Nueva pantalla **Compartir** (`action=share_ui`): vincula
>   otra PC que corra Nexa Files (su dirección + su token, que
>   quedan guardados SOLO en este servidor, en
>   `peer-jobs/peers.json`, carpeta con acceso web denegado) y
>   copia archivos entre ambas desde el navegador, sin depender
>   del recurso compartido de Windows: **panel doble** con los
>   archivos de esta PC a un lado y los de la otra al otro.
> - Las transferencias corren en segundo plano con
>   `peer-worker.php`: cola secuencial, **progreso en vivo**,
>   **cancelación** (borra el parcial) y verificación de tamaño
>   al completar. API: `peers`, `peer_save`, `peer_delete`,
>   `peer_ping`, `peer_list`, `peer_enqueue`, `peer_jobs`,
>   `peer_job_cancel`, `peer_jobs_clear`. En esta versión se
>   copian archivos sueltos; las carpetas completas llegan en
>   la próxima.
>
> **v2.6.1 — Nada se rompe sin las dependencias opcionales**
> - La búsqueda global **ya no exige Everything**: si no está
>   instalado o no responde (o `es.exe` devuelve su «Error 8»),
>   Nexa Files usa la **búsqueda compatible** recorriendo las
>   unidades (tope de 25 s) y avisa en pantalla; con Everything
>   sigue siendo instantánea. `sysinfo` reporta su estado.
> - El paquete incluye TODO lo necesario: `es.exe`, iconos
>   Phosphor en `assets/`, `convert-worker.php` y el instalador
>   `instalar-nexa-files.ps1` (crea config/secret con token
>   aleatorio y revisa dependencias). FFmpeg sigue siendo
>   opcional (`winget install Gyan.FFmpeg`).
>
> **v2.6.0 — Compresor de imágenes + botón rápido A MP3**
> - Nueva pantalla **Imágenes** (`action=img_ui`), basada en la
>   herramienta OptiPhoto que aportó Erick: presets de calidad
>   (Baja 30 / Web 65 / Alta 85 / Original 100) + deslizador manual
>   5–100 %, formato de salida **WebP/JPEG/PNG**, ancho máximo,
>   lista por lote con resolución, tamaños y **% de ahorro** por
>   imagen y total. La compresión corre en el servidor con FFmpeg
>   (`run_ffmpeg_fileio`, sin cuelgues) y guarda `nombre_opt.<ext>`
>   junto a cada original. API: `img_compress` (POST, lote) e
>   `img_info`. Desde el explorador: botón **Comprimir** en cada
>   imagen y **Comprimir imágenes** en la barra Lote (las marcadas
>   llegan solas a la pantalla).
> - Botón **A MP3** en el explorador junto a cada video (y audio
>   no-MP3): un clic lo encola a MP3 en el Convertidor, con aviso
>   en pantalla. Verificado: foto 2400x1600 de 541 KB → WebP q65
>   ancho 1000: 25 KB (**−95,3 %**); JPEG q30: −68,9 %.
>
> **v2.5.3 — Corrección de cuelgues (sesión y FFmpeg)**
> - FFmpeg lanzado desde Apache con **tuberías** podía quedar
>   colgado al arrancar en Windows (la miniatura de «The Killer»
>   quedó viva 6 h y bloqueó la sesión de Erick: toda la app se
>   quedaba cargando). Ahora miniaturas, fotogramas y la conversión
>   directa usan `run_ffmpeg_fileio`: stdin desde `NUL` y salida a
>   archivos, igual que el trabajador de la cola (que nunca se
>   colgó), más `-nostdin` y `taskkill` duro al agotar el tiempo.
> - `session_write_close()` tras autenticar: una petición larga
>   (streaming, conversión) ya **no bloquea** el resto de páginas
>   del mismo navegador.
> - Verificado: miniatura nueva en 268 ms sin procesos vivos,
>   fotograma OK, y la portada responde en 53 ms con un video en
>   streaming abierto en la misma sesión.
>
> **v2.5.1 — Convertidor profesional (cola)**
> - Nueva pantalla **Convertidor** (`action=convert_ui`): cola de
>   trabajos estilo FormatFactory. Se agregan archivos (a mano, desde
>   la pantalla Multimedia de cada archivo, o **por lote** marcando
>   varios en el explorador + formato + «Convertir») y el trabajador
>   en segundo plano `convert-worker.php` los procesa **uno a uno**.
> - **Progreso animado en vivo**: barra con rayas animadas y % real
>   (el trabajador lee el `time=` del registro de FFmpeg y actualiza
>   el trabajo cada segundo; la página se refresca sola cada 1,2 s).
> - **Cancelar** cualquier trabajo, en cola o en curso (mata FFmpeg
>   y borra el parcial). Quitar trabajos terminados y «Limpiar
>   terminados». API: `media_enqueue` (POST, path o paths JSON),
>   `media_jobs`, `media_job_cancel`, `media_job_remove`,
>   `media_jobs_clear`, `media_job_log`.
> - v2.5.1 corrige el progreso por tubería (en Windows quedaba en
>   0): ahora se lee del registro de FFmpeg. Verificado en vivo:
>   progreso 0 → 3,5 → 4,1 → 5,2 → 6,6 → 9,3 % y cancelación OK.
>
> **v2.4.0 — Multimedia + rediseño Phosphor**
> - **FFmpeg/FFprobe integrados** (autodetección: WinGet Gyan.FFmpeg de
>   esta PC, `C:\ffmpeg`, Laragon, carpeta `tools\` o el PATH; rutas
>   forzables con `NEXA_FFMPEG` / `NEXA_FFPROBE` en config.php).
> - Pantalla **Multimedia** por archivo de video/audio: reproductor en el
>   navegador (streaming con Range, `media_stream`), información técnica
>   con ffprobe (`media_info`), miniatura/fotograma y forma de onda
>   (`media_thumb`, `media_frame`) y **conversión** (`media_convert`,
>   POST) a MP4, MP4 720p, WebM, GIF, MP3, M4A, WAV y OGG, con recorte
>   opcional (start/duration). El resultado queda junto al original con
>   sufijo `_nexa`.
> - **Rediseño visual completo** con los iconos **Phosphor** del paquete
>   de esta PC (`assets/phosphor/`: regular, fill y bold, copiados desde
>   `C:\laragon\www\canal_tv\phosphor`): encabezado fijo, navegación
>   con iconos, iconos por tipo de archivo, botones de acción uniformes
>   y estilo revisado en TODAS las pantallas (acceso, explorador,
>   editor, consola, registro, búsqueda y multimedia). Ninguna acción
>   es solo-icono: siempre lleva texto, así nada parece roto aunque una
>   fuente no cargue.
> - Instalación: reemplazar `index.php` y `config.php` (sin tocar
>   `secret.php`) y copiar la carpeta `assets\phosphor` (el script
>   `instalar-v2.4.ps1` lo hace todo en la PC, incluida la copia de
>   Phosphor y la verificación de FFmpeg).

---

## Historial


> **v2.3** — Los secretos (token y credenciales de Everything) se
> mudan a **`secret.php`**, un archivo que nunca viene en los paquetes
> de actualización. Instalación de esta versión (la última vez que se
> toca config.php):
> 1. Antes de reemplazar, abrí tu `config.php` actual y tené a mano
>    tus 3 valores (token, usuario y contraseña de Everything).
> 2. Reemplazá `index.php`, `config.php`, `.htaccess` y `README.md`.
> 3. Duplicá `secret.php.ejemplo`, renombrá la copia a `secret.php`
>    y pegá ahí tus 3 valores.
> 4. Recargá Nexa Files, entrá con tu token y probá la búsqueda
>    global (chronicles).
> Desde la v2.3, las actualizaciones son solo `index.php` y
> `secret.php` jamás se toca.

> **v2.2** — La API acepta también el encabezado
> `Authorization: Bearer <token>` (además de `X-Nexa-Token` y el
> parámetro `token`), que es la forma en que el conector seguro de
> Nexa presenta la credencial. Actualización: reemplaza **solo
> `index.php`**.

> **v2.1** — Nuevo **Editor de código** integrado (botón “Editor” o
> enlace “Código” en cada archivo): árbol de archivos, pestañas,
> resaltado de sintaxis (PHP/JS/HTML/CSS/JSON/Python/SQL), números de
> línea, buscar y reemplazar, auto-indentación, guardar con Ctrl+S y
> barra de estado. Actualización: reemplaza **solo `index.php`**.

Panel web en PHP que corre en el Laragon local de tu PC. Le permite a
Nexa, a través de **tu propio Chrome** (que sí puede ver `localhost`),
operar tus archivos y ejecutar comandos en tu PC.

## Actualización desde v1.x

Reemplaza **solo `index.php`**. Tu `config.php` actual sigue válido
(tu token no se toca): las opciones nuevas toman valores por defecto.
Si quieres ajustarlas (Everything, papelera, comandos), copia las
constantes nuevas desde el `config.php` de este paquete al tuyo.

## Qué sabe hacer (v2.0)

**Archivos**
- Listar unidades con espacio libre/total, navegar por todo el disco
- Leer y editar texto (hasta 5 MB), ver imágenes, descargar y subir
- Crear, renombrar/mover, copiar (recursivo), borrar definitivo
- **Papelera propia** (`C:\NexaPapelera`): borrado suave reversible
- **Zip / Unzip** de archivos y carpetas
- **Operaciones por lote**: marcar varios y copiar/mover/zipear/
  papelera/borrar de una vez, con pantallas propias (sin diálogos
  nativos del navegador)
- Hash MD5/SHA-256 de cualquier archivo

**Búsqueda — integrada con Everything**
- El buscador principal consulta **el índice de Everything** por su
  servidor HTTP, del lado del servidor (PHP → Everything en la misma
  PC): resultados instantáneos en toda la PC, sin depender del
  navegador. Configura la URL/usuario en `config.php` si hace falta;
  por defecto prueba `127.0.0.1:70` y `192.168.1.10:70`.
- Búsqueda interna de respaldo dentro de una carpeta (recursiva,
  más lenta, sin Everything).

**Sistema**
- **Consola de comandos**: ejecuta cmd de Windows (con carpeta y
  tiempo límite), salida completa. Se puede desactivar con
  `NEXA_ALLOW_EXEC` en `config.php`.
- Info del sistema: SO, host, PHP, usuario, espacio por unidad.
- **Registro de acciones**: todo lo que hace la API queda en
  `nexa-files.log`, visible desde el propio panel (“Registro”).

**API JSON** (token por cabecera `X-Nexa-Token` o parámetro `token`)
- `drives` · `sysinfo` · `list&ext=` · `read` · `download` · `view`
- `write` (texto o `content_b64`, con `append=1`) · `mkdir` · `copy`
- `rename` · `delete` (exige `confirm=1`) · `trash` · `upload`
- `zip` · `unzip` · `hash` · `search` (interna) · `esearch` (Everything)
- `exec` (POST: `cmd`, `cwd`, `timeout`) · `log`

## Seguridad (importante)

- El `.htaccess` limita el acceso a **esta misma PC** (127.0.0.1).
  No lo quites y **no abras puertos del router**: con el token y la
  consola habilitada, quien llegue a esta página controla tu PC.
- Everything también debe quedar solo en tu red local.
- Si el token se filtra: cámbialo en `config.php` y listo.
- Laragon apagado = acceso inexistente.

## Requisitos

- Laragon con Apache + PHP (extensión `zip` para comprimir).
- Everything abierto con su servidor HTTP habilitado (solo para la
  búsqueda global; sin él, el resto funciona igual).
