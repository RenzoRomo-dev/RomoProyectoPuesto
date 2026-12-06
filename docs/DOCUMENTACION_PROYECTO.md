# Documentación del Proyecto — Sistema de Gestión "Puesto"

**Institución:** Instituto de Educación Superior N° 9-024 de Lavalle  
**Espacio Curricular:** DS-19 Práctica Profesionalizante II  
**Caso de Uso:** Administración integral de puesto ganadero (Web PHP + Escritorio Java Swing)  
**Alumno/a:** Pedro Renzo Romo  
**Docente:** Sergio Esteban Teran  
**Fecha:** Diciembre 2026  

---

## 1. Introducción y Contexto Real

El proyecto **Puesto** surge como respuesta a una necesidad concreta de un criadero de animales ubicado en la zona desértica del **Secano de Lavalle, provincia de Mendoza**. En estos puestos rurales, el trabajo diario de cría y comercialización de ganado (**bovinos/vacas, caprinos/cabras y equinos/caballos**) suele registrarse en cuadernos o planillas sueltas, dificultando conocer con exactitud el stock real, el historial sanitario y a quién, cuándo, con qué peso y a qué precio se vendió cada animal.

Además, la zona presenta dos condicionantes reales que definen la arquitectura del sistema:
1. **Conectividad intermitente:** en el puesto rural la conexión a internet es inestable o inexistente durante la jornada de trabajo, por lo que la aplicación de escritorio debe operar **100% offline** sobre una base local y sincronizarse automáticamente con el servidor central cuando vuelve la red.
2. **Operatoria presencial en efectivo:** las ventas se concretan en el lugar y los compradores abonan en **efectivo** (dado que quienes atienden el puesto son personas mayores acostumbradas a ese medio de pago). Por esa razón, la versión actual registra operaciones en efectivo sin comprobantes bancarios, dejando contemplado el soporte de transferencias como mejora futura.

---

## 2. Alcance del Proyecto

### 2.1 Alcance actual (incluido en esta entrega)
- **Mismo caso de uso en dos plataformas sincronizadas:**
  - **Aplicación Web (HTML5 + Bootstrap 5 + PHP 8 POO/MVC):** pensada para administración general, aprobación de cuentas, configuración de precios base, consultas e historial desde cualquier navegador con internet, además de exponer la **API REST JSON** de sincronización.
  - **Aplicación de Escritorio (Java Swing POO/MVC + SQLite):** pensada para la PC del puesto en el campo; funciona sin internet guardando todo localmente y sincroniza en segundo plano con la nube (Supabase PostgreSQL vía API PHP).
- **Gestión de usuarios y control de acceso por roles:** `ADMIN`, `PUESTERO` y `VETERINARIO`, con auto-registro privado y cola de aprobación (`PENDIENTE` → `ACTIVO`).
- **Gestión de stock animal:** alta, edición, búsqueda por caravana/especie/estado/vacunación y baja por muerte (borrado lógico).
- **Control sanitario exclusivo del veterinario:** registro individual o por lote de vacunaciones, cálculo de próxima dosis para vacunas recurrentes, actualización automática del estado de salud del animal y alertas de vencimiento.
- **Ventas por lote en efectivo e historial:** selección múltiple de animales disponibles, bloqueo por sanidad si faltan vacunas al día, autocálculo de precios según especie/edad/peso, registro del comprador (nombre y DNI/CUIT), cotización USD del día, congelamiento histórico en `detalle_ventas` y anulación lógica (devolviendo los animales a `DISPONIBLE`).
- **Precios base y guía externa gratuita:** panel donde el Administrador configura el precio por kg de bovino/caprino y tarifa fija de chivito, comparando en vivo contra APIs gratuitas (`dolarapi.com` y `USDA AMS Datamart`).

