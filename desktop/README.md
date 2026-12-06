# Proyecto Puesto

Sistema integral para administrar un Puesto (crianza de animales para venta y consumo).
Proyecto final — Instituto de Educación Superior N° 9-024 de Lavalle.

## Arquitectura

| Componente | Tecnología | Rama | Carpeta |
|---|---|---|---|
| Base de datos principal | Supabase (PostgreSQL) | `main` | `database/` |
| Documentación (E-R, diseño) | Markdown | `main` | `docs/` |
| App Web + API REST de sincronización | PHP 8 POO + PDO + MVC + Bootstrap 5 | `web-php` | `web/` |
| App de Escritorio offline | Java Swing POO + MVC + SQLite | `desktop-java` | `desktop/` |

## Ramas y worktrees

```
Desktop/
├── proyectoPuesto/          -> rama main          (docs, SQL compartido)
├── proyectoPuesto-web/      -> rama web-php       (app web PHP)
└── proyectoPuesto-desktop/  -> rama desktop-java  (app Java Swing)
```

Lo compartido (SQL, documentación) se modifica **sólo en `main`** y se incorpora a
cada rama con `git merge main`.

Diseño completo: [docs/fase1_diseno.md](docs/fase1_diseno.md)
