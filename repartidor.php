<?php
require_once __DIR__ . '/config/conexion.php';
$usuario = requerirRol(['Repartidor']);
$tituloPagina = 'Vista móvil del repartidor';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idPedido = (int)($_POST['id_pedido'] ?? 0);
    $nuevoEstado = $_POST['nuevo_estado'] ?? '';
    $motivo = trim($_POST['motivo_no_entrega'] ?? '');

    $stCheck = $pdo->prepare("SELECT * FROM pedido WHERE id_pedido = ? AND id_repartidor = ?");
    $stCheck->execute([$idPedido, $usuario['id_usuario']]);
    $ped = $stCheck->fetch();

    if (!$ped) {
        $_SESSION['flash_error'] = 'Este pedido no está asignado a tu cuenta de reparto (RN-12).';
    } elseif ($nuevoEstado === 'En ruta') {
        cambiarEstadoPedido($pdo, $idPedido, 'En ruta', $usuario['id_usuario'], 'El repartidor recogió el pedido y salió a entregar');
        registrarBitacora($pdo, $usuario['id_usuario'], 'Cambio de estado', "Pedido {$ped['codigo_pedido']} actualizado a En ruta");
        $_SESSION['flash_exito'] = "Entrega {$ped['codigo_pedido']} actualizada a «En ruta».";
    } elseif ($nuevoEstado === 'Entregado') {
        if (!empty($_FILES['foto_entrega']['name'])) {
            $sub = guardarArchivoSubido($_FILES['foto_entrega'], 'entrega_' . $idPedido);
            if ($sub['ok']) {
                $pdo->prepare("UPDATE pedido SET foto_entrega_url = ? WHERE id_pedido = ?")->execute([$sub['ruta'], $idPedido]);
            }
        }
        cambiarEstadoPedido($pdo, $idPedido, 'Entregado', $usuario['id_usuario'], 'Pedido entregado al destinatario');
        registrarBitacora($pdo, $usuario['id_usuario'], 'Cambio de estado', "Pedido {$ped['codigo_pedido']} marcado como Entregado");
        $_SESSION['flash_exito'] = "Entrega {$ped['codigo_pedido']} completada correctamente.";
    } elseif ($nuevoEstado === 'No entregado') {
        if ($motivo === '') {
            $_SESSION['flash_error'] = 'Debes indicar el motivo cuando un pedido queda como No entregado (RN-13).';
        } else {
            cambiarEstadoPedido($pdo, $idPedido, 'No entregado', $usuario['id_usuario'], 'No entregado: ' . $motivo);
            registrarBitacora($pdo, $usuario['id_usuario'], 'Cambio de estado', "Pedido {$ped['codigo_pedido']} No entregado ({$motivo})");
            $_SESSION['flash_aviso'] = "Se registró el estado «No entregado» en {$ped['codigo_pedido']} para su reprogramación.";
        }
    }
    header('Location: repartidor.php');
    exit;
}

