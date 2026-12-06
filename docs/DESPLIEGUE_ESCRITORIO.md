# Guía de Despliegue — Aplicación de Escritorio (Java Swing + SQLite)

Esta guía detalla los requisitos y pasos para compilar y ejecutar la aplicación de escritorio **offline-first** pensada para la PC del puesto rural.

---

## 1. Requisitos previos

- **Java JDK 17 o superior** (`javac` y `java` disponibles en el `PATH`).
- **Librerías `.jar` necesarias** (NO requiere PHP instalado en la PC del puesto):
  1. `sqlite-jdbc.jar` — Conector JDBC para la base de datos local SQLite.
  2. `slf4j-api.jar` y `slf4j-nop.jar` — Dependencia de logging que requiere `sqlite-jdbc`.
  3. `postgresql.jar` — Conector JDBC para la sincronización directa opcional contra Supabase si se configura `.env`.
  4. `jbcrypt.jar` — Verificación de contraseñas Bcrypt en modo offline.
  5. `flatlaf.jar` — Tema visual moderno y descansado para Swing.

> **Aclaración importante:** la aplicación de escritorio **no necesita PHP instalado**. Cuando no hay internet guarda todo localmente en `.runtime/puesto_local.db`. Al volver la conexión, `SyncWorker` sincroniza automáticamente por **doble canal**: directo con Supabase vía `postgresql.jar` (si hay `.env` local) o vía HTTP/JSON contra el servidor web PHP (`ApiSyncController`).

---

## 2. Forma rápida de ejecutar (Windows)

Dentro de la carpeta `desktop/`, ejecutá:

```bat
ejecutar_escritorio.bat
```

Este script hace automáticamente todo:
1. Crea las carpetas ocultas `.runtime/lib` y `.runtime/classes`.
2. Descarga desde Maven Central los `.jar` requeridos si aún no están en `.runtime/lib`.
3. Compila `modelo/*.java`, `controlador/*.java`, `vista/*.java` y `Main.java`.
4. Inicia la aplicación Swing (`Main`).

---

## 3. Compilación y ejecución manual (Windows o Linux)

Si ya tenés los `.jar` en `.runtime/lib/`:

**En Windows:**
```bat
javac -encoding UTF-8 -cp ".runtime\lib\*" -d ".runtime\classes" modelo\*.java controlador\*.java vista\*.java Main.java
java -cp ".runtime\classes;.runtime\lib\*" Main
```

**En Linux:**
```bash
javac -encoding UTF-8 -cp ".runtime/lib/*" -d ".runtime/classes" modelo/*.java controlador/*.java vista/*.java Main.java
java -cp ".runtime/classes:.runtime/lib/*" Main
```

---

## 4. Configurar la URL de sincronización

Por defecto `SyncWorker` apunta a la URL configurada en `URL_API_DEFAULT` o a la variable de entorno `PUESTO_API_URL` (por ejemplo `http://localhost:8080/index.php` si estás probando la web en tu misma PC, o la URL pública del servidor web).

- **Primer uso en una PC nueva:** iniciá sesión al menos una vez con internet para que descargue tu usuario (con su hash Bcrypt), los animales, vacunaciones y precios base a SQLite.
- **Uso sin internet:** una vez sincronizado, podés cerrar la red y seguir cargando animales, vacunas y ventas en efectivo sin bloqueos. Al volver internet, el hilo `SyncWorker` sube y descarga los cambios automáticamente cada 20 segundos.
