<?php
/**
 * 04 · Registrar anticipo — Pantalla dedicada fiel al Mockup (CU06 / RN-23)
 */
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Cliente', 'Administrador']);
$tituloPagina = 'Registra tu anticipo';

$idPedido = (int)($_GET['id_pedido'] ?? $_POST['id_pedido'] ?? 0);

if ($idPedido > 0) {
    $sql = $usuario['rol'] === 'Administrador'
        ? "SELECT * FROM pedido WHERE id_pedido = ? LIMIT 1"
        : "SELECT * FROM pedido WHERE id_pedido = ? AND id_cliente = ? LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->execute($usuario['rol'] === 'Administrador' ? [$idPedido] : [$idPedido, $usuario['id_usuario']]);
    $pedido = $st->fetch();
} else {
    // Si no se especificó id_pedido, seleccionar primero uno Pendiente de pago del cliente o el más reciente
    $st = $pdo->prepare("
        SELECT * FROM pedido
        WHERE id_cliente = ?
        ORDER BY (estado = 'Pendiente de pago') DESC, id_pedido DESC
        LIMIT 1
    ");
    $st->execute([$usuario['id_usuario']]);
    $pedido = $st->fetch();
}

// Todos los pedidos pendientes del cliente para poder alternar rápidamente si tiene más de uno
$stPendientesCliente = $pdo->prepare("SELECT id_pedido, codigo_pedido, total, estado FROM pedido WHERE id_cliente = ? ORDER BY id_pedido DESC");
$stPendientesCliente->execute([$usuario['id_usuario']]);
$misOrdenes = $stPendientesCliente->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pedido) {
    $accion = $_POST['accion'] ?? 'subir_comprobante';
    $idP = (int)$pedido['id_pedido'];

    if ($accion === 'subir_comprobante') {
        $monto = (float)($_POST['monto_pagado'] ?? 0);
        $metodo = $_POST['metodo_pago'] ?? 'Transferencia Bancaria';

        if ($pedido['estado'] !== 'Pendiente de pago') {
            $_SESSION['flash_error'] = 'Este pedido ya tiene un comprobante enviado o se encuentra confirmado.';
        } elseif ($monto <= 0) {
            $_SESSION['flash_error'] = 'Ingresa un monto pagado válido mayor a Bs 0.';
        } else {
            $subida = guardarArchivoSubido($_FILES['archivo_comprobante'] ?? [], 'pago_ped' . $idP);
            if (!$subida['ok']) {
                $_SESSION['flash_error'] = $subida['mensaje'];
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO pago_comprobante (monto_pagado, metodo_pago, archivo_comprobante, fecha_subida, estado_pago, id_pedido)
                    VALUES (?, ?, ?, ?, 'En revisión', ?)
                ");
                $ins->execute([$monto, $metodo, $subida['ruta'], date('Y-m-d H:i:s'), $idP]);
                cambiarEstadoPedido($pdo, $idP, 'Pago en revisión', $usuario['id_usuario'], "Comprobante enviado ({$metodo}) por " . formatoBs($monto));
                $_SESSION['flash_exito'] = "Comprobante enviado a revisión para el pedido {$pedido['codigo_pedido']}.";
                header('Location: mis_pedidos.php#pedido-' . $idP);
                exit;
            }
        }
        header('Location: registrar_anticipo.php?id_pedido=' . $idP);
        exit;
    }
}