$stPendientes = $pdo->prepare("
    SELECT p.*, z.nombre_zona, u.nombre_completo AS cliente_nombre
    FROM pedido p
    INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
    INNER JOIN usuario u ON p.id_cliente = u.id_usuario
    WHERE p.id_repartidor = ? AND p.estado IN ('Terminado', 'En ruta')
    ORDER BY p.fecha_entrega ASC, p.horario_entrega ASC
");
$stPendientes->execute([$usuario['id_usuario']]);
$pendientes = $stPendientes->fetchAll();

$stHistorialRep = $pdo->prepare("
    SELECT p.*, z.nombre_zona
    FROM pedido p
    INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
    WHERE p.id_repartidor = ? AND p.estado IN ('Entregado', 'No entregado')
    ORDER BY p.id_pedido DESC LIMIT 8
");
$stHistorialRep->execute([$usuario['id_usuario']]);
$historialRep = $stHistorialRep->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- 07 · ENTREGAS ASIGNADAS MÓVIL FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <div class="page-heading">
            <span class="eyebrow">CONTROL DE ENTREGAS</span>
            <h1>Vista móvil del repartidor</h1>
        </div>

        <div class="phone-frame-outer">
            <div class="phone-frame-inner">
                <div class="serif-title" style="color: var(--amore-primary); font-size: 1.55rem; line-height: 1;">amore</div>
                <h2 style="font-size: 1.45rem; font-weight: 700; margin-top: 8px;">Mis entregas</h2>
                <p class="text-muted mb-3" style="font-size: 0.88rem;">Hola, <?= e(explode(' ', $usuario['nombre'])[0]) ?></p>

                <?php if (empty($pendientes)): ?>
                    <div class="blush-note text-center">
                        No tienes pedidos pendientes asignados en este momento.
                    </div>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 20px;">
                        <?php foreach ($pendientes as $idx => $p):
                            $idP = (int)$p['id_pedido'];
                            $urlMapa = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($p['direccion_entrega'] . ', Santa Cruz de la Sierra, Bolivia');
                            $estadoSig = $p['estado'] === 'Terminado' ? 'En ruta' : 'Entregado';
                        ?>
                            <div style="<?= $idx > 0 ? 'border-top: 1px solid var(--amore-border); padding-top: 18px;' : '' ?>">
                                <span class="badge"><?= $p['estado'] === 'Terminado' ? 'Asignado · Listo' : e($p['estado']) ?></span>

                                <h3 style="font-size: 1.18rem; font-weight: 700; margin-top: 10px;">
                                    <?= e($p['codigo_pedido']) ?> · <?= e($p['nombre_destinatario']) ?>
                                </h3>

                                <div style="margin-top: 8px; font-size: 0.91rem; display: flex; flex-direction: column; gap: 4px;">
                                    <div><?= e($p['direccion_entrega']) ?> (<?= e($p['nombre_zona']) ?>)</div>
                                    <?php if ($p['referencia_entrega']): ?>
                                        <div><?= e($p['referencia_entrega']) ?></div>
                                    <?php endif; ?>
                                    <div class="text-muted">Horario: <?= formatoFecha($p['fecha_entrega']) ?> · <?= e($p['horario_entrega']) ?></div>
                                    <div class="text-muted">
                                        Contacto: <a href="tel:<?= e($p['telefono_destinatario']) ?>" style="color: var(--amore-primary); font-weight: 600;"><?= e($p['telefono_destinatario']) ?></a>
                                    </div>
                                </div>

                                <div class="mt-2 mb-3">
                                    <a href="<?= e($urlMapa) ?>" target="_blank" class="btn btn-outline btn-sm btn-block">
                                        Abrir dirección en Google Maps
                                    </a>
                                </div>

                                <form method="POST" enctype="multipart/form-data" class="form-grid">
                                    <input type="hidden" name="id_pedido" value="<?= $idP ?>">

                                    <div class="form-group">
                                        <label>Estado de entrega</label>
                                        <select name="nuevo_estado" class="sel-estado-entrega">
                                            <option value="En ruta" <?= $estadoSig === 'En ruta' ? 'selected' : '' ?>>En ruta</option>
                                            <option value="Entregado" <?= $estadoSig === 'Entregado' ? 'selected' : '' ?>>Entregado</option>
                                            <option value="No entregado">No entregado</option>
                                        </select>
                                    </div>

                                    <div class="form-group bloque-foto-entrega" style="display: none;">
                                        <label>Fotografía de constancia (opcional · JPG/PNG)</label>
                                        <input type="file" name="foto_entrega" accept=".jpg,.jpeg,.png">
                                    </div>

                                    <div class="form-group bloque-motivo-fallo" style="display: none;">
                                        <label>Motivo de no entrega (obligatorio)</label>
                                        <select name="motivo_no_entrega">
                                            <option value="">— Seleccionar motivo —</option>
                                            <option value="Destinatario ausente en el domicilio">Destinatario ausente en el domicilio</option>
                                            <option value="Dirección incompleta o no ubicada">Dirección incompleta o no ubicada</option>
                                            <option value="Teléfono de contacto apagado">Teléfono de contacto apagado</option>
                                        </select>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-block">
                                        Actualizar entrega
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <p class="text-muted mt-3 text-center" style="font-size: 0.82rem;">
            Estado «No entregado»: solicitar el motivo para gestionar la reprogramación (RN-13, RN-27).
        </p>

        <?php if (!empty($historialRep)): ?>
            <details class="card mt-4" style="max-width: 680px; margin-left: auto; margin-right: auto;">
                <summary style="cursor: pointer; font-weight: 600; font-size: 0.92rem;">
                    Historial reciente de entregas atendidas (<?= count($historialRep) ?>)
                </summary>
                <div class="table-wrap mt-2">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Destinatario</th>
                                <th>Zona</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historialRep as $hr): ?>
                                <tr>
                                    <td><strong><?= e($hr['codigo_pedido']) ?></strong></td>
                                    <td><?= e($hr['nombre_destinatario']) ?></td>
                                    <td><?= e($hr['nombre_zona']) ?></td>
                                    <td><span class="badge <?= claseEstado($hr['estado']) ?>"><?= e($hr['estado']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