### 2.2 Fuera de alcance actual (proyección futura)
- **Registro y verificación de pagos por transferencia bancaria:** en una segunda etapa se prevé sumar el campo `medio_pago` (`EFECTIVO | TRANSFERENCIA`), número de comprobante y estado de acreditación para compradores que abonen de forma electrónica.
- **Ampliación del catálogo de especies:** la tabla `especies` ya está normalizada para incorporar nuevas especies (por ejemplo ovinos o porcinos) sin cambiar el código.
- **Exportación de reportes:** generación de planillas CSV/PDF de balances mensuales e inventarios de caravanas.

---

## 3. Roles y Reglas de Negocio

### 3.1 Matriz de permisos por rol

| Módulo / Acción | ADMIN | PUESTERO | VETERINARIO |
|---|---|---|---|
| Gestión y aprobación de usuarios | **CRUD** | — | — |
| Configuración de precios base | **CRUD** | Lectura | — |
| Animales (alta, edición, baja por muerte) | **CRUD** | **CRUD** | Lectura |
| Vacunaciones y estado de salud | Lectura | Lectura | **CRUD (propios)** |
| Ventas por lote, anulación e historial | **CRUD** | **CRUD** | — |

### 3.2 Reglas de negocio principales
1. **Primer usuario Administrador:** si la tabla `usuarios` está vacía, la primera persona que se registra obtiene automáticamente rol `ADMIN` y estado `ACTIVO`. Los registros posteriores quedan `PENDIENTE` hasta que un administrador los habilite.
2. **Peso obligatorio según especie:** la tabla `especies` define `requiere_peso = TRUE` para **Bovino** y **Caprino**, y `FALSE` para **Equino** (los caballos no se venden por kilo).
3. **Reglas de cotización y ventas:**
   - **Bovinos y Caprinos adultos (≥ 12 meses):** `peso_kg × precio_kg` configurado por el Administrador.
   - **Chivitos (Caprino < 12 meses):** precio fijo por unidad configurado por el Administrador (por defecto `$70.000 ARS`), sin importar el peso.
   - **Equinos (Caballos):** venta por unidad con ingreso manual del precio.
4. **Bloqueo por sanidad:** no se puede vender un animal muerto ni un animal que no tenga vacunación vigente al día.
5. **Congelamiento histórico de ventas:** `detalle_ventas` guarda `edad_meses_venta`, `peso_kg_venta` y `precio_unitario_ars` del instante de la venta para que no cambien con el paso del tiempo ni al actualizar precios base.
6. **Borrado lógico y detección de doble venta:** ninguna operación borra filas físicamente (`deleted_at`); además, el índice único `ux_detalle_animal` impide vender el mismo animal dos veces (por ejemplo, una venta offline en el puesto y otra online en la web).

---

## 4. Requerimientos del Sistema

### 4.1 Requerimientos Funcionales (RF)

| Código | Requerimiento | Descripción |
|---|---|---|
| **RF-01** | Autenticación y sesión | Permitir ingreso con correo y contraseña en Web (sesión PHP) y Escritorio (online o cache offline Bcrypt). |
| **RF-02** | Auto-registro y aprobación | Asignar rol `ADMIN` al primer usuario; dejar los siguientes como `PENDIENTE` para aprobación/cambio de rol por el Administrador. |
| **RF-03** | Gestión de animales | Registrar, editar, buscar por caravana y dar de baja por muerte a bovinos, caprinos y equinos. |
| **RF-04** | Validación de peso por especie | Exigir peso en kg mayor a 0 (hasta 2500 kg) en bovinos y caprinos; permitir peso nulo en equinos. |
| **RF-05** | Control sanitario exclusivo | Permitir únicamente al `VETERINARIO` aplicar vacunas (individual o por lote) y actualizar el estado de salud del animal. |
| **RF-06** | Recurrencia y alertas de vacunas | Calcular fecha de próxima dosis según vacuna/especie y mostrar alertas (vencidas, 1 semana, 1 mes). |
| **RF-07** | Bloqueo de venta por sanidad | Impedir concretar la venta de animales muertos o sin esquema de vacunación vigente. |
| **RF-08** | Venta por lote en efectivo | Registrar en una transacción atómica una venta con 1 o más animales, comprador, DNI/CUIT opcional y precios congelados. |
| **RF-09** | Anulación de ventas | Permitir anular una venta (soft delete) revirtiendo automáticamente los animales vendidos a `DISPONIBLE`. |
| **RF-10** | Precios base configurables | Permitir al `ADMIN` definir el precio por kg de bovino/caprino adulto y el valor fijo del chivito. |
| **RF-11** | Guía de cotizaciones por API | Consultar gratis Dólar Oficial/Mayorista (`dolarapi.com`) y precios internacionales de carne en USD (`USDA AMS Datamart`) con respaldo offline. |
| **RF-12** | Sincronización offline/online | Ejecutar en Java un hilo en segundo plano (`SyncWorker`) con `PING`, `PUSH` (LWW + `SAVEPOINT`) y `PULL` incremental. |

