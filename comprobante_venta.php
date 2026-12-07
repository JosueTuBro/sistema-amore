<?php
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Cliente', 'Administrador']);

$idPedido = (int)($_GET['id_pedido'] ?? 0);
$st = $pdo->prepare("
    SELECT p.*, u.nombre_completo AS cliente_nombre, u.correo AS cliente_correo, u.telefono AS cliente_tel,
           z.nombre_zona
    FROM pedido p
    INNER JOIN usuario u ON p.id_cliente = u.id_usuario
    INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
    WHERE p.id_pedido = ?
");
$st->execute([$idPedido]);
$pedido = $st->fetch();

if (!$pedido || ($usuario['rol'] === 'Cliente' && (int)$pedido['id_cliente'] !== $usuario['id_usuario'])) {
    die('Pedido no encontrado o sin autorización.');
}

// RN-07 / RN-10: El comprobante de venta solo se habilita cuando el pago fue aprobado
$stPago = $pdo->prepare("SELECT * FROM pago_comprobante WHERE id_pedido = ? AND estado_pago = 'Aprobado' ORDER BY id_pago DESC LIMIT 1");
$stPago->execute([$idPedido]);
$pagoAprobado = $stPago->fetch();

if (!$pagoAprobado) {
    die('El comprobante de venta se emite únicamente cuando el pago ha sido verificado y aprobado (RN-10).');
}

$stItems = $pdo->prepare("
    SELECT dp.*, pr.codigo, pr.nombre AS producto_nombre
    FROM detalle_pedido dp
    INNER JOIN producto pr ON dp.id_producto = pr.id_producto
    WHERE dp.id_pedido = ?
");
$stItems->execute([$idPedido]);
$items = $stItems->fetchAll();

$stSumaPagos = $pdo->prepare("SELECT COALESCE(SUM(monto_pagado), 0) FROM pago_comprobante WHERE id_pedido = ? AND estado_pago = 'Aprobado'");
$stSumaPagos->execute([$idPedido]);
$totalAbonado = (float)$stSumaPagos->fetchColumn();
$saldoPendiente = max(0, (float)$pedido['total'] - $totalAbonado);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprobante <?= e($pagoAprobado['nro_comprobante_venta']) ?> — Amore</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body style="padding: 28px 14px;">
<div class="container" style="max-width: 780px;">
    <div class="no-print mb-3" style="display: flex; justify-content: space-between;">
        <a href="<?= $usuario['rol'] === 'Administrador' ? 'admin.php?tab=pedidos' : 'mis_pedidos.php' ?>" class="btn btn-outline btn-sm">Volver</a>
        <button onclick="window.print()" class="btn btn-primary btn-sm">Imprimir / Guardar PDF</button>
    </div>

    <div class="card" style="padding: 36px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; border-bottom: 1px solid var(--amore-border); padding-bottom: 18px;">
            <div class="brand">
                <img src="assets/img/logo-amore.png" alt="Logo Amore" class="brand-logo">
                <div class="brand-text">
                    <strong>amore</strong>
                    <span>DETALLES PERSONALIZADOS</span>
                </div>
            </div>
            <div style="text-align: right;">
                <span class="badge">COMPROBANTE DE VENTA INTERNO</span>
                <div style="font-size: 1.25rem; font-weight: 700; color: var(--amore-text); margin-top: 6px;">
                    N° <?= e($pagoAprobado['nro_comprobante_venta']) ?>
                </div>
                <div class="text-muted" style="font-size: 0.82rem;">Emisión: <?= formatoFecha($pagoAprobado['fecha_verificacion'], true) ?></div>
            </div>
        </div>

        <div class="grid-2 mt-3" style="font-size: 0.9rem;">
            <div>
                <strong>Cliente:</strong> <?= e($pedido['cliente_nombre']) ?><br>
                <strong>Correo:</strong> <?= e($pedido['cliente_correo']) ?><br>
                <strong>Teléfono:</strong> <?= e($pedido['cliente_tel']) ?>
            </div>
            <div>
                <strong>Código de pedido:</strong> <?= e($pedido['codigo_pedido']) ?><br>
                <strong>Modalidad:</strong> <?= e($pedido['modalidad_entrega']) ?> (<?= e($pedido['nombre_zona']) ?>)<br>
                <strong>Fecha de entrega:</strong> <?= formatoFecha($pedido['fecha_entrega']) ?> (<?= e($pedido['horario_entrega']) ?>)
            </div>
        </div>

        <div class="table-wrap mt-3">
            <table class="amore-table">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Detalle y personalización</th>
                        <th>Cant.</th>
                        <th>P. Unit.</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><?= e($it['codigo']) ?></td>
                            <td>
                                <strong><?= e($it['producto_nombre']) ?></strong><br>
                                <small class="text-muted"><?= e($it['personalizacion']) ?></small>
                            </td>
                            <td><?= (int)$it['cantidad'] ?></td>
                            <td><?= formatoBs($it['precio_unitario']) ?></td>
                            <td><strong><?= formatoBs($it['subtotal_item']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="grid-2 mt-3" style="align-items: end;">
            <div style="font-size: 0.85rem; color: var(--amore-muted);">
                <strong>Dedicatoria en tarjeta gratuita:</strong> «<?= e($pedido['mensaje_tarjeta']) ?>»<br>
                <strong>Método de pago verificado:</strong> <?= e($pagoAprobado['metodo_pago']) ?><br>
                <strong>Dirección:</strong> Calle René Moreno #245 — Santa Cruz de la Sierra<br>
                <em>Generado el <?= date('d/m/Y H:i') ?> (Hora de Bolivia).</em>
            </div>
            <div style="background: var(--amore-bg); padding: 16px; border-radius: 10px; border: 1px solid var(--amore-border);">
                <div class="summary-line"><span>Subtotal</span><strong><?= formatoBs($pedido['subtotal']) ?></strong></div>
                <div class="summary-line"><span>Descuento</span><strong>-<?= formatoBs($pedido['descuento']) ?></strong></div>
                <div class="summary-line"><span>Envío</span><strong><?= formatoBs($pedido['costo_envio']) ?></strong></div>
                <div class="summary-line total"><span>Total del pedido</span><strong><?= formatoBs($pedido['total']) ?></strong></div>
                <div class="summary-line"><span>Anticipo aprobado</span><strong><?= formatoBs($totalAbonado) ?></strong></div>
                <div class="summary-line"><span>Saldo restante</span><strong><?= formatoBs($saldoPendiente) ?></strong></div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
