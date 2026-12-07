<?php
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Administrador']);

$idPedido = (int)($_GET['id_pedido'] ?? 0);
$st = $pdo->prepare("
    SELECT p.*, u.nombre_completo AS cliente_nombre, u.telefono AS cliente_tel, z.nombre_zona
    FROM pedido p
    INNER JOIN usuario u ON p.id_cliente = u.id_usuario
    INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
    WHERE p.id_pedido = ?
");
$st->execute([$idPedido]);
$pedido = $st->fetch();
if (!$pedido) {
    die('Pedido no encontrado.');
}

$stItems = $pdo->prepare("
    SELECT dp.*, pr.codigo, pr.nombre AS producto_nombre
    FROM detalle_pedido dp
    INNER JOIN producto pr ON dp.id_producto = pr.id_producto
    WHERE dp.id_pedido = ?
");
$stItems->execute([$idPedido]);
$items = $stItems->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comanda <?= e($pedido['codigo_pedido']) ?> — Taller Amore</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body style="padding: 24px 12px;">
<div class="container" style="max-width: 720px;">
    <div class="no-print mb-3" style="display: flex; justify-content: space-between;">
        <a href="admin.php?tab=pedidos" class="btn btn-outline btn-sm">Volver a Gestión de pedidos</a>
        <button onclick="window.print()" class="btn btn-primary btn-sm">Imprimir comanda (1 clic)</button>
    </div>

    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid var(--amore-border); padding-bottom: 14px;">
            <div class="brand">
                <img src="assets/img/logo-amore.png" alt="Logo Amore" class="brand-logo" style="width: 48px; height: 48px;">
                <div>
                    <span class="eyebrow">ORDEN DE PREPARACIÓN · TALLER AMORE</span>
                    <h2 class="serif-title" style="font-size: 1.45rem;">Comanda <?= e($pedido['codigo_pedido']) ?></h2>
                </div>
            </div>
            <div style="text-align: right;">
                <strong>Entrega: <?= formatoFecha($pedido['fecha_entrega']) ?></strong><br>
                <span class="badge"><?= e($pedido['horario_entrega']) ?></span>
            </div>
        </div>

        <h4 class="serif-title mt-3 mb-2">1. Detalles a elaborar y especificaciones</h4>
        <?php foreach ($items as $it): ?>
            <div style="padding: 12px 14px; border: 1px solid var(--amore-border); border-radius: 8px; margin-bottom: 10px; background: var(--amore-bg);">
                <strong>[<?= e($it['codigo']) ?>] <?= (int)$it['cantidad'] ?>x <?= e($it['producto_nombre']) ?></strong>
                <div style="margin-top: 4px; color: var(--amore-primary); font-weight: 600;">
                    Personalización: <?= e($it['personalizacion']) ?>
                </div>
                <?php if (!empty($it['imagen_referencia_url'])): ?>
                    <div class="mt-2"><a href="<?= e($it['imagen_referencia_url']) ?>" target="_blank" style="color: var(--amore-primary); text-decoration: underline;">Ver imagen de referencia adjunta</a></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="blush-note mt-3">
            <strong>MENSAJE PARA TARJETA DE EMPAQUE GRATUITA:</strong><br>
            «<?= e($pedido['mensaje_tarjeta']) ?>»
        </div>

        <h4 class="serif-title mt-3 mb-2">2. Datos de entrega</h4>
        <div style="font-size: 0.92rem; line-height: 1.65;">
            <strong>Modalidad:</strong> <?= e($pedido['modalidad_entrega']) ?> (<?= e($pedido['nombre_zona']) ?>)<br>
            <strong>Destinatario:</strong> <?= e($pedido['nombre_destinatario']) ?> — Tel.: <?= e($pedido['telefono_destinatario']) ?><br>
            <strong>Dirección:</strong> <?= e($pedido['direccion_entrega']) ?><br>
            <?php if ($pedido['referencia_entrega']): ?>
                <strong>Referencia:</strong> <?= e($pedido['referencia_entrega']) ?><br>
            <?php endif; ?>
            <strong>Cliente solicitante:</strong> <?= e($pedido['cliente_nombre']) ?> (<?= e($pedido['cliente_tel']) ?>)
        </div>
    </div>
</div>
</body>
</html>