### 4.2 Requerimientos No Funcionales (RNF)

| Código | Categoría | Especificación |
|---|---|---|
| **RNF-01** | Arquitectura y Paradigma | Patrón **MVC** estricto y **POO** consistente en ambas aplicaciones (Web PHP y Escritorio Java). |
| **RNF-02** | Disponibilidad Offline | La app de escritorio debe operar sin conexión a internet sobre SQLite en modo `WAL` sin bloquear la interfaz Swing (EDT). |
| **RNF-03** | Seguridad de credenciales | Contraseñas hasheadas con **Bcrypt costo 12** (salt aleatorio incluido), compatibles entre PHP (`$2y$`) y Java (`$2a$`). |
| **RNF-04** | Seguridad Web y API | Sesiones `HttpOnly` + `SameSite=Lax`, tokens **CSRF** en formularios, tokens **HMAC-SHA256** para la API y **RLS** en Supabase. |
| **RNF-05** | Integridad de datos | Validación por **Expresiones Regulares (Regex)** en PHP y Java, sentencias preparadas (PDO/JDBC), FK `ON DELETE RESTRICT` y triggers SQL. |
| **RNF-06** | Usabilidad | Interfaz Web responsiva con **Bootstrap 5** y paleta sobria descansada a la vista en Web y Java Swing. |
| **RNF-07** | Costo cero en APIs | Uso exclusivo de APIs públicas gratuitas sin clave paga (`dolarapi.com` y `USDA AMS Datamart`). |

---

## 5. Cumplimiento de la Consigna (DS-19 Práctica Profesionalizante II)

| Requisito del PDF | Implementación en Web (HTML + PHP) | Implementación en Escritorio (Java + Swing) |
|---|---|---|
| Mismo caso de uso real en ambas apps | Gestión integral del Puesto (Lavalle, Mendoza) | Mismo caso de uso sincronizado vía API REST |
| Base de datos ≥ 4 tablas + E-R (PK, FK, cardinalidad) | **7 tablas** en PostgreSQL/Supabase (`schema.sql`) | Mismas **7 tablas** en SQLite local + `sync_estado` |
| Operaciones CRUD completas | CRUD de Usuarios, Animales, Vacunaciones, Ventas, Precios | CRUD local offline en `PuestoDao.java` |
| JOIN multitabla y consultas anidadas | JOIN de 5 tablas + `EXISTS`/`NOT EXISTS`/`LATERAL` + 7 vistas | JOINs y subconsultas correlacionadas en `PuestoDao.java` |
| Uso de API | Consume `dolarapi.com` + `USDA AMS` y expone `ApiSyncController` | Consume la API REST JSON PHP desde `SyncWorker` |
| Encriptación de datos sensibles | `password_hash(..., PASSWORD_BCRYPT, cost=12)` + HMAC-SHA256 | `jBCrypt` compatible (`$2y$` ⇄ `$2a$`) |
| Bootstrap 5 completo (Web) | Grid, Navbar por rol, Cards, Tables, Collapse, Alerts, JS local | — |
| GUI con librería Swing (Escritorio) | — | `VentanaLogin`, `VentanaPrincipal` + FlatLaf |
| POO (Encapsulamiento, Herencia, Abstracción, Polimorfismo) | `EntidadBase` abstracta → `Usuario`, `Animal`, `Vacunacion` + `toArray()` | `EntidadBase` abstracta → `Usuario`, `Animal`, `Vacunacion` + `toJson()` |
| Patrón MVC y paradigma consistente | `modelo/`, `vista/`, `controlador/`, `Router` POO desde `index.php` | `modelo/`, `vista/`, `controlador/`, `Main.java` |
| Login, sesiones/cookies y Regex | `Session` (`HttpOnly`, CSRF) + `Validador` Regex | Login online/offline + `Validador` (`java.util.regex.Pattern`) |
| Comentarios técnicos en el código | Comentarios claros en clases, métodos y SQL | Comentarios claros en clases, métodos y SQL |

