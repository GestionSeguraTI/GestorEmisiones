# AFS

Aplicación Laravel independiente para agencias, zonas, ejecutivos, cotizaciones, historial y cobros AFS.

## Propiedad de datos

- La conexión predeterminada es `mysql`, configurada con `DB_*` para apuntar a la base AFS. Las operaciones propias de la aplicación se ejecutan allí.
- `core` es una conexión de lectura para usuarios, roles, permisos y productos administrados por SGGS Core.
- Las cotizaciones AFS guardan en AFS referencias numéricas a producto/plan Core. La aplicación debe validar esas referencias desde los servicios; no crea claves foráneas entre bases.
- El producto y sus tablas de configuración pertenecen a Core. La configuración de flujo del cotizador AFS y las plantillas documentales viven en este proyecto.
- Los usuarios se consultan desde Core. Esta aplicación conserva su propia sesión y formulario de login.

## Requisitos

- PHP y extensiones requeridas por Laravel 10 y los paquetes del proyecto.
- Composer.
- Node.js/npm.
- Bases `core` y `afs` accesibles. La conexión de Core debe tener permisos de lectura para los modelos centrales; AFS requiere permisos de lectura y escritura sobre su esquema.

## Instalación local

```bash
composer install
cp .env.example .env
php artisan key:generate
npm ci
```

Configura en `.env` `DB_*` para AFS y `CORE_DB_*` para Core. `DB_CONNECTION=mysql` deja AFS como conexión predeterminada. No copies el `.env` de SGGS Core.

Las migraciones de este proyecto están en `database/migrations` y modifican solo AFS. Ejecuta los comandos Laravel habituales sin `--database=core`:

```bash
php artisan migrate:status
php artisan migrate
```

Core debe tener previamente sus tablas de usuarios, permisos, productos y planes. Este proyecto no migra ni escribe esas tablas. El nombre `mysql` en Laravel identifica AFS; `core` es la conexión de lectura.

## Puertos locales

Terminal PHP:

```bash
php artisan serve --host=127.0.0.1 --port=8001
```

Terminal Vite:

```bash
npm run dev
```

La aplicación PHP usa `http://127.0.0.1:8001` y Vite usa `127.0.0.1:5174`. El archivo `.env.example` configura ambos puertos. Para producción, compila los recursos con `npm run build`; el servidor Vite de desarrollo no es un servicio de producción.

## Archivos

El directorio `storage` es propio de AFS y se inicializa localmente. Los archivos del SGGS actual no se copian automáticamente. Configura el disco y migra los archivos que deban conservarse antes de poner esta aplicación en operación.
