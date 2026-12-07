<?php
require_once __DIR__ . '/config/conexion.php';

$idPreseleccionado = isset($_GET['id_producto']) ? (int)$_GET['id_producto'] : 0;
if (!usuarioActual()) {
    $_SESSION['url_retorno'] = 'pedido_nuevo.php' . ($idPreseleccionado ? '?id_producto=' . $idPreseleccionado : '');
    $_SESSION['flash_aviso'] = 'Inicia sesión o regístrate para continuar con tu pedido personalizado.';
    header('Location: login.php');
    exit;
}

$usuario = requerirRol(['Cliente', 'Administrador']);
$tituloPagina = 'Personaliza tu pedido';
$hoy = date('Y-m-d');

$stProd = $pdo->prepare("
    SELECT p.*, c.nombre AS categoria_nombre,
           COALESCE((
               SELECT MAX(pr.porcentaje_descuento)
               FROM promocion pr
               WHERE pr.activo = 1
                 AND :hoy BETWEEN pr.fecha_inicio AND pr.fecha_fin
                 AND (pr.id_producto = p.id_producto OR pr.id_categoria = p.id_categoria)
           ), 0) AS promo_pct
    FROM producto p
    INNER JOIN categoria c ON p.id_categoria = c.id_categoria
    WHERE p.activo = 1 AND c.activo = 1
    ORDER BY p.id_producto ASC
");
$stProd->execute([':hoy' => $hoy]);
$productos = $stProd->fetchAll();
$mapaProductos = [];
foreach ($productos as $pr) {
    $mapaProductos[(int)$pr['id_producto']] = $pr;
}

$zonas = $pdo->query("SELECT * FROM zona_entrega WHERE activo = 1 ORDER BY costo_envio ASC")->fetchAll();
$stDirs = $pdo->prepare("SELECT * FROM direccion_cliente WHERE id_usuario = ? ORDER BY id_direccion DESC");
$stDirs->execute([$usuario['id_usuario']]);
$direccionesCliente = $stDirs->fetchAll();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $seleccionados = $_POST['productos'] ?? [];
    $cantidades = $_POST['cantidades'] ?? [];
    $personalizaciones = $_POST['personalizacion'] ?? [];
    $colorGeneral = trim($_POST['color_detalle'] ?? '');
    $codigoPromo = strtoupper(trim($_POST['codigo_promocional'] ?? ''));

    $modalidad = $_POST['modalidad_entrega'] ?? 'Delivery';
    $idZona = (int)($_POST['id_zona'] ?? 2);
    $direccion = trim($_POST['direccion_entrega'] ?? '');
    $referencia = trim($_POST['referencia_entrega'] ?? '');
    $destinatario = trim($_POST['nombre_destinatario'] ?? '');
    $telDestinatario = trim($_POST['telefono_destinatario'] ?? '');
    $fechaEntrega = $_POST['fecha_entrega'] ?? '';
    $horarioEntrega = trim($_POST['horario_entrega'] ?? '');
    $mensajeTarjeta = trim($_POST['mensaje_tarjeta'] ?? '');

    if (empty($seleccionados)) {
        $error = 'Selecciona al menos un detalle del catálogo para continuar.';
    } elseif ($direccion === '' || $destinatario === '' || $telDestinatario === '' || $fechaEntrega === '' || $horarioEntrega === '') {
        $error = 'Completa los datos del destinatario, dirección, fecha y horario de entrega (RN-04).';
    } else {
        $subtotal = 0.0;
        $descPromos = 0.0;
        $subtotalComboElegible = 0.0;
        $conteoCombo = 0;
        $maxHoras = 12;
        $lineasInsertar = [];

        foreach ($seleccionados as $idP) {
            $idP = (int)$idP;
            if (!isset($mapaProductos[$idP])) {
                continue;
            }
            $prod = $mapaProductos[$idP];
            $cant = max(1, (int)($cantidades[$idP] ?? 1));
            $detallePers = trim($personalizaciones[$idP] ?? '');
            if ($detallePers === '' && $colorGeneral !== '') {
                $detallePers = 'Color/detalle: ' . $colorGeneral;
            } elseif ($detallePers !== '' && $colorGeneral !== '') {
                $detallePers = $colorGeneral . ' · ' . $detallePers;
            } elseif ($detallePers === '') {
                $detallePers = 'Presentación personalizada (' . $prod['nombre'] . ')';
            }

            $horasProd = (int)$prod['tiempo_elaboracion_horas'];
            if ($horasProd > $maxHoras) {
                $maxHoras = $horasProd;
            }

            $precioUnit = (float)$prod['precio_venta'];
            $subLinea = $precioUnit * $cant;
            $subtotal += $subLinea;

            $descLinea = $subLinea * ((float)$prod['promo_pct'] / 100.0);
            $descPromos += $descLinea;

            if ((bool)$prod['permite_combo']) {
                $conteoCombo += $cant;
                $subtotalComboElegible += ($subLinea - $descLinea);
            }

            $lineasInsertar[] = [
                'id_producto'     => $idP,
                'cantidad'        => $cant,
                'precio_unitario' => $precioUnit,
                'personalizacion' => $detallePers,
                'subtotal_item'   => $subLinea,
            ];
        }

        $fechaMinimaPermitida = date('Y-m-d', strtotime('+' . ceil($maxHoras / 24) . ' days'));
        if ($fechaEntrega < $fechaMinimaPermitida) {
            $error = "La fecha de entrega debe respetar el tiempo mínimo de elaboración de {$maxHoras} horas (desde el " . formatoFecha($fechaMinimaPermitida) . ").";
        }

        $rutaImgRef = null;
        if (!$error && !empty($_FILES['imagen_referencia']['name'])) {
            $subida = guardarArchivoSubido($_FILES['imagen_referencia'], 'ref');
            if (!$subida['ok']) {
                $error = $subida['mensaje'];
            } else {
                $rutaImgRef = $subida['ruta'];
            }
        }

        if (!$error && !empty($lineasInsertar)) {
            $descCombo = ($conteoCombo >= 2) ? ($subtotalComboElegible * 0.05) : 0.0;
            $descCupon = ($codigoPromo === 'AMORE10') ? max(0.0, ($subtotal - $descPromos - $descCombo) * 0.10) : 0.0;
            $descuentoTotal = round($descPromos + $descCombo + $descCupon, 2);

            $costoEnvio = 0.0;
            if ($modalidad === 'Delivery') {
                $stZ = $pdo->prepare("SELECT costo_envio FROM zona_entrega WHERE id_zona = ?");
                $stZ->execute([$idZona]);
                $costoEnvio = (float)$stZ->fetchColumn();
            } else {
                $idZona = 1;
            }

            $total = round(max(0, $subtotal - $descuentoTotal + $costoEnvio), 2);
            $anticipoMinimo = round($total * 0.50, 2);

            $pdo->beginTransaction();
            try {
                $nroSecuencia = (int)$pdo->query("SELECT COUNT(*) + 1 FROM pedido")->fetchColumn();
                $codigoPedido = sprintf('PED-%s-%03d', date('Y'), $nroSecuencia);

                $insPed = $pdo->prepare("
                    INSERT INTO pedido (
                        codigo_pedido, fecha_pedido, modalidad_entrega, direccion_entrega, referencia_entrega,
                        nombre_destinatario, telefono_destinatario, fecha_entrega, horario_entrega, mensaje_tarjeta,
                        subtotal, descuento, costo_envio, total, anticipo_minimo, estado, id_cliente, id_repartidor, id_zona
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pendiente de pago', ?, NULL, ?)
                ");
                $insPed->execute([
                    $codigoPedido, date('Y-m-d H:i:s'), $modalidad, $direccion, $referencia ?: null,
                    $destinatario, $telDestinatario, $fechaEntrega, $horarioEntrega, $mensajeTarjeta ?: 'Con mucho cariño',
                    $subtotal, $descuentoTotal, $costoEnvio, $total, $anticipoMinimo, $usuario['id_usuario'], $idZona
                ]);
                $idNuevoPedido = (int)$pdo->lastInsertId();

                $insDet = $pdo->prepare("
                    INSERT INTO detalle_pedido (cantidad, precio_unitario, personalizacion, imagen_referencia_url, subtotal_item, id_pedido, id_producto)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                foreach ($lineasInsertar as $idx => $li) {
                    $insDet->execute([
                        $li['cantidad'],
                        $li['precio_unitario'],
                        $li['personalizacion'],
                        $idx === 0 ? $rutaImgRef : null,
                        $li['subtotal_item'],
                        $idNuevoPedido,
                        $li['id_producto'],
                    ]);
                }

                $insHist = $pdo->prepare("
                    INSERT INTO historial_estado_pedido (estado_anterior, estado_nuevo, observacion, fecha_cambio, id_pedido, id_usuario)
                    VALUES (NULL, 'Pendiente de pago', 'Pedido registrado pendiente de anticipo mínimo del 50%', ?, ?, ?)
                ");
                $insHist->execute([date('Y-m-d H:i:s'), $idNuevoPedido, $usuario['id_usuario']]);

                $pdo->commit();
                $_SESSION['flash_exito'] = "Pedido {$codigoPedido} creado correctamente. Registra tu anticipo mínimo del 50% (" . formatoBs($anticipoMinimo) . ").";
                header('Location: registrar_anticipo.php?id_pedido=' . $idNuevoPedido);
                exit;
            } catch (Exception $ex) {
                $pdo->rollBack();
                $error = 'No fue posible registrar el pedido: ' . $ex->getMessage();
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- 03 · PERSONALIZAR PEDIDO FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <div class="page-heading">
            <span class="eyebrow">TU REGALO, A TU MANERA</span>
            <h1>Personaliza tu pedido</h1>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="formPedidoPersonalizado">
            <div class="split-workspace">

                <!-- COLUMNA IZQUIERDA: DATOS DE PERSONALIZACIÓN Y ENTREGA -->
                <div class="card form-grid">
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Nombre del destinatario</label>
                            <input type="text" name="nombre_destinatario" value="<?= e($usuario['nombre']) ?>" placeholder="Valentina" required>
                        </div>
                        <div class="form-group">
                            <label>Teléfono de contacto</label>
                            <input type="text" name="telefono_destinatario" value="<?= e($usuario['telefono'] ?? '') ?>" placeholder="70000000" required>
                        </div>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label>Color o tono del detalle</label>
                            <input type="text" name="color_detalle" placeholder="Rosa pastel, blanco marfil, rojo..." value="Rosa">
                        </div>
                        <div class="form-group">
                            <label>Fecha de entrega</label>
                            <input type="date" name="fecha_entrega" id="fecha_entrega" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Dedicatoria (tarjeta de empaque gratuita · Bs 0)</label>
                        <textarea name="mensaje_tarjeta" maxlength="250" placeholder="¡Feliz cumpleaños! Que tengas un día especial."></textarea>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label>Modalidad de entrega</label>
                            <select name="modalidad_entrega" id="modalidad_entrega" required>
                                <option value="Delivery">Delivery a domicilio (10:00 - 19:00)</option>
                                <option value="Recojo en local">Recojo en local (Sin costo · Bs 0)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Zona de cobertura y horario</label>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                                <select name="id_zona" id="id_zona" required>
                                    <?php foreach ($zonas as $z): ?>
                                        <option value="<?= (int)$z['id_zona'] ?>" data-costo="<?= (float)$z['costo_envio'] ?>" <?= (int)$z['id_zona'] === 2 ? 'selected' : '' ?>>
                                            <?= e($z['nombre_zona']) ?> (<?= formatoBs($z['costo_envio']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="horario_entrega" id="horario_entrega" required></select>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($direccionesCliente)): ?>
                        <div class="form-group">
                            <label>Usar una dirección guardada</label>
                            <select onchange="if(this.value){const d=JSON.parse(this.value);direccion_entrega.value=d.dir;referencia_entrega.value=d.ref;id_zona.value=d.zona;id_zona.dispatchEvent(new Event('change'));}">
                                <option value="">— Seleccionar dirección frecuente o escribir abajo —</option>
                                <?php foreach ($direccionesCliente as $dc): ?>
                                    <option value='<?= e(json_encode(['dir' => $dc['direccion'], 'ref' => $dc['referencia'], 'zona' => $dc['id_zona']])) ?>'>
                                        <?= e($dc['etiqueta'] . ' · ' . $dc['direccion']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="grid-2">
                        <div class="form-group">
                            <label>Dirección de entrega</label>
                            <input type="text" name="direccion_entrega" id="direccion_entrega" placeholder="Av. Las Américas, edificio o número de casa" required>
                        </div>
                        <div class="form-group">
                            <label>Referencia de ubicación</label>
                            <input type="text" name="referencia_entrega" id="referencia_entrega" placeholder="Recepción, portón blanco...">
                        </div>
                    </div>

                    <!-- SELECCIÓN DE DETALLES / COMBO (-5%) -->
                    <div class="form-group">
                        <label>Detalle(s) del catálogo (elige 2 o más habilitados para activar Combo -5%)</label>
                        <div style="display: flex; flex-direction: column; gap: 10px; max-height: 280px; overflow-y: auto; padding-right: 4px;">
                            <?php foreach ($productos as $p):
                                $idP = (int)$p['id_producto'];
                                $marcado = ($idPreseleccionado === $idP) || ($idPreseleccionado === 0 && $idP === 1);
                            ?>
                                <div class="item-seleccion-card" style="border: 1px solid var(--amore-border); border-radius: 8px; padding: 11px 13px; background: var(--amore-bg);">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600; color: var(--amore-text); margin: 0;">
                                            <input type="checkbox" class="chk-producto" name="productos[]" value="<?= $idP ?>"
                                                   data-nombre="<?= e($p['nombre']) ?>"
                                                   data-precio="<?= (float)$p['precio_venta'] ?>"
                                                   data-promo="<?= (float)$p['promo_pct'] ?>"
                                                   data-combo="<?= $p['permite_combo'] ? '1' : '0' ?>"
                                                   data-horas="<?= (int)$p['tiempo_elaboracion_horas'] ?>"
                                                   <?= $marcado ? 'checked' : '' ?>
                                                   style="width: 17px; height: 17px; min-height: auto; accent-color: var(--amore-primary);">
                                            <span>
                                                <?= e($p['nombre']) ?>
                                                <small class="text-muted">(<?= e($p['codigo']) ?>)</small>
                                                <?php if ((float)$p['promo_pct'] > 0): ?>
                                                    <span class="badge">-<?= number_format((float)$p['promo_pct'], 0) ?>%</span>
                                                <?php endif; ?>
                                            </span>
                                        </label>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <strong style="color: var(--amore-primary); font-size: 0.9rem;"><?= formatoBs($p['precio_venta']) ?></strong>
                                            <input type="number" class="inp-cantidad" data-id="<?= $idP ?>" name="cantidades[<?= $idP ?>]" value="1" min="1" max="20" style="width: 64px; min-height: 34px; padding: 4px 8px;">
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <input type="text" name="personalizacion[<?= $idP ?>]"
                                               placeholder="Especificaciones: <?= e($p['opciones_personalizacion']) ?>"
                                               style="min-height: 36px; padding: 6px 10px; font-size: 0.83rem; background: #FFFFFF;">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="grid-2" style="align-items: end;">
                        <div class="form-group">
                            <label>Imagen de referencia opcional (JPG, PNG o PDF &le; 5 MB)</label>
                            <input type="file" name="imagen_referencia" accept=".jpg,.jpeg,.png,.pdf">
                        </div>
                        <div class="form-group">
                            <label>Código promocional</label>
                            <div style="display: flex; gap: 8px;">
                                <input type="text" name="codigo_promocional" id="codigo_promocional" placeholder="AMORE10">
                                <button type="button" id="btnAplicarCupon" class="btn btn-outline">Aplicar</button>
                            </div>
                            <small id="msgCupon" class="text-muted" style="font-size: 0.76rem;"></small>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block btn-lg">
                        Continuar al pago
                    </button>
                </div>

                <!-- COLUMNA DERECHA: RESUMEN FIEL AL MOCKUP -->
                <aside class="summary-card">
                    <div class="summary-preview-art">
                        <img src="assets/img/regalo_amore.svg" alt="Vista previa del detalle">
                    </div>

                    <h3 id="res_titulo_producto" style="font-size: 1.35rem; font-weight: 700; margin-bottom: 14px;">
                        Detalle personalizado
                    </h3>

                    <div id="avisoComboActivo" class="alert alert-info" style="display: none; padding: 9px 12px; font-size: 0.81rem;">
                        Combo Amore activo: 5% de descuento adicional aplicado.
                    </div>

                    <div class="summary-line">
                        <span>Producto</span>
                        <strong id="res_subtotal">Bs 0.00</strong>
                    </div>
                    <div class="summary-line">
                        <span>Envío</span>
                        <strong id="res_envio">Bs 0.00</strong>
                    </div>
                    <div class="summary-line">
                        <span>Descuento</span>
                        <strong id="res_descuento">Bs 0.00</strong>
                    </div>
                    <div class="summary-line total">
                        <span>Total</span>
                        <strong id="res_total">Bs 0.00</strong>
                    </div>

                    <div class="blush-note">
                        Anticipo mínimo (50%): <strong id="res_anticipo" style="color: var(--amore-primary);">Bs 0.00</strong>
                    </div>

                    <p id="lblTiempoMinimo" class="text-muted" style="font-size: 0.8rem;">
                        Plazo mínimo: 24 horas de elaboración.
                    </p>
                </aside>

            </div>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