---

## 6. Arquitectura General, APIs y Sincronización

```
┌─────────────────────────────────┐         HTTP / JSON (SyncWorker c/ 20s)         ┌───────────────────────────────────┐
│   APP ESCRITORIO (Java Swing)   │  ─────────────────────────────────────────────► │       APP WEB + API (PHP 8)       │
│  - VentanaLogin / Principal     │   ?r=api_ping / api_login / push / pull         │  - Router -> Controladores MVC    │
│  - PuestoControlador / Validador│ ◄─────────────────────────────────────────────  │  - Bootstrap 5 (Vistas HTML)      │
│  - PuestoDao ──► SQLite (.db)   │          Token HMAC-SHA256 + LWW                │  - DolarApiClient (Dolar + USDA)  │
└─────────────────────────────────┘                                                 └──────────────────┬────────────────┘
                                                                                                       │ PDO + SSL (Singleton)
                                                                                                       ▼
                                                                                    ┌───────────────────────────────────┐
                                                                                    │  SUPABASE (PostgreSQL 15+ + RLS)  │
                                                                                    │  7 tablas · triggers · 7 vistas   │
                                                                                    └───────────────────────────────────┘
```

### 6.1 Conector Local vs. Conector Online y Doble Canal de Sincronización
- **Escritorio (Offline-First):** `ConexionSqlite.java` implementa el patrón Singleton sobre JDBC (`sqlite-jdbc`) creando `.runtime/puesto_local.db` con `PRAGMA foreign_keys = ON` y `PRAGMA journal_mode = WAL`. La app trabaja siempre sobre SQLite aunque se corte internet.
- **Web (Nube):** `Database.php` implementa Singleton sobre PDO PostgreSQL con `sslmode=require`, `ATTR_EMULATE_PREPARES = false` y propagación de contexto (`app.current_user_id` y `app.current_user_rol`) para RLS.
- **Cuando vuelve internet (`SyncWorker.java` cada 20 s):**
  1. **Canal directo JDBC (`PuestoDao.sincronizarDirectoConSupabase()`):** si la PC tiene `.env` con credenciales de Supabase, sincroniza directo SQLite ⇄ Supabase usando `postgresql.jar` + SSL.
  2. **Canal API REST PHP (`ApiSyncController.php`):** además consulta `api_ping` para actualizar cotizaciones y, si la PC no tiene `.env` local de BD, sube y descarga cambios por HTTP/JSON usando token `HMAC-SHA256`.

