# Nexa Files — los archivos de tu PC, por web y API

Componente de la suite **Acceso Agente**: un explorador de archivos en
PHP que corre en tu servidor local (ej. Laragon en Windows) y le da a tu
agente acceso completo y con token a tus unidades:

- Explorar, leer, crear, editar, renombrar y borrar archivos (con papelera)
- Editor de código en el navegador (resaltado, pestañas, buscar/reemplazar)
- Consola de comandos y API JSON con token para el agente
- Búsqueda global en toda la PC integrando Everything (voidtools)

## Instalación
1. Copiá esta carpeta a tu servidor local (ej. `C:\laragon\www\nexa-files\`).
2. Copiá `config.php.ejemplo` como `config.php` y `secret.php.ejemplo`
   como `secret.php`, y completá en `secret.php` tu token y, si usás
   Everything con contraseña, tus credenciales. **secret.php nunca se
   comparte.**
3. Restringí el acceso con `.htaccess` a tu red local y al rango de
   Tailscale (100.64.0.0/10) si vas a entrar por la red privada.

Sin credenciales reales en este paquete: solo código y ejemplos.
