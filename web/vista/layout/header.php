<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;

// Recupera el usuario autenticado, el mensaje flash pendiente y la ruta actual para renderizar la barra superior.
$usuario = Session::usuario();
$flash   = Session::getFlash();
$ruta    = $_GET['r'] ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Validador::h($titulo ?? 'Sistema Puesto') ?> — Gestión de Puesto</title>
    <!-- Bootstrap 5.3 CSS servido localmente para Apache en Lubuntu (offline-ready) -->
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Paleta sobria, mate y descansada a la vista (tonos piedra, pizarra, salvia y bronce apagado) */
        :root {
            --puesto-bg: #e6eaef;
            --puesto-surface: #f4f6f8;
            --puesto-header: #e8ecf1;
            --puesto-border: #cbd3dc;
            --puesto-slate: #2b343d;
            --puesto-steel: #4e5d6c;
            --puesto-sage: #3a6351;
            --puesto-bronze: #8a653b;
            --puesto-terracotta: #884444;
            --puesto-text: #2b323a;
            --puesto-muted: #5f6975;
        }
        body.bg-light {
            background-color: var(--puesto-bg) !important;
            color: var(--puesto-text) !important;
            font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
        }
        .navbar.bg-dark {
            background-color: var(--puesto-slate) !important;
            border-bottom: 1px solid #1f262d;
        }
        .card {
            background-color: var(--puesto-surface) !important;
            border: 1px solid var(--puesto-border) !important;
            border-radius: 8px;
        }
        .card.border-success {
            border-left: 4px solid var(--puesto-sage) !important;
        }
        .card.border-warning {
            border-left: 4px solid var(--puesto-bronze) !important;
        }
        .card.border-dark {
            border-left: 4px solid var(--puesto-slate) !important;
        }
        .card-header {
            background-color: var(--puesto-header) !important;
            color: var(--puesto-text) !important;
            border-bottom: 1px solid var(--puesto-border) !important;
            font-weight: 600;
        }
        .card-header.bg-success {
            background-color: var(--puesto-sage) !important;
            color: #f4f6f8 !important;
        }
        .card-header.bg-dark {
            background-color: var(--puesto-slate) !important;
            color: #f4f6f8 !important;
        }
        .card-header.bg-white {
            background-color: var(--puesto-header) !important;
            color: var(--puesto-text) !important;
        }
        .table {
            --bs-table-bg: #f7f8fa;
            --bs-table-striped-bg: #eff2f6;
            --bs-table-hover-bg: #e4eae7;
            border-color: #dde2e8;
            color: var(--puesto-text);
        }
        .table-light {
            --bs-table-bg: #e1e6ec !important;
            color: #334155 !important;
        }
        .table-primary, .table-success {
            --bs-table-bg: #dce6e1 !important;
            color: var(--puesto-text) !important;
        }
        .btn-success {
            background-color: var(--puesto-sage) !important;
            border-color: #325646 !important;
            color: #f4f6f8 !important;
        }
        .btn-success:hover {
            background-color: #2f5243 !important;
            border-color: #284639 !important;
        }
        .btn-primary {
            background-color: var(--puesto-steel) !important;
            border-color: #43505d !important;
            color: #f4f6f8 !important;
        }
        .btn-primary:hover {
            background-color: #404d59 !important;
            border-color: #36414b !important;
        }
        .btn-dark {
            background-color: var(--puesto-slate) !important;
            border-color: #232b32 !important;
            color: #f4f6f8 !important;
        }
        .text-success {
            color: var(--puesto-sage) !important;
        }
        .text-primary {
            color: var(--puesto-steel) !important;
        }
        .text-warning-emphasis {
            color: var(--puesto-bronze) !important;
        }
        .badge.bg-success {
            background-color: var(--puesto-sage) !important;
            color: #f4f6f8 !important;
        }
        .badge.bg-primary {
            background-color: var(--puesto-steel) !important;
            color: #f4f6f8 !important;
        }
        .badge.bg-warning {
            background-color: #dfd3c3 !important;
            color: #5c4022 !important;
            border: 1px solid #c8b69e;
        }
        .badge.bg-dark, .badge.bg-secondary {
            background-color: var(--puesto-steel) !important;
            color: #f4f6f8 !important;
        }
        .alert-success {
            background-color: #dde7e2 !important;
            border-color: #b8ccc2 !important;
            color: #264236 !important;
        }
        .form-control, .form-select {
            background-color: #fafbfd;
            border-color: #c5cdd6;
            color: var(--puesto-text);
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: var(--puesto-sage);
            box-shadow: 0 0 0 0.2rem rgba(58, 99, 81, 0.16);
        }
        /* Estilo visual fiel a la referencia para el módulo de checkboxes de vacunación */
        .vacuna-ficha-box {
            background-color: #ffffff;
            border: 1.5px solid #cbd3dc;
            border-radius: 8px;
            padding: 1rem 1.25rem;
        }
        .vacuna-ficha-header {
            font-size: 0.98rem;
            color: #1f2937;
            border-bottom: 1px dashed #cbd3dc;
            padding-bottom: 0.6rem;
            margin-bottom: 0.9rem;
        }
        .vacuna-check-card {
            display: inline-flex;
            align-items: center;
            gap: 0.65rem;
            cursor: pointer;
            padding: 0.45rem 0.75rem;
            border-radius: 6px;
            border: 1px solid #dde3ea;
            background-color: #f8fafc;
            transition: all 0.15s ease;
            user-select: none;
        }
        .vacuna-check-card:hover {
            border-color: #16a34a;
            background-color: #f0fdf4;
        }
        .vacuna-check-input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .vacuna-check-cuadro {
            width: 34px;
            height: 34px;
            border: 2.5px solid #1e293b;
            border-radius: 4px;
            background-color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: all 0.15s ease;
        }
        .vacuna-check-cuadro svg {
            width: 28px;
            height: 28px;
            stroke: #16a34a;
            stroke-width: 3.4;
            fill: none;
            stroke-linecap: round;
            stroke-linejoin: round;
            opacity: 0;
            transform: scale(0.75);
            transition: all 0.15s ease;
        }
        .vacuna-check-input:checked + .vacuna-check-cuadro {
            border-color: #16a34a;
            background-color: #f0fdf4;
        }
        .vacuna-check-input:checked + .vacuna-check-cuadro svg {
            opacity: 1;
            transform: scale(1);
        }
        .vacuna-check-input:focus-visible + .vacuna-check-cuadro {
            box-shadow: 0 0 0 0.22rem rgba(22, 163, 74, 0.25);
        }
    </style>
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<!-- Barra de navegación principal adaptada dinámicamente al rol del usuario autenticado -->
<?php if ($usuario !== null): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php?r=dashboard">Puesto Lavalle</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuPrincipal">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $ruta === 'dashboard' ? 'active' : '' ?>" href="index.php?r=dashboard">Inicio / Stock</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_starts_with($ruta, 'animales') ? 'active' : '' ?>" href="index.php?r=animales">Animales</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_starts_with($ruta, 'vacunaciones') ? 'active' : '' ?>" href="index.php?r=vacunaciones">Sanidad / Vacunas</a>
                </li>
                <?php if (in_array($usuario['rol'], ['ADMIN', 'PUESTERO'], true)): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $ruta === 'ventas' ? 'active' : '' ?>" href="index.php?r=ventas">Ventas</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $ruta === 'ventas_historial' ? 'active' : '' ?>" href="index.php?r=ventas_historial">Historial Ventas</a>
                </li>
                <?php endif; ?>
                <?php if ($usuario['rol'] === 'ADMIN'): ?>
                <li class="nav-item">
                    <a class="nav-link <?= str_starts_with($ruta, 'precios') ? 'active' : '' ?>" href="index.php?r=precios">Precios Base</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_starts_with($ruta, 'usuarios') ? 'active' : '' ?>" href="index.php?r=usuarios">Usuarios</a>
                </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center text-light small">
                <span class="me-3">
                    <?= Validador::h($usuario['nombre']) ?>
                    <span class="badge bg-secondary ms-1"><?= Validador::h($usuario['rol']) ?></span>
                </span>
                <a href="index.php?r=logout" class="btn btn-outline-light btn-sm">Salir</a>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<!-- Contenedor principal del contenido de cada vista y alerta flash descartable si existe -->
<main class="container my-4 flex-grow-1">
    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= Validador::h($flash['tipo']) ?> alert-dismissible fade show" role="alert">
            <?= Validador::h($flash['mensaje']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>