### 6.2 APIs externas gratuitas utilizadas
- **DolarAPI (`dolarapi.com/v1/dolares/oficial` y `mayorista`):** cotización del dólar oficial y mayorista en ARS, con caché local de 15 minutos en `.runtime/dolar_cache.json`.
- **USDA AMS Datamart (`mpr.datamart.ams.usda.gov`):** API pública gratuita y sin clave del Departamento de Agricultura de EE.UU.:
  - **Reporte `2453` (Bovino):** valor de referencia en USD por 100 lb de res vacuna convertido a USD/kg vivo estimado.
  - **Reporte `2649` (Rumiantes menores ovino/caprino):** utilizado como guía internacional en USD para caprinos (ya que no existe mercado concentrador ni API pública en Argentina para carne caprina).
  - Si no hay internet, el sistema utiliza valores de respaldo locales sin interrumpir la operación.

---

## 7. Modelo de Datos (7 Tablas)

1. **`usuarios`**: `id (PK UUID)`, `nombre`, `email (UK)`, `password_hash`, `rol`, `estado (PENDIENTE|ACTIVO|INACTIVO)`, `creado_por (FK -> usuarios)`.
2. **`especies`**: `id (PK UUID fijo)`, `nombre (Bovino|Caprino|Equino)`, `requiere_peso`, `descripcion`.
3. **`configuracion_precios`**: `clave (PK)`, `valor_numerico`, `descripcion`, `actualizado_por (FK -> usuarios)`.
4. **`animales`**: `id (PK UUID)`, `caravana (UK)`, `especie_id (FK)`, `usuario_id (FK)`, `sexo`, `fecha_nacimiento`, `peso_kg`, `estado`, `estado_salud`, `fecha_baja`.
5. **`vacunaciones`**: `id (PK UUID)`, `animal_id (FK)`, `veterinario_id (FK)`, `vacuna`, `es_recurrente`, `fecha_aplicacion`, `proxima_dosis`, `estado_salud_resultante`.
6. **`ventas`**: `id (PK UUID)`, `usuario_id (FK)`, `fecha`, `comprador`, `comprador_doc`, `cotizacion_usd`, `estado (COMPLETADA|ANULADA)`.
7. **`detalle_ventas`**: `id (PK UUID)`, `venta_id (FK)`, `animal_id (FK UNIQUE)`, `edad_meses_venta`, `peso_kg_venta`, `precio_unitario_ars`.

Todas las tablas operativas incorporan `created_at`, `updated_at` (resolución de conflictos Last-Write-Wins), `server_updated_at` (cursor de descarga vía trigger `fn_touch_server_ts()`) y `deleted_at` (borrado lógico).

### Diagrama de Clases UML (resumen)
- **Abstracta:** `EntidadBase` (`id`, `createdAt`, `updatedAt`, `deletedAt`, `toArray()` / `toJson()`).
- **Entidades:** `Usuario`, `Animal`, `Vacunacion`.
- **DAOs:** `UsuarioDao`, `AnimalDao`, `VacunacionDao`, `VentaDao`, `ConfiguracionPreciosDao` (Web) y `PuestoDao` (Escritorio).
- **Controladores y Servicios:** `Router`, `AuthController`, `DashboardController`, `AnimalController`, `VacunacionController`, `VentaController`, `PrecioController`, `ApiSyncController`, `Session`, `Validador`, `Uuid`, `ApiToken`, `DolarApiClient` (Web) y `PuestoControlador`, `SyncWorker`, `Validador` (Escritorio).

---

## 8. Seguridad y Despliegue

- **Encriptación:** Bcrypt costo 12 con salt aleatorio integrado; tokens de API firmados con `HMAC-SHA256`; RLS habilitado en todas las tablas de Supabase revocando acceso a `anon` y `authenticated` y operando con el rol dedicado `puesto_app`.
- **Despliegue Web:** ver guía detallada en [`docs/DESPLIEGUE_WEB.md`](DESPLIEGUE_WEB.md).
- **Despliegue Escritorio:** ver guía detallada en [`docs/DESPLIEGUE_ESCRITORIO.md`](DESPLIEGUE_ESCRITORIO.md).