$itemsPedido = [];
$ultimoPago = null;
if ($pedido) {
    $stDet = $pdo->prepare("
        SELECT dp.*, pr.nombre AS producto_nombre
        FROM detalle_pedido dp
        INNER JOIN producto pr ON dp.id_producto = pr.id_producto
        WHERE dp.id_pedido = ?
    ");
    $stDet->execute([$pedido['id_pedido']]);
    $itemsPedido = $stDet->fetchAll();

    $stUlt = $pdo->prepare("SELECT * FROM pago_comprobante WHERE id_pedido = ? ORDER BY id_pago DESC LIMIT 1");
    $stUlt->execute([$pedido['id_pedido']]);
    $ultimoPago = $stUlt->fetch();
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- 04 · REGISTRAR ANTICIPO FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <?php if (!$pedido): ?>
            <div class="card text-center">
                <h2 class="serif-heading">Aún no tienes pedidos registrados</h2>
                <p class="text-muted mt-2 mb-3">Personaliza primero tu detalle en el catálogo para registrar tu anticipo.</p>
                <a href="pedido_nuevo.php" class="btn btn-primary">Personalizar mi pedido</a>
            </div>
        <?php else: ?>
            <div class="section-header" style="margin-bottom: 18px;">
                <div class="page-heading" style="margin-bottom: 0;">
                    <span class="eyebrow">PEDIDO <?= e($pedido['codigo_pedido']) ?></span>
                    <h1>Registra tu anticipo</h1>
                </div>

                <?php if (count($misOrdenes) > 1): ?>
                    <form method="GET" style="display: flex; align-items: center; gap: 8px;">
                        <label class="text-muted" style="font-size: 0.82rem;">Cambiar pedido:</label>
                        <select name="id_pedido" onchange="this.form.submit()" style="padding: 7px 12px; border-radius: 8px; border: 1px solid var(--amore-border); background: #fff;">
                            <?php foreach ($misOrdenes as $mo): ?>
                                <option value="<?= (int)$mo['id_pedido'] ?>" <?= (int)$mo['id_pedido'] === (int)$pedido['id_pedido'] ? 'selected' : '' ?>>
                                    <?= e($mo['codigo_pedido'] . ' · ' . $mo['estado']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>
            </div>

            <?php if ($ultimoPago && $ultimoPago['estado_pago'] === 'Rechazado'): ?>
                <div class="alert alert-error">
                    Observación del comprobante anterior: <strong><?= e($ultimoPago['motivo_rechazo']) ?></strong>. Adjunta una nueva imagen o PDF válido.
                </div>
            <?php endif; ?>

            <div class="split-workspace">
                <!-- DATOS DEL PAGO -->
                <div class="card">
                    <h2 class="serif-title mb-3" style="font-size: 1.5rem;">Datos del pago</h2>

                    <?php if ($pedido['estado'] !== 'Pendiente de pago'): ?>
                        <div class="blush-note">
                            Este pedido se encuentra actualmente en estado <strong><?= e($pedido['estado']) ?></strong>.
                            Puedes consultar su avance y recibo en la sección de seguimiento.
                        </div>
                        <a href="mis_pedidos.php#pedido-<?= (int)$pedido['id_pedido'] ?>" class="btn btn-primary mt-2">
                            Ir al seguimiento del pedido
                        </a>
                    <?php else: ?>
                        <form method="POST" enctype="multipart/form-data" class="form-grid">
                            <input type="hidden" name="accion" value="subir_comprobante">
                            <input type="hidden" name="id_pedido" value="<?= (int)$pedido['id_pedido'] ?>">

                            <div class="form-group">
                                <label>Método de pago</label>
                                <select name="metodo_pago">
                                    <option value="Transferencia Bancaria">Transferencia bancaria</option>
                                    <option value="Pago QR">Pago con código QR</option>
                                </select>
                            </div>

                            <div class="blush-note" style="display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                                <div>
                                    <strong>Datos bancarios · Amore · Cuenta: 100-0482910</strong>
                                    <div class="text-muted" style="font-size: 0.8rem;">Banco Unión / QR Simple habilitado a nombre de Amore Detalles</div>
                                </div>
                                <img src="assets/img/qr_pago_amore.svg" alt="QR Amore" style="width: 66px; height: 66px; border-radius: 8px; border: 1px solid var(--amore-border);">
                            </div>

                            <div class="form-group">
                                <label>Monto pagado (Bs)</label>
                                <input type="number" step="0.01" min="1" name="monto_pagado" value="<?= number_format((float)$pedido['anticipo_minimo'], 2, '.', '') ?>" required>
                            </div>

                            <div class="form-group">
                                <label>Comprobante (seleccionar imagen JPG, PNG o PDF hasta 5 MB)</label>
                                <input type="file" name="archivo_comprobante" accept=".jpg,.jpeg,.png,.pdf" required>
                            </div>

                            <button type="submit" class="btn btn-primary btn-block btn-lg">
                                Enviar a revisión
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- RESUMEN DEL PEDIDO -->
                <aside class="summary-card">
                    <span class="badge <?= claseEstado($pedido['estado']) ?>"><?= e($pedido['estado']) ?></span>
                    <h3 class="serif-title mt-3 mb-2" style="font-size: 1.5rem;">Resumen del pedido</h3>

                    <div class="mb-3" style="font-size: 1.02rem; color: var(--amore-text);">
                        <?php foreach ($itemsPedido as $it): ?>
                            <div style="padding: 4px 0;">
                                <?= (int)$it['cantidad'] ?>x <?= e($it['producto_nombre']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="summary-line">
                        <span>Total del pedido</span>
                        <strong><?= formatoBs($pedido['total']) ?></strong>
                    </div>
                    <div class="summary-line">
                        <span>Anticipo mínimo · 50%</span>
                        <strong><?= formatoBs($pedido['anticipo_minimo']) ?></strong>
                    </div>

                    <p class="mt-4" style="font-size: 0.94rem; color: var(--amore-text); line-height: 1.6;">
                        Tu pedido se confirma cuando la administradora aprueba el pago y se cubre el anticipo mínimo.
                    </p>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
