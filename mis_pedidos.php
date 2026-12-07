<?php
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Cliente', 'Administrador']);
$tituloPagina = 'Sigue tu detalle';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'subir_comprobante') {
        $idPedido = (int)($_POST['id_pedido'] ?? 0);
        $monto = (float)($_POST['monto_pagado'] ?? 0);
        $metodo = $_POST['metodo_pago'] ?? 'Pago QR';

        $stPed = $pdo->prepare("SELECT * FROM pedido WHERE id_pedido = ? AND id_cliente = ?");
        $stPed->execute([$idPedido, $usuario['id_usuario']]);
        $ped = $stPed->fetch();

        if (!$ped || $ped['estado'] !== 'Pendiente de pago') {
            $_SESSION['flash_error'] = 'Este pedido ya tiene un comprobante en revisión o confirmado.';
        } elseif ($monto <= 0) {
            $_SESSION['flash_error'] = 'Indica el monto transferido en tu comprobante.';
        } else {
            $subida = guardarArchivoSubido($_FILES['archivo_comprobante'] ?? [], 'pago_ped' . $idPedido);
            if (!$subida['ok']) {
                $_SESSION['flash_error'] = $subida['mensaje'];
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO pago_comprobante (monto_pagado, metodo_pago, archivo_comprobante, fecha_subida, estado_pago, id_pedido)
                    VALUES (?, ?, ?, ?, 'En revisión', ?)
                ");
                $ins->execute([$monto, $metodo, $subida['ruta'], date('Y-m-d H:i:s'), $idPedido]);
                cambiarEstadoPedido($pdo, $idPedido, 'Pago en revisión', $usuario['id_usuario'], "Comprobante enviado ({$metodo}) por " . formatoBs($monto));
                $_SESSION['flash_exito'] = 'Comprobante enviado a revisión correctamente.';
            }
        }
        header('Location: mis_pedidos.php');
        exit;
    }

    if ($accion === 'cancelar_pedido') {
        $idPedido = (int)($_POST['id_pedido'] ?? 0);
        $stPed = $pdo->prepare("SELECT * FROM pedido WHERE id_pedido = ? AND id_cliente = ?");
        $stPed->execute([$idPedido, $usuario['id_usuario']]);
        $ped = $stPed->fetch();

        if ($ped && $ped['estado'] === 'Pendiente de pago') {
            cambiarEstadoPedido($pdo, $idPedido, 'Cancelado', $usuario['id_usuario'], 'Cancelado por el cliente antes de confirmar pago');
            $_SESSION['flash_aviso'] = "El pedido {$ped['codigo_pedido']} fue cancelado conservando su historial (RN-08, RN-10).";
        } else {
            $_SESSION['flash_error'] = 'Solo se pueden cancelar pedidos que aún estén en estado Pendiente de pago (RN-08).';
        }
        header('Location: mis_pedidos.php');
        exit;
    }

    if ($accion === 'agregar_direccion') {
        $etiq = trim($_POST['etiqueta'] ?? 'Casa');
        $dir = trim($_POST['direccion'] ?? '');
        $ref = trim($_POST['referencia'] ?? '');
        $idZ = (int)($_POST['id_zona'] ?? 2);
        if ($dir !== '') {
            $insD = $pdo->prepare("INSERT INTO direccion_cliente (etiqueta, direccion, referencia, id_usuario, id_zona) VALUES (?, ?, ?, ?, ?)");
            $insD->execute([$etiq, $dir, $ref ?: null, $usuario['id_usuario'], $idZ]);
            $_SESSION['flash_exito'] = 'Dirección frecuente guardada en tu cuenta.';
        }
        header('Location: mis_pedidos.php');
        exit;
    }
}

