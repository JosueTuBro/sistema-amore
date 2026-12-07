<?php
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Proveedor']);
$tituloPagina = 'Pedidos de material';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $idPM = (int)($_POST['id_pedido_material'] ?? 0);

    $stCheck = $pdo->prepare("SELECT * FROM pedido_material WHERE id_pedido_material = ? AND id_proveedor = ?");
    $stCheck->execute([$idPM, $usuario['id_usuario']]);
    $pm = $stCheck->fetch();

    if ($pm) {
        if ($accion === 'ofertar') {
            $precios = $_POST['precio_unitario'] ?? [];
            $disponibles = $_POST['disponible'] ?? [];
            $fechaOferta = $_POST['fecha_entrega_oferta'] ?? $pm['fecha_limite'];
            $obs = trim($_POST['observaciones'] ?? '');

            $stItems = $pdo->prepare("SELECT * FROM detalle_pedido_material WHERE id_pedido_material = ?");
            $stItems->execute([$idPM]);
            $montoTotal = 0.0;

            $updDet = $pdo->prepare("UPDATE detalle_pedido_material SET precio_unitario = ?, disponible = ? WHERE id_detalle_material = ?");
            foreach ($stItems->fetchAll() as $it) {
                $idDet = (int)$it['id_detalle_material'];
                $pu = (float)($precios[$idDet] ?? 0);
                $disp = isset($disponibles[$idDet]) ? 1 : 0;
                $updDet->execute([$pu, $disp, $idDet]);
                if ($disp) {
                    $montoTotal += ($pu * (int)$it['cantidad']);
                }
            }

            $pdo->prepare("UPDATE pedido_material SET estado = 'Ofertado', monto_total = ?, fecha_entrega_oferta = ?, observaciones = ? WHERE id_pedido_material = ?")
                ->execute([round($montoTotal, 2), $fechaOferta, $obs ?: 'Cotización registrada por el proveedor', $idPM]);
            registrarBitacora($pdo, $usuario['id_usuario'], 'Oferta de proveedor', "Cotización registrada en {$pm['codigo_material']} por " . formatoBs($montoTotal));
            $_SESSION['flash_exito'] = "Cotización de {$pm['codigo_material']} guardada por " . formatoBs($montoTotal) . ".";
        } elseif ($accion === 'actualizar_entrega_material') {
            $nuevoEst = $_POST['estado_proveedor'] ?? 'Entregado';
            if ($nuevoEst === 'Retrasado') {
                $nuevaFecha = $_POST['nueva_fecha'] ?? $pm['fecha_limite'];
                $motivoRet = trim($_POST['motivo_retraso'] ?? 'Demora reportada por proveedor');
                $pdo->prepare("UPDATE pedido_material SET estado = 'Retrasado', fecha_entrega_oferta = ?, observaciones = ? WHERE id_pedido_material = ?")
                    ->execute([$nuevaFecha, 'Aviso proveedor: ' . $motivoRet, $idPM]);
                $_SESSION['flash_aviso'] = "Se informó la nueva fecha estimada para {$pm['codigo_material']}.";
            } else {
                $obsNueva = trim(($pm['observaciones'] ?? '') . ' | Material entregado en taller Amore');
                $pdo->prepare("UPDATE pedido_material SET estado = 'Entregado', observaciones = ? WHERE id_pedido_material = ?")
                    ->execute([$obsNueva, $idPM]);
                registrarBitacora($pdo, $usuario['id_usuario'], 'Entrega de material', "Proveedor registró entrega de {$pm['codigo_material']}");
                $_SESSION['flash_exito'] = "Entrega de materiales registrada en {$pm['codigo_material']}.";
            }
        }
    }
    header('Location: proveedor.php');
    exit;
}

