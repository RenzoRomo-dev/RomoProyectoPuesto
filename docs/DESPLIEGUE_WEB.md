# Guía de Despliegue — Aplicación Web (PHP 8 + Supabase)

Esta guía explica qué se necesita y cómo instalar/ejecutar la aplicación web de **Proyecto Puesto** tanto en local como en servidor.

---

## 1. Requisitos previos

- **PHP 8.1 o superior** (verificado con PHP 8.5).
- **Extensiones PHP habilitadas en `php.ini`:**
  - `pdo_pgsql` (conector obligatorio para PostgreSQL / Supabase).
  - `openssl` (necesaria para conexión SSL con Supabase y consultas HTTPS a `dolarapi.com` y `USDA AMS`).
  - `mbstring` (recomendada para textos con tildes y ñ; la app tiene respaldo si falta).
- **Servidor Web:** Apache 2.4+ (XAMPP / WAMP / Lubuntu Apache) o el servidor integrado de PHP para pruebas rápidas (`php -S`).
- **Base de datos en la nube:** Cuenta gratuita en **Supabase** (PostgreSQL 15+).

> **Nota para Windows:** si descargaste PHP portable, copiá `php.ini-development` como `php.ini` en la carpeta de PHP y descomentá `;extension_dir = "ext"`, `;extension=pdo_pgsql` y `;extension=openssl`.

---

## 2. Configurar la Base de Datos en Supabase

1. Ingresá al **SQL Editor** de tu proyecto en Supabase.
2. Ejecutá el archivo completo [`database/schema.sql`](../database/schema.sql) para crear las **7 tablas**, índices, funciones, triggers y las 7 vistas.
3. Ejecutá [`database/roles_app.sql`](../database/roles_app.sql) para crear el rol limitado `puesto_app` y sus políticas RLS (si vas a usar un usuario dedicado en lugar de `postgres`).

---

## 3. Configurar Variables de Entorno (`.env`)

1. En la carpeta `web/`, copiá el archivo `.env.example` con el nombre `.env`.
2. Completá tus credenciales reales de Supabase y una clave secreta para tokens:

```env
DB_HOST=db.tu-proyecto.supabase.co
DB_PORT=5432
DB_NAME=postgres
DB_USER=postgres
DB_PASS=tu_password_de_supabase
DB_SSLMODE=require

APP_SECRET=cambia-esta-clave-larga-y-aleatoria
APP_TIMEZONE=America/Argentina/Mendoza
```

> **Importante:** nunca subas el archivo `.env` a GitHub (está bloqueado en `.gitignore`).

---

## 4. Ejecutar en Local (pruebas)

Abrí una terminal dentro de la carpeta `web/` y ejecutá:

```bash
php -S localhost:8080
```

Luego abrí en tu navegador: `http://localhost:8080/index.php`.

### Primer ingreso
1. Al abrir el sistema con la tabla `usuarios` vacía, te lleva automáticamente a la pantalla de registro.
2. El **primer usuario** que se registra queda automáticamente como **ADMIN** y **ACTIVO**.
3. Los siguientes usuarios quedan en estado **PENDIENTE** hasta que el Administrador los apruebe desde el menú **Usuarios**.

---

## 5. Despliegue en Servidor Web (Apache / Render / Docker)

- **Apache / Lubuntu:** apuntá el `DocumentRoot` a la carpeta `web/`, habilitá `mod_rewrite` y `AllowOverride All`, y verificá permisos de escritura en `web/.runtime/` (donde se guarda el caché de cotizaciones `dolar_cache.json`).
- **Docker / Render:** el repositorio incluye `Dockerfile` en `web/` listo para construir el servicio PHP + Apache configurando las variables de entorno desde el panel del hosting.