$stPedidos = $pdo->prepare("
    SELECT p.*, z.nombre_zona, rep.nombre_completo AS repartidor_nombre
    FROM pedido p
    INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
    LEFT JOIN usuario rep ON p.id_repartidor = rep.id_usuario
    WHERE p.id_cliente = ?
    ORDER BY p.id_pedido DESC
");
$stPedidos->execute([$usuario['id_usuario']]);
$pedidos = $stPedidos->fetchAll();

$zonas = $pdo->query("SELECT * FROM zona_entrega WHERE activo = 1 AND costo_envio > 0")->fetchAll();
$stMisDirs = $pdo->prepare("SELECT d.*, z.nombre_zona FROM direccion_cliente d INNER JOIN zona_entrega z ON d.id_zona = z.id_zona WHERE d.id_usuario = ?");
$stMisDirs->execute([$usuario['id_usuario']]);
$misDirecciones = $stMisDirs->fetchAll();

function etapaSeguimientoMockup(string $estado): int {
    return match ($estado) {
        'Pendiente de pago' => 1,
        'Pago en revisión'  => 2,
        'Confirmado'        => 3,
        'En producción'     => 4,
        'Terminado'         => 5,
        'En ruta'           => 6,
        'Entregado'         => 7,
        default             => 0,
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- 05 · SEGUIMIENTO DEL PEDIDO FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <div class="section-header">
            <div class="page-heading" style="margin-bottom: 0;">
                <span class="eyebrow">MIS PEDIDOS</span>
                <h1>Sigue tu detalle</h1>
            </div>
            <a href="pedido_nuevo.php" class="btn btn-primary">Nuevo pedido</a>
        </div>

        <?php if (empty($pedidos)): ?>
            <div class="card text-center">
                <h3 class="serif-title">Todavía no tienes pedidos registrados</h3>
                <p class="text-muted mt-2 mb-3">Explora el catálogo y personaliza tu primer detalle.</p>
                <a href="index.php" class="btn btn-primary">Ir al catálogo</a>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 22px;">
                <?php foreach ($pedidos as $ped):
                    $idP = (int)$ped['id_pedido'];
                    $stDet = $pdo->prepare("
                        SELECT dp.*, pr.nombre AS producto_nombre, pr.codigo
                        FROM detalle_pedido dp
                        INNER JOIN producto pr ON dp.id_producto = pr.id_producto
                        WHERE dp.id_pedido = ?
                    ");
                    $stDet->execute([$idP]);
                    $items = $stDet->fetchAll();

                    $nombresResumen = [];
                    foreach ($items as $it) {
                        $nombresResumen[] = ($it['cantidad'] > 1 ? $it['cantidad'] . 'x ' : '') . $it['producto_nombre'];
                    }

                    $stPagos = $pdo->prepare("SELECT * FROM pago_comprobante WHERE id_pedido = ? ORDER BY id_pago DESC");
                    $stPagos->execute([$idP]);
                    $pagos = $stPagos->fetchAll();
                    $ultimoPago = $pagos[0] ?? null;

                    $montoAprobado = 0.0;
                    foreach ($pagos as $pg) {
                        if ($pg['estado_pago'] === 'Aprobado') {
                            $montoAprobado += (float)$pg['monto_pagado'];
                        }
                    }
                    $saldoRestante = max(0, (float)$ped['total'] - $montoAprobado);

                    $stHist = $pdo->prepare("SELECT * FROM historial_estado_pedido WHERE id_pedido = ? ORDER BY id_historial ASC");
                    $stHist->execute([$idP]);
                    $historial = $stHist->fetchAll();

                    $nivel = etapaSeguimientoMockup($ped['estado']);
                    $etapas = [
                        1 => 'Pendiente pago',
                        2 => 'En revisión',
                        3 => 'Confirmado',
                        4 => 'Producción',
                        5 => 'Listo',
                        6 => 'En ruta',
                        7 => 'Entregado',
                    ];
                ?>
                    <article class="card" id="pedido-<?= $idP ?>">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                            <div>
                                <h2 class="serif-title" style="font-size: 1.55rem;">Pedido <?= e($ped['codigo_pedido']) ?></h2>
                                <p class="text-muted mt-1" style="font-size: 0.95rem;">
                                    <?= e(implode(' · ', $nombresResumen)) ?>
                                </p>
                            </div>
                            <span class="badge <?= claseEstado($ped['estado']) ?>"><?= e($ped['estado']) ?></span>
                        </div>

                        <!-- LÍNEA HORIZONTAL DE 7 ETAPAS SEGÚN MOCKUP 05 -->
                        <?php if ($nivel > 0): ?>
                            <div class="status-track">
                                <?php foreach ($etapas as $idx => $nombreEtapa):
                                    $cls = $idx < $nivel ? 'done' : ($idx === $nivel ? 'current' : '');
                                ?>
                                    <div class="track-node <?= $cls ?>">
                                        <span class="track-dot"></span>
                                        <span><?= e($nombreEtapa) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- BLOQUES DE ENTREGA Y PAGO -->
                        <div class="grid-2 mt-3">
                            <div>
                                <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 10px;">Entrega</h3>
                                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.93rem;">
                                    <div>Destinatario: <strong><?= e($ped['nombre_destinatario']) ?></strong> (Tel. <?= e($ped['telefono_destinatario']) ?>)</div>
                                    <div>Fecha: <strong><?= formatoFecha($ped['fecha_entrega']) ?></strong> · <?= e($ped['horario_entrega']) ?></div>
                                    <div class="text-muted"><?= e($ped['modalidad_entrega']) ?> · <?= e($ped['direccion_entrega']) ?> (<?= e($ped['nombre_zona']) ?>)</div>
                                    <div class="text-muted" style="font-size: 0.85rem;">Dedicatoria: «<?= e($ped['mensaje_tarjeta']) ?>»</div>
                                    <?php if ($ped['repartidor_nombre']): ?>
                                        <div class="text-muted" style="font-size: 0.85rem;">Repartidor asignado: <?= e($ped['repartidor_nombre']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div>
                                <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 10px;">Pago</h3>
                                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.93rem;">
                                    <div>Total: <strong><?= formatoBs($ped['total']) ?></strong> <span class="text-muted">(Anticipo mín. 50%: <?= formatoBs($ped['anticipo_minimo']) ?>)</span></div>
                                    <div>Anticipo aprobado: <strong><?= formatoBs($montoAprobado) ?></strong></div>
                                    <div class="text-muted">Saldo: <?= formatoBs($saldoRestante) ?></div>
                                    <?php if ($ultimoPago && $ultimoPago['estado_pago'] === 'Rechazado'): ?>
                                        <div class="alert alert-error mt-2" style="padding: 8px 12px; margin-bottom: 0;">
                                            Comprobante observado: <?= e($ultimoPago['motivo_rechazo']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- ACCIONES DEL PEDIDO -->
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--amore-border);">
                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                <?php if ($ultimoPago && $ultimoPago['estado_pago'] === 'Aprobado' && !empty($ultimoPago['nro_comprobante_venta'])): ?>
                                    <a href="comprobante_venta.php?id_pedido=<?= $idP ?>" target="_blank" class="btn btn-primary">
                                        Ver comprobante
                                    </a>
                                <?php endif; ?>

                                <?php if ($ped['estado'] === 'Pendiente de pago'): ?>
                                    <a href="registrar_anticipo.php?id_pedido=<?= $idP ?>" class="btn btn-primary">
                                        Registrar anticipo
                                    </a>
                                    <form method="POST" onsubmit="return confirm('¿Deseas cancelar este pedido pendiente de pago?');" style="display: inline;">
                                        <input type="hidden" name="accion" value="cancelar_pedido">
                                        <input type="hidden" name="id_pedido" value="<?= $idP ?>">
                                        <button type="submit" class="btn btn-outline">Cancelar pedido</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <details style="font-size: 0.83rem;">
                                <summary style="cursor: pointer; color: var(--amore-primary); font-weight: 600;">Ver historial de estados (<?= count($historial) ?>)</summary>
                                <div class="timeline mt-2">
                                    <?php foreach ($historial as $h): ?>
                                        <div class="timeline-item">
                                            <strong><?= e($h['estado_nuevo']) ?></strong>
                                            <span class="text-muted"> · <?= formatoFecha($h['fecha_cambio'], true) ?></span>
                                            <?php if ($h['observacion']): ?>
                                                <div class="text-muted"><?= e($h['observacion']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <p class="text-muted mt-3" style="font-size: 0.82rem;">
                La cancelación estará disponible mientras el pedido esté pendiente de pago (RN-08).
            </p>
        <?php endif; ?>

        <!-- DIRECCIONES FRECUENTES DEL CLIENTE (RF-08) -->
        <details class="card mt-4">
            <summary style="cursor: pointer; font-weight: 700; font-size: 1rem;">
                Mis direcciones frecuentes de entrega (<?= count($misDirecciones) ?>)
            </summary>
            <div class="grid-2 mt-3">
                <div>
                    <?php foreach ($misDirecciones as $md): ?>
                        <div style="padding: 9px 0; border-bottom: 1px solid var(--amore-border); font-size: 0.88rem;">
                            <strong><?= e($md['etiqueta']) ?>:</strong> <?= e($md['direccion']) ?> <span class="text-muted">(<?= e($md['nombre_zona']) ?>)</span>
                            <?php if ($md['referencia']): ?><div class="text-muted" style="font-size: 0.8rem;">Ref.: <?= e($md['referencia']) ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <form method="POST" class="form-grid">
                    <input type="hidden" name="accion" value="agregar_direccion">
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Etiqueta</label>
                            <input type="text" name="etiqueta" placeholder="Casa, Oficina..." required>
                        </div>
                        <div class="form-group">
                            <label>Zona</label>
                            <select name="id_zona">
                                <?php foreach ($zonas as $z): ?>
                                    <option value="<?= (int)$z['id_zona'] ?>"><?= e($z['nombre_zona']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Dirección</label>
                            <input type="text" name="direccion" placeholder="Av. / Calle / N°" required>
                        </div>
                        <div class="form-group">
                            <label>Referencia</label>
                            <input type="text" name="referencia" placeholder="Recepción, portón...">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline btn-sm">Guardar dirección</button>
                </form>
            </div>
        </details>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