$stSolicitudes = $pdo->prepare("SELECT * FROM pedido_material WHERE id_proveedor = ? ORDER BY id_pedido_material DESC");
$stSolicitudes->execute([$usuario['id_usuario']]);
$solicitudes = $stSolicitudes->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- 08 · PEDIDOS DE MATERIAL FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <div class="page-heading">
            <span class="eyebrow">ABASTECIMIENTO</span>
            <h1>Pedidos de material</h1>
        </div>

        <div style="display: flex; flex-direction: column; gap: 22px;">
            <?php foreach ($solicitudes as $sol):
                $idPM = (int)$sol['id_pedido_material'];
                $stDet = $pdo->prepare("SELECT * FROM detalle_pedido_material WHERE id_pedido_material = ?");
                $stDet->execute([$idPM]);
                $detalles = $stDet->fetchAll();
                $etiquetaEst = $sol['estado'] === 'Pendiente' ? 'Pendiente de cotización' : $sol['estado'];
            ?>
                <section class="card">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
                        <div>
                            <h2 class="serif-title" style="font-size: 1.5rem;">Solicitud <?= e($sol['codigo_material']) ?></h2>
                            <span class="text-muted" style="font-size: 0.83rem;">
                                Fecha requerida: <strong><?= formatoFecha($sol['fecha_limite']) ?></strong>
                                <?= $sol['monto_total'] !== null ? ' · Total cotizado: <strong>' . formatoBs($sol['monto_total']) . '</strong>' : '' ?>
                            </span>
                        </div>
                        <span class="badge <?= claseEstado($sol['estado']) ?>"><?= e($etiquetaEst) ?></span>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="id_pedido_material" value="<?= $idPM ?>">

                        <div class="table-wrap mb-3">
                            <table class="amore-table">
                                <thead>
                                    <tr>
                                        <th>Material solicitado</th>
                                        <th>Especificaciones</th>
                                        <th>Cantidad</th>
                                        <th>Precio unitario (Bs)</th>
                                        <th>Disponibilidad</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($detalles as $d):
                                        $idD = (int)$d['id_detalle_material'];
                                    ?>
                                        <tr>
                                            <td><strong><?= e($d['nombre_insumo']) ?></strong></td>
                                            <td class="text-muted"><?= e($d['especificaciones']) ?></td>
                                            <td><?= (int)$d['cantidad'] . ' ' . e($d['unidad']) ?></td>
                                            <td>
                                                <?php if ($sol['estado'] === 'Pendiente'): ?>
                                                    <input type="number" step="0.01" min="0.1" name="precio_unitario[<?= $idD ?>]" value="<?= e($d['precio_unitario'] ?? '25.00') ?>" style="width: 115px; min-height: 36px; padding: 6px 10px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);" required>
                                                <?php else: ?>
                                                    <?= $d['precio_unitario'] !== null ? formatoBs($d['precio_unitario']) : '—' ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($sol['estado'] === 'Pendiente'): ?>
                                                    <label class="checkbox-row">
                                                        <input type="checkbox" name="disponible[<?= $idD ?>]" value="1" checked>
                                                        <span>Disponible</span>
                                                    </label>
                                                <?php else: ?>
                                                    <?= $d['disponible'] === null ? '—' : ($d['disponible'] ? 'Disponible' : 'Sin stock') ?>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($sol['estado'] === 'Pendiente'): ?>
                            <input type="hidden" name="accion" value="ofertar">
                            <div class="grid-2 mb-3">
                                <div class="form-group">
                                    <label>Fecha comprometida de entrega</label>
                                    <input type="date" name="fecha_entrega_oferta" value="<?= e($sol['fecha_limite']) ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Observaciones de cotización</label>
                                    <input type="text" name="observaciones" placeholder="Cotizado y disponible para entrega">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">Guardar actualización</button>

                        <?php elseif (in_array($sol['estado'], ['Aceptado', 'Retrasado'], true)): ?>
                            <input type="hidden" name="accion" value="actualizar_entrega_material">
                            <div class="grid-2 mb-3">
                                <div class="form-group">
                                    <label>Estado del pedido</label>
                                    <select name="estado_proveedor" onchange="this.form.querySelector('.retraso-fields').style.display = this.value === 'Retrasado' ? 'grid' : 'none';">
                                        <option value="Entregado">Entregado en taller Amore</option>
                                        <option value="Retrasado">Informar retraso o faltante</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Total acordado (Bs)</label>
                                    <input type="text" value="<?= formatoBs($sol['monto_total']) ?>" readonly>
                                </div>
                            </div>
                            <div class="grid-2 mb-3 retraso-fields" style="display: none;">
                                <div class="form-group">
                                    <label>Nueva fecha estimada</label>
                                    <input type="date" name="nueva_fecha" value="<?= e($sol['fecha_limite']) ?>">
                                </div>
                                <div class="form-group">
                                    <label>Motivo del retraso</label>
                                    <input type="text" name="motivo_retraso" placeholder="Ej. Demora de transporte">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-block">Guardar actualización</button>
                        <?php elseif ($sol['observaciones']): ?>
                            <p class="text-muted" style="font-size: 0.85rem;">Nota: <?= e($sol['observaciones']) ?></p>
                        <?php endif; ?>
                    </form>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
