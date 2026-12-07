<?php
$usuarioNav = usuarioActual();
$paginaActiva = basename($_SERVER['PHP_SELF'] ?? 'index.php');

$notifAdmin = 0;
if ($pdo && $usuarioNav && $usuarioNav['rol'] === 'Administrador') {
    $stNotif = $pdo->query("SELECT COUNT(*) FROM pedido WHERE estado IN ('Pendiente de pago', 'Pago en revisión')");
    $notifAdmin = (int)$stNotif->fetchColumn();
}

// Etiqueta contextual de actor según cada pantalla del Mockup oficial
$etiquetaActor = 'Visitante / Cliente';
if ($paginaActiva === 'login.php' || $paginaActiva === 'registro.php') {
    $etiquetaActor = 'Acceso al sistema';
} elseif ($usuarioNav) {
    $etiquetaActor = match ($usuarioNav['rol']) {
        'Administrador' => 'Administradora',
        'Cliente'       => 'Cliente registrado',
        'Repartidor'    => 'Repartidor',
        'Proveedor'     => 'Proveedor',
        default         => $usuarioNav['rol'],
    };
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($tituloPagina) ? e($tituloPagina) . ' — Amore' : 'Amore — Detalles Personalizados' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<header class="navbar no-print">
    <div class="container navbar-inner">
        <a href="index.php" class="brand">
            <img src="assets/img/logo-amore.png" alt="Amore Detalles Personalizados" class="brand-logo">
            <div class="brand-text">
                <strong>amore</strong>
                <span>DETALLES PERSONALIZADOS</span>
            </div>
        </a>

        <nav class="nav-links">
            <a href="index.php" class="<?= in_array($paginaActiva, ['index.php', 'catalogo.php'], true) ? 'active' : '' ?>">Catálogo</a>
            <a href="pedido_nuevo.php" class="<?= $paginaActiva === 'pedido_nuevo.php' ? 'active' : '' ?>">Personalizar</a>
            <?php if ($usuarioNav && $usuarioNav['rol'] === 'Cliente'): ?>
                <a href="registrar_anticipo.php" class="<?= $paginaActiva === 'registrar_anticipo.php' ? 'active' : '' ?>">Anticipo</a>
                <a href="mis_pedidos.php" class="<?= in_array($paginaActiva, ['mis_pedidos.php', 'cliente.php'], true) ? 'active' : '' ?>">Mis pedidos</a>
            <?php elseif ($usuarioNav && $usuarioNav['rol'] === 'Administrador'): ?>
                <a href="admin.php?tab=pedidos" class="<?= ($paginaActiva === 'admin.php' && ($_GET['tab'] ?? 'pedidos') !== 'contabilidad') ? 'active' : '' ?>">
                    Gestión de pedidos <?= $notifAdmin > 0 ? '<span class="badge">' . $notifAdmin . '</span>' : '' ?>
                </a>
                <a href="admin.php?tab=contabilidad" class="<?= ($paginaActiva === 'admin.php' && ($_GET['tab'] ?? '') === 'contabilidad') ? 'active' : '' ?>">
                    Balance financiero
                </a>
            <?php elseif ($usuarioNav && $usuarioNav['rol'] === 'Repartidor'): ?>
                <a href="repartidor.php" class="<?= $paginaActiva === 'repartidor.php' ? 'active' : '' ?>">Mis entregas</a>
            <?php elseif ($usuarioNav && $usuarioNav['rol'] === 'Proveedor'): ?>
                <a href="proveedor.php" class="<?= $paginaActiva === 'proveedor.php' ? 'active' : '' ?>">Pedidos de material</a>
            <?php endif; ?>
        </nav>

        <div class="nav-actions">
            <span class="role-indicator"><?= e($etiquetaActor) ?></span>
            <?php if ($usuarioNav): ?>
                <a href="logout.php" class="btn btn-outline"><?= e(explode(' ', $usuarioNav['nombre'])[0]) ?> · Salir</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline">Iniciar sesión</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if (!empty($_SESSION['flash_exito']) || !empty($_SESSION['flash_error']) || !empty($_SESSION['flash_aviso'])): ?>
<div class="container no-print" style="padding-top: 16px;">
    <?php if (!empty($_SESSION['flash_exito'])): ?>
        <div class="alert alert-success"><?= e($_SESSION['flash_exito']) ?></div>
        <?php unset($_SESSION['flash_exito']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="alert alert-error"><?= e($_SESSION['flash_error']) ?></div>
        <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_aviso'])): ?>
        <div class="alert alert-info"><?= e($_SESSION['flash_aviso']) ?></div>
        <?php unset($_SESSION['flash_aviso']); ?>
    <?php endif; ?>
</div>
<?php endif; ?>
