# Proyecto Puesto

Sistema integral para la administración de un puesto ganadero en el **Secano de Lavalle (Mendoza)** — crianza, sanidad y venta de bovinos, caprinos y equinos.  
Proyecto Final — **Instituto de Educación Superior N° 9-024 de Lavalle** (`DS-19 Práctica Profesionalizante II`).

## Arquitectura del Sistema

| Componente | Tecnología | Carpeta |
|---|---|---|
| Base de datos central | PostgreSQL 15+ (Supabase) | `database/` |
| Aplicación Web + API REST | PHP 8 POO + PDO + MVC + Bootstrap 5 | `web/` |
| Aplicación de Escritorio | Java Swing POO + MVC + SQLite | `desktop/` |
| Documentación y Diagramas | Markdown + PDF + DBML/DOT/PUML | `docs/` |

## Documentación y Guías de Despliegue

- **Documentación Formal (Alcance, RF/RNF, Casos de Uso, E-R y UML):** [`docs/DOCUMENTACION_PROYECTO.md`](docs/DOCUMENTACION_PROYECTO.md) · [`docs/DOCUMENTACION_PROYECTO.docx`](docs/DOCUMENTACION_PROYECTO.docx)
- **Guía de Despliegue Web (PHP + Supabase):** [`docs/DESPLIEGUE_WEB.md`](docs/DESPLIEGUE_WEB.md)
- **Guía de Despliegue Escritorio (Java + SQLite):** [`docs/DESPLIEGUE_ESCRITORIO.md`](docs/DESPLIEGUE_ESCRITORIO.md)
- **Visor Interactivo de Diagramas:** [`docs/visor_diagramas.html`](docs/visor_diagramas.html)
