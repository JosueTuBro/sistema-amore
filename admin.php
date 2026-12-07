<?php
require_once __DIR__ . '/config/conexion.php';
$admin = requerirRol(['Administrador']);

$tab = $_GET['tab'] ?? 'pedidos';
$tituloPagina = $tab === 'contabilidad' ? 'Balance financiero' : 'Gestión de pedidos';
$fechaDesde = $_GET['desde'] ?? '2026-11-01';
$fechaHasta = $_GET['hasta'] ?? date('Y-12-31');

// Exportación directa a Excel CSV UTF-8 (RF-52 / RN-22 / CP-22 / CP-23)
if (isset($_GET['exportar'])) {
    $tipoExp = $_GET['exportar'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Reporte_' . ucfirst($tipoExp) . '_Amore_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['SISTEMA WEB AMORE - REPORTE OFICIAL (' . strtoupper($tipoExp) . ')']);
    fputcsv($out, ['Periodo consultado:', formatoFecha($fechaDesde) . ' al ' . formatoFecha($fechaHasta), 'Fecha de generacion:', date('d/m/Y H:i:s')]);
    fputcsv($out, []);

    if ($tipoExp === 'ventas') {
        fputcsv($out, ['Codigo Pedido', 'Fecha', 'Cliente', 'Estado', 'Subtotal (Bs)', 'Descuento (Bs)', 'Envio (Bs)', 'Total (Bs)']);
        $stV = $pdo->prepare("
            SELECT p.*, u.nombre_completo AS cliente_nombre
            FROM pedido p INNER JOIN usuario u ON p.id_cliente = u.id_usuario
            WHERE p.estado NOT IN ('Cancelado', 'Anulado') AND DATE(p.fecha_pedido) BETWEEN ? AND ?
            ORDER BY p.fecha_pedido DESC
        ");
        $stV->execute([$fechaDesde, $fechaHasta]);
        foreach ($stV->fetchAll() as $v) {
            fputcsv($out, [$v['codigo_pedido'], formatoFecha($v['fecha_pedido'], true), $v['cliente_nombre'], $v['estado'], $v['subtotal'], $v['descuento'], $v['costo_envio'], $v['total']]);
        }
    } elseif ($tipoExp === 'compras') {
        fputcsv($out, ['Codigo Solicitud', 'Proveedor', 'Fecha Solicitud', 'Estado', 'Monto Total (Bs)']);
        $stC = $pdo->prepare("
            SELECT pm.*, u.nombre_completo, u.empresa
            FROM pedido_material pm INNER JOIN usuario u ON pm.id_proveedor = u.id_usuario
            WHERE DATE(pm.fecha_solicitud) BETWEEN ? AND ?
            ORDER BY pm.fecha_solicitud DESC
        ");
        $stC->execute([$fechaDesde, $fechaHasta]);
        foreach ($stC->fetchAll() as $c) {
            fputcsv($out, [$c['codigo_material'], $c['empresa'] ?: $c['nombre_completo'], formatoFecha($c['fecha_solicitud'], true), $c['estado'], $c['monto_total'] ?? '0.00']);
        }
    } else {
        fputcsv($out, ['ID', 'Fecha y Hora', 'Tipo', 'Origen / Categoria', 'Concepto', 'Monto (Bs)']);
        $stExp = $pdo->prepare("SELECT * FROM movimiento_contable WHERE DATE(fecha_movimiento) BETWEEN ? AND ? ORDER BY fecha_movimiento DESC");
        $stExp->execute([$fechaDesde, $fechaHasta]);
        foreach ($stExp->fetchAll() as $m) {
            fputcsv($out, [$m['id_movimiento'], formatoFecha($m['fecha_movimiento'], true), $m['tipo'], $m['categoria_contable'], $m['concepto'], number_format((float)$m['monto'], 2, '.', '')]);
        }
    }
    fclose($out);
    exit;
}

// ==============================================================================
// PROCESAMIENTO DE ACCIONES POST DEL ADMINISTRADOR (CU09..CU24)
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // CU14 & CU15: Verificar pago del pedido (Aprobar anticipo >= 50% o Solicitar corrección)
    if ($accion === 'verificar_pago') {
        $idPago = (int)$_POST['id_pago'];
        $idPedido = (int)$_POST['id_pedido'];
        $decision = $_POST['decision'] ?? '';
        $motivoRechazo = trim($_POST['motivo_rechazo'] ?? '');

        $stPed = $pdo->prepare("SELECT * FROM pedido WHERE id_pedido = ?");
        $stPed->execute([$idPedido]);
        $ped = $stPed->fetch();

        $stPag = $pdo->prepare("SELECT * FROM pago_comprobante WHERE id_pago = ?");
        $stPag->execute([$idPago]);
        $pag = $stPag->fetch();

        if ($ped && $pag) {
            if ($decision === 'aprobar') {
                if ((float)$pag['monto_pagado'] + 0.01 < (float)$ped['anticipo_minimo']) {
                    $_SESSION['flash_error'] = 'El pago no cubre el anticipo mínimo obligatorio del 50% (' . formatoBs($ped['anticipo_minimo']) . ') exigido por RN-23.';
                } else {
                    $nroCV = sprintf('CV-%s-%03d', date('Y'), $idPago);
                    $pdo->prepare("UPDATE pago_comprobante SET estado_pago = 'Aprobado', nro_comprobante_venta = ?, fecha_verificacion = ?, id_verificador = ? WHERE id_pago = ?")
                        ->execute([$nroCV, date('Y-m-d H:i:s'), $admin['id_usuario'], $idPago]);

                    cambiarEstadoPedido($pdo, $idPedido, 'Confirmado', $admin['id_usuario'], "Pago aprobado ({$nroCV}) por " . formatoBs($pag['monto_pagado']));

                    $pdo->prepare("INSERT INTO movimiento_contable (tipo, categoria_contable, concepto, monto, fecha_movimiento, id_pedido, id_usuario) VALUES ('Ingreso', 'Cobro de pedido', ?, ?, ?, ?, ?)")
                        ->execute(["Venta {$ped['codigo_pedido']} ({$nroCV})", $pag['monto_pagado'], date('Y-m-d H:i:s'), $idPedido, $admin['id_usuario']]);

                    registrarBitacora($pdo, $admin['id_usuario'], 'Verificación de pago', "Aprobado {$nroCV} por " . formatoBs($pag['monto_pagado']) . " en {$ped['codigo_pedido']}");
                    $_SESSION['flash_exito'] = "Anticipo aprobado: pedido {$ped['codigo_pedido']} confirmado, comprobante {$nroCV} emitido e ingreso contable registrado.";
                }
            } else {
                $motivo = $motivoRechazo ?: 'Comprobante ilegible o requiere corrección';
                $pdo->prepare("UPDATE pago_comprobante SET estado_pago = 'Rechazado', motivo_rechazo = ?, fecha_verificacion = ?, id_verificador = ? WHERE id_pago = ?")
                    ->execute([$motivo, date('Y-m-d H:i:s'), $admin['id_usuario'], $idPago]);
                cambiarEstadoPedido($pdo, $idPedido, 'Pendiente de pago', $admin['id_usuario'], 'Pago rechazado: ' . $motivo);
                registrarBitacora($pdo, $admin['id_usuario'], 'Verificación de pago', "Rechazado comprobante de {$ped['codigo_pedido']}: {$motivo}");
                $_SESSION['flash_aviso'] = "Se solicitó corrección del comprobante. El pedido {$ped['codigo_pedido']} volvió a Pendiente de pago.";
            }
        }
        header('Location: admin.php?tab=pedidos&revisar=' . $idPedido);
        exit;
    }

    // Guardar avance de elaboración y/o asignar repartidor (Pantalla 06 · Guardar y asignar entrega)
    if ($accion === 'guardar_y_asignar') {
        $idPedido = (int)$_POST['id_pedido'];
        $nuevoEst = $_POST['nuevo_estado'] ?? '';
        $idRep = !empty($_POST['id_repartidor']) ? (int)$_POST['id_repartidor'] : null;

        $stPed = $pdo->prepare("SELECT * FROM pedido WHERE id_pedido = ?");
        $stPed->execute([$idPedido]);
        $ped = $stPed->fetch();

        if ($ped) {
            $estActual = $ped['estado'];
            if (in_array($nuevoEst, ['En producción', 'Terminado', 'Entregado'], true) && $nuevoEst !== $estActual) {
                cambiarEstadoPedido($pdo, $idPedido, $nuevoEst, $admin['id_usuario'], "Estado de elaboración actualizado a {$nuevoEst}");
                registrarBitacora($pdo, $admin['id_usuario'], 'Cambio de estado', "Pedido {$ped['codigo_pedido']} pasó a {$nuevoEst}");
                $estActual = $nuevoEst;
            }

            if ($idRep && in_array($estActual, ['Terminado', 'No entregado'], true) && $ped['modalidad_entrega'] === 'Delivery') {
                if ($ped['estado'] === 'No entregado') {
                    $stZ = $pdo->prepare("SELECT costo_envio FROM zona_entrega WHERE id_zona = ?");
                    $stZ->execute([$ped['id_zona']]);
                    $extra = (float)$stZ->fetchColumn();
                    $pdo->prepare("UPDATE pedido SET costo_envio = costo_envio + ?, total = total + ?, estado = 'Terminado', id_repartidor = ? WHERE id_pedido = ?")
                        ->execute([$extra, $extra, $idRep, $idPedido]);
                    cambiarEstadoPedido($pdo, $idPedido, 'Terminado', $admin['id_usuario'], 'Reprogramación de entrega con costo logístico adicional de ' . formatoBs($extra));
                } else {
                    $pdo->prepare("UPDATE pedido SET id_repartidor = ? WHERE id_pedido = ?")->execute([$idRep, $idPedido]);
                }
                registrarBitacora($pdo, $admin['id_usuario'], 'Asignación de reparto', "Pedido {$ped['codigo_pedido']} asignado a repartidor ID {$idRep}");
            }
            $_SESSION['flash_exito'] = "Actualización guardada para el pedido {$ped['codigo_pedido']}.";
        }
        header('Location: admin.php?tab=pedidos&revisar=' . $idPedido);
        exit;
    }

    // CU16: Anular pedido con motivo obligatorio
    if ($accion === 'anular_pedido') {
        $idPedido = (int)$_POST['id_pedido'];
        $motivo = trim($_POST['motivo_anulacion'] ?? '');
        if ($motivo !== '') {
            cambiarEstadoPedido($pdo, $idPedido, 'Anulado', $admin['id_usuario'], 'Anulado: ' . $motivo);
            registrarBitacora($pdo, $admin['id_usuario'], 'Anulación de pedido', "Pedido ID {$idPedido} anulado. Motivo: {$motivo}");
            $_SESSION['flash_aviso'] = 'Pedido anulado conservando su historial en la base de datos (RN-10).';
        }
        header('Location: admin.php?tab=pedidos');
        exit;
    }

    // CU10: Crear o activar/desactivar categoría
    if ($accion === 'crear_categoria') {
        $nom = trim($_POST['nombre'] ?? '');
        $desc = trim($_POST['descripcion'] ?? '');
        if ($nom !== '') {
            $pdo->prepare("INSERT INTO categoria (nombre, descripcion, activo) VALUES (?, ?, 1)")->execute([$nom, $desc]);
            registrarBitacora($pdo, $admin['id_usuario'], 'Gestión de catálogo', "Categoría creada: {$nom}");
            $_SESSION['flash_exito'] = "Categoría «{$nom}» registrada.";
        }
        header('Location: admin.php?tab=catalogo');
        exit;
    }

    if ($accion === 'toggle_categoria') {
        $idC = (int)$_POST['id_categoria'];
        $act = (int)$_POST['activo'];
        $pdo->prepare("UPDATE categoria SET activo = ? WHERE id_categoria = ?")->execute([$act, $idC]);
        $_SESSION['flash_exito'] = 'Estado de la categoría actualizado.';
        header('Location: admin.php?tab=catalogo');
        exit;
    }

    // CU11: Registrar producto
    if ($accion === 'crear_producto') {
        $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
        $nombre = trim($_POST['nombre'] ?? '');
        $idCat = (int)$_POST['id_categoria'];
        $precio = (float)$_POST['precio_venta'];
        $costo = (float)$_POST['costo_produccion'];
        $horas = (int)($_POST['tiempo_elaboracion_horas'] ?? 24);
        $opciones = trim($_POST['opciones_personalizacion'] ?? '');
        $desc = trim($_POST['descripcion'] ?? '');
        $combo = isset($_POST['permite_combo']) ? 1 : 0;
        $imgUrl = 'assets/img/regalo_amore.svg';

        if (!empty($_FILES['imagen_producto']['name'])) {
            $sub = guardarArchivoSubido($_FILES['imagen_producto'], 'prod');
            if ($sub['ok']) {
                $imgUrl = $sub['ruta'];
            }
        }

        $stDup = $pdo->prepare("SELECT id_producto FROM producto WHERE codigo = ?");
        $stDup->execute([$codigo]);
        if ($stDup->fetch()) {
            $_SESSION['flash_error'] = "Ya existe un producto registrado con el código {$codigo} (RN-01).";
        } else {
            $pdo->prepare("
                INSERT INTO producto (codigo, nombre, descripcion, precio_venta, costo_produccion, imagen_url, opciones_personalizacion, tiempo_elaboracion_horas, permite_combo, activo, id_categoria)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
            ")->execute([$codigo, $nombre, $desc, $precio, $costo, $imgUrl, $opciones, $horas, $combo, $idCat]);
            registrarBitacora($pdo, $admin['id_usuario'], 'Registro de producto', "Producto {$codigo} ({$nombre}) registrado a " . formatoBs($precio));
            $_SESSION['flash_exito'] = "Producto {$codigo} publicado en el catálogo.";
        }
        header('Location: admin.php?tab=catalogo');
        exit;
    }

    // CU12 & CU13: Actualizar descripción, precio, costo y estado del producto con auditoría
    if ($accion === 'actualizar_producto') {
        $idP = (int)$_POST['id_producto'];
        $desc = trim($_POST['descripcion'] ?? '');
        $precio = (float)$_POST['precio_venta'];
        $costo = (float)$_POST['costo_produccion'];
        $activo = (int)$_POST['activo'];

        $stOld = $pdo->prepare("SELECT codigo, nombre, precio_venta, costo_produccion FROM producto WHERE id_producto = ?");
        $stOld->execute([$idP]);
        $old = $stOld->fetch();

        $pdo->prepare("UPDATE producto SET descripcion = ?, precio_venta = ?, costo_produccion = ?, activo = ? WHERE id_producto = ?")
            ->execute([$desc, $precio, $costo, $activo, $idP]);

        if ($old) {
            registrarBitacora(
                $pdo,
                $admin['id_usuario'],
                'Cambio de precio',
                "Producto {$old['codigo']}: Precio " . formatoBs($old['precio_venta']) . " -> " . formatoBs($precio) . " | Costo " . formatoBs($old['costo_produccion']) . " -> " . formatoBs($costo) . " | Activo={$activo}"
            );
        }
        $_SESSION['flash_exito'] = 'Producto actualizado y cambio asentado en auditoría.';
        header('Location: admin.php?tab=catalogo');
        exit;
    }

    // CU13: Registrar promoción
    if ($accion === 'crear_promocion') {
        $nom = trim($_POST['nombre'] ?? '');
        $pct = (float)$_POST['porcentaje_descuento'];
        $ini = $_POST['fecha_inicio'] ?? date('Y-m-d');
        $fin = $_POST['fecha_fin'] ?? date('Y-m-d');
        $idProd = !empty($_POST['id_producto']) ? (int)$_POST['id_producto'] : null;
        $idCat = (!$idProd && !empty($_POST['id_categoria'])) ? (int)$_POST['id_categoria'] : null;

        $pdo->prepare("INSERT INTO promocion (nombre, porcentaje_descuento, fecha_inicio, fecha_fin, activo, id_producto, id_categoria) VALUES (?, ?, ?, ?, 1, ?, ?)")
            ->execute([$nom, $pct, $ini, $fin, $idProd, $idCat]);
        registrarBitacora($pdo, $admin['id_usuario'], 'Configuración de promoción', "Promoción «{$nom}» ({$pct}%) del {$ini} al {$fin}");
        $_SESSION['flash_exito'] = 'Promoción configurada correctamente.';
        header('Location: admin.php?tab=catalogo');
        exit;
    }

    // CU18: Registrar pedido de material a proveedor
    if ($accion === 'crear_pedido_material') {
        $idProv = (int)$_POST['id_proveedor'];
        $fechaLim = $_POST['fecha_limite'] ?? date('Y-m-d', strtotime('+3 days'));
        $insumo1 = trim($_POST['nombre_insumo'] ?? '');
        $cant1 = max(1, (int)($_POST['cantidad'] ?? 1));
        $unidad1 = trim($_POST['unidad'] ?? 'unidades');
        $espec1 = trim($_POST['especificaciones'] ?? '');

        $insumo2 = trim($_POST['nombre_insumo_2'] ?? '');
        $cant2 = max(1, (int)($_POST['cantidad_2'] ?? 1));
        $unidad2 = trim($_POST['unidad_2'] ?? 'rollos');

        if ($insumo1 !== '') {
            $sec = (int)$pdo->query("SELECT COUNT(*) + 1 FROM pedido_material")->fetchColumn();
            $codMat = sprintf('MAT-%s-%03d', date('Y'), $sec);
            $pdo->prepare("INSERT INTO pedido_material (codigo_material, fecha_solicitud, fecha_limite, estado, observaciones, id_admin, id_proveedor) VALUES (?, ?, ?, 'Pendiente', 'Solicitud de abastecimiento', ?, ?)")
                ->execute([$codMat, date('Y-m-d H:i:s'), $fechaLim, $admin['id_usuario'], $idProv]);
            $idPM = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("INSERT INTO detalle_pedido_material (nombre_insumo, cantidad, unidad, especificaciones, id_pedido_material) VALUES (?, ?, ?, ?, ?)");
            $insItem->execute([$insumo1, $cant1, $unidad1, $espec1, $idPM]);
            if ($insumo2 !== '') {
                $insItem->execute([$insumo2, $cant2, $unidad2, $espec1, $idPM]);
            }

            registrarBitacora($pdo, $admin['id_usuario'], 'Solicitud de material', "Creada solicitud {$codMat} para proveedor ID {$idProv}");
            $_SESSION['flash_exito'] = "Solicitud {$codMat} enviada al proveedor.";
        }
        header('Location: admin.php?tab=materiales');
        exit;
    }

    // RF-40, RF-43, RF-46: Gestionar oferta y recepción de material
    if ($accion === 'gestionar_material') {
        $idPM = (int)$_POST['id_pedido_material'];
        $op = $_POST['operacion'] ?? '';
        $stPM = $pdo->prepare("SELECT * FROM pedido_material WHERE id_pedido_material = ?");
        $stPM->execute([$idPM]);
        $pm = $stPM->fetch();

        if ($pm) {
            if ($op === 'aceptar_oferta') {
                $pdo->prepare("UPDATE pedido_material SET estado = 'Aceptado' WHERE id_pedido_material = ?")->execute([$idPM]);
                $_SESSION['flash_exito'] = "Cotización de {$pm['codigo_material']} aceptada.";
            } elseif ($op === 'rechazar_oferta') {
                $pdo->prepare("UPDATE pedido_material SET estado = 'Rechazado' WHERE id_pedido_material = ?")->execute([$idPM]);
                $_SESSION['flash_aviso'] = "Cotización de {$pm['codigo_material']} rechazada.";
            } elseif ($op === 'confirmar_recepcion') {
                $pdo->prepare("UPDATE pedido_material SET estado = 'Recibido' WHERE id_pedido_material = ?")->execute([$idPM]);
                $monto = (float)($pm['monto_total'] ?? 0);
                if ($monto > 0) {
                    $pdo->prepare("INSERT INTO movimiento_contable (tipo, categoria_contable, concepto, monto, fecha_movimiento, id_pedido_material, id_usuario) VALUES ('Egreso', 'Compra de material', ?, ?, ?, ?, ?)")
                        ->execute(["Compra de materiales {$pm['codigo_material']}", $monto, date('Y-m-d H:i:s'), $idPM, $admin['id_usuario']]);
                }
                registrarBitacora($pdo, $admin['id_usuario'], 'Recepción de material', "Confirmada recepción de {$pm['codigo_material']} y registrado egreso de " . formatoBs($monto));
                $_SESSION['flash_exito'] = "Recepción confirmada y egreso de " . formatoBs($monto) . " asentado automáticamente.";
            }
        }
        header('Location: admin.php?tab=materiales');
        exit;
    }

    // CU19: Registrar ingreso o egreso manual
    if ($accion === 'registrar_movimiento') {
        $tipo = $_POST['tipo'] ?? 'Egreso';
        $cat = $_POST['categoria_contable'] ?? 'Gasto de envío';
        $concepto = trim($_POST['concepto'] ?? '');
        $monto = (float)($_POST['monto'] ?? 0);
        if ($concepto !== '' && $monto > 0) {
            $pdo->prepare("INSERT INTO movimiento_contable (tipo, categoria_contable, concepto, monto, fecha_movimiento, id_usuario) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$tipo, $cat, $concepto, $monto, date('Y-m-d H:i:s'), $admin['id_usuario']]);
            registrarBitacora($pdo, $admin['id_usuario'], 'Registro contable', "{$tipo} manual ({$cat}): {$concepto} por " . formatoBs($monto));
            $_SESSION['flash_exito'] = 'Movimiento registrado en el balance financiero.';
        }
        header('Location: admin.php?tab=contabilidad');
        exit;
    }

    // CU09: Crear o activar/desactivar cuentas de usuarios
    if ($accion === 'crear_usuario') {
        $nom = trim($_POST['nombre_completo'] ?? '');
        $cor = strtolower(trim($_POST['correo'] ?? ''));
        $tel = trim($_POST['telefono'] ?? '');
        $emp = trim($_POST['empresa'] ?? '');
        $idRol = (int)$_POST['id_rol'];
        $clave = $_POST['contrasena'] ?? '123456';

        $stDup = $pdo->prepare("SELECT id_usuario FROM usuario WHERE correo = ?");
        $stDup->execute([$cor]);
        if ($stDup->fetch()) {
            $_SESSION['flash_error'] = 'Ese correo ya está asignado a otra cuenta.';
        } else {
            $hash = password_hash($clave, PASSWORD_BCRYPT);
            $pdo->prepare("INSERT INTO usuario (nombre_completo, correo, contrasena, telefono, empresa, activo, fecha_registro, id_rol) VALUES (?, ?, ?, ?, ?, 1, ?, ?)")
                ->execute([$nom, $cor, $hash, $tel, $emp ?: null, date('Y-m-d H:i:s'), $idRol]);
            registrarBitacora($pdo, $admin['id_usuario'], 'Gestión de usuario', "Cuenta creada para {$cor}");
            $_SESSION['flash_exito'] = "Usuario {$nom} registrado.";
        }
        header('Location: admin.php?tab=usuarios');
        exit;
    }

    if ($accion === 'toggle_usuario') {
        $idU = (int)$_POST['id_usuario'];
        $nuevoAct = (int)$_POST['activo'];
        if ($idU !== $admin['id_usuario']) {
            $pdo->prepare("UPDATE usuario SET activo = ? WHERE id_usuario = ?")->execute([$nuevoAct, $idU]);
            registrarBitacora($pdo, $admin['id_usuario'], 'Gestión de usuario', "Usuario ID {$idU} cambió estado activo={$nuevoAct}");
            $_SESSION['flash_exito'] = 'Estado de acceso actualizado sin eliminar su historial (RN-20).';
        }
        header('Location: admin.php?tab=usuarios');
        exit;
    }
}

$repartidoresActivos = $pdo->query("SELECT u.* FROM usuario u INNER JOIN rol r ON u.id_rol = r.id_rol WHERE r.nombre = 'Repartidor' AND u.activo = 1")->fetchAll();
$proveedoresActivos = $pdo->query("SELECT u.* FROM usuario u INNER JOIN rol r ON u.id_rol = r.id_rol WHERE r.nombre = 'Proveedor' AND u.activo = 1")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<main class="section-tight">
    <div class="container">

        <!-- ENCABEZADO DINÁMICO FIEL A PANTALLAS 06 Y 09 DEL MOCKUP -->
        <?php if ($tab === 'contabilidad'): ?>
            <div class="page-heading">
                <span class="eyebrow">CONTABILIDAD · <?= e(mb_strtoupper(formatoFecha($fechaDesde) . ' AL ' . formatoFecha($fechaHasta))) ?></span>
                <h1>Balance financiero</h1>
            </div>
        <?php else: ?>
            <div class="page-heading">
                <span class="eyebrow">ADMINISTRACIÓN</span>
                <h1><?= match ($tab) {
                    'catalogo'   => 'Catálogo y promociones',
                    'materiales' => 'Abastecimiento de materiales',
                    'usuarios'   => 'Usuarios y auditoría',
                    default      => 'Gestión de pedidos',
                } ?></h1>
            </div>
        <?php endif; ?>

        <!-- PESTAÑAS DEL PANEL ADMINISTRATIVO -->
        <div class="admin-tabs no-print">
            <a href="admin.php?tab=pedidos" class="admin-tab <?= $tab === 'pedidos' ? 'active' : '' ?>">Gestión de pedidos</a>
            <a href="admin.php?tab=contabilidad" class="admin-tab <?= $tab === 'contabilidad' ? 'active' : '' ?>">Balance financiero</a>
            <a href="admin.php?tab=catalogo" class="admin-tab <?= $tab === 'catalogo' ? 'active' : '' ?>">Catálogo y promociones</a>
            <a href="admin.php?tab=materiales" class="admin-tab <?= $tab === 'materiales' ? 'active' : '' ?>">Abastecimiento</a>
            <a href="admin.php?tab=usuarios" class="admin-tab <?= $tab === 'usuarios' ? 'active' : '' ?>">Usuarios y auditoría</a>
        </div>

        <?php if ($tab === 'pedidos'):
            $filtroEst = $_GET['estado'] ?? '';
            $filtroFecha = $_GET['fecha'] ?? '';
            $conds = [];
            $paramsP = [];
            if ($filtroEst !== '') {
                $conds[] = "p.estado = ?";
                $paramsP[] = $filtroEst;
            }
            if ($filtroFecha !== '') {
                $conds[] = "p.fecha_entrega = ?";
                $paramsP[] = $filtroFecha;
            }
            $whereP = !empty($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

            $stLista = $pdo->prepare("
                SELECT p.*, u.nombre_completo AS cliente_nombre, u.telefono AS cliente_tel,
                       rep.nombre_completo AS repartidor_nombre, z.nombre_zona
                FROM pedido p
                INNER JOIN usuario u ON p.id_cliente = u.id_usuario
                INNER JOIN zona_entrega z ON p.id_zona = z.id_zona
                LEFT JOIN usuario rep ON p.id_repartidor = rep.id_usuario
                {$whereP}
                ORDER BY (p.estado = 'Pago en revisión') DESC, p.id_pedido DESC
            ");
            $stLista->execute($paramsP);
            $listaPedidos = $stLista->fetchAll();

            // Pedido activo en el panel inferior de revisión/despacho (Pantalla 06)
            $idRevisar = (int)($_GET['revisar'] ?? 0);
            $pedidoActivo = null;
            foreach ($listaPedidos as $itemP) {
                if ($idRevisar > 0 && (int)$itemP['id_pedido'] === $idRevisar) {
                    $pedidoActivo = $itemP;
                    break;
                }
            }
            if (!$pedidoActivo && !empty($listaPedidos)) {
                $pedidoActivo = $listaPedidos[0];
            }

            $pagoActivo = null;
            if ($pedidoActivo) {
                $stPA = $pdo->prepare("SELECT * FROM pago_comprobante WHERE id_pedido = ? ORDER BY id_pago DESC LIMIT 1");
                $stPA->execute([$pedidoActivo['id_pedido']]);
                $pagoActivo = $stPA->fetch();
            }
        ?>
            <!-- 06 · GESTIÓN DE PEDIDOS Y REVISIÓN DE PAGO FIEL AL MOCKUP -->
            <section class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                    <h2 class="serif-title" style="font-size: 1.5rem;">Pagos por revisar y pedidos</h2>
                    <form method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <input type="hidden" name="tab" value="pedidos">
                        <input type="date" name="fecha" value="<?= e($filtroFecha) ?>" onchange="this.form.submit()" style="padding: 7px 11px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                        <select name="estado" onchange="this.form.submit()" style="padding: 7px 12px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                            <option value="">Todos los estados</option>
                            <?php foreach (['Pago en revisión','Pendiente de pago','Confirmado','En producción','Terminado','En ruta','Entregado','No entregado','Cancelado','Anulado'] as $est): ?>
                                <option value="<?= e($est) ?>" <?= $filtroEst === $est ? 'selected' : '' ?>><?= e($est) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($filtroEst !== '' || $filtroFecha !== ''): ?>
                            <a href="admin.php?tab=pedidos" class="btn btn-outline btn-sm">Limpiar</a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="table-wrap mb-4">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Pedido</th>
                                <th>Cliente</th>
                                <th>Entrega</th>
                                <th>Total</th>
                                <th>Anticipo (50%)</th>
                                <th>Estado</th>
                                <th>Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($listaPedidos as $lp):
                                $esSeleccionado = $pedidoActivo && ((int)$lp['id_pedido'] === (int)$pedidoActivo['id_pedido']);
                            ?>
                                <tr style="<?= $esSeleccionado ? 'background: #FFF6F9;' : '' ?>">
                                    <td><strong><?= e($lp['codigo_pedido']) ?></strong></td>
                                    <td><?= e($lp['cliente_nombre']) ?></td>
                                    <td class="text-muted"><?= formatoFecha($lp['fecha_entrega']) ?> · <?= e($lp['modalidad_entrega']) ?></td>
                                    <td><?= formatoBs($lp['total']) ?></td>
                                    <td><?= formatoBs($lp['anticipo_minimo']) ?></td>
                                    <td><span class="badge <?= claseEstado($lp['estado']) ?>"><?= e($lp['estado']) ?></span></td>
                                    <td>
                                        <a href="admin.php?tab=pedidos&revisar=<?= (int)$lp['id_pedido'] ?><?= $filtroEst ? '&estado=' . urlencode($filtroEst) : '' ?>" class="btn <?= $esSeleccionado ? 'btn-primary' : 'btn-outline' ?> btn-sm">
                                            <?= $esSeleccionado ? 'Seleccionado' : 'Gestionar' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pedidoActivo):
                    $idPedAct = (int)$pedidoActivo['id_pedido'];
                    $cubreMinimo = $pagoActivo && ((float)$pagoActivo['monto_pagado'] + 0.01 >= (float)$pedidoActivo['anticipo_minimo']);
                ?>
                    <div style="border-top: 1px solid var(--amore-border); padding-top: 22px;">
                        <div class="grid-2" style="gap: 28px;">
                            <!-- SUBPANEL IZQUIERDO: REVISIÓN DEL COMPROBANTE -->
                            <div>
                                <h3 style="font-size: 1.2rem; font-weight: 700; margin-bottom: 8px;">
                                    Revisión del comprobante · <?= e($pedidoActivo['codigo_pedido']) ?>
                                </h3>

                                <?php if ($pagoActivo): ?>
                                    <p style="margin-bottom: 12px;">
                                        <a href="<?= e($pagoActivo['archivo_comprobante']) ?>" target="_blank" style="color: var(--amore-primary); font-weight: 600; text-decoration: underline;">
                                            <?= e(basename($pagoActivo['archivo_comprobante'])) ?>
                                        </a>
                                        <span class="text-muted" style="font-size: 0.84rem;"> · <?= e($pagoActivo['metodo_pago']) ?> (<?= e($pagoActivo['estado_pago']) ?>)</span>
                                    </p>

                                    <div class="blush-note">
                                        <div><strong>Monto registrado: <?= formatoBs($pagoActivo['monto_pagado']) ?></strong></div>
                                        <div style="font-size: 0.84rem; margin-top: 4px;">
                                            <?= $cubreMinimo
                                                ? 'Cubre el anticipo mínimo del 50% (' . formatoBs($pedidoActivo['anticipo_minimo']) . ').'
                                                : 'No alcanza el anticipo mínimo del 50% (' . formatoBs($pedidoActivo['anticipo_minimo']) . ').' ?>
                                        </div>
                                    </div>

                                    <?php if ($pagoActivo['estado_pago'] === 'En revisión'): ?>
                                        <form method="POST" class="mt-3">
                                            <input type="hidden" name="accion" value="verificar_pago">
                                            <input type="hidden" name="id_pago" value="<?= (int)$pagoActivo['id_pago'] ?>">
                                            <input type="hidden" name="id_pedido" value="<?= $idPedAct ?>">
                                            <div class="form-group mb-2">
                                                <input type="text" name="motivo_rechazo" placeholder="Motivo en caso de solicitar corrección (opcional al aprobar)">
                                            </div>
                                            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                                                <button type="submit" name="decision" value="aprobar" class="btn btn-primary">Aprobar anticipo</button>
                                                <button type="submit" name="decision" value="rechazar" class="btn btn-outline">Solicitar corrección</button>
                                            </div>
                                        </form>
                                    <?php elseif ($pagoActivo['estado_pago'] === 'Aprobado'): ?>
                                        <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px;">
                                            <a href="comprobante_venta.php?id_pedido=<?= $idPedAct ?>" target="_blank" class="btn btn-outline btn-sm">
                                                Ver comprobante <?= e($pagoActivo['nro_comprobante_venta']) ?>
                                            </a>
                                            <a href="comanda_produccion.php?id_pedido=<?= $idPedAct ?>" target="_blank" class="btn btn-soft btn-sm">
                                                Imprimir comanda
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="blush-note">
                                        El cliente aún no ha cargado el comprobante de anticipo para este pedido.
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- SUBPANEL DERECHO: ELABORACIÓN Y REPARTO -->
                            <div>
                                <form method="POST" class="form-grid">
                                    <input type="hidden" name="accion" value="guardar_y_asignar">
                                    <input type="hidden" name="id_pedido" value="<?= $idPedAct ?>">

                                    <div class="form-group">
                                        <label>Estado de elaboración</label>
                                        <select name="nuevo_estado">
                                            <option value="<?= e($pedidoActivo['estado']) ?>">Actual: <?= e($pedidoActivo['estado']) ?></option>
                                            <option value="En producción">En producción</option>
                                            <option value="Terminado">Listo (Terminado)</option>
                                            <?php if ($pedidoActivo['modalidad_entrega'] === 'Recojo en local'): ?>
                                                <option value="Entregado">Entregado en tienda</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label>Repartidor (se habilita cuando el pedido está Terminado)</label>
                                        <select name="id_repartidor">
                                            <option value="">— Sin asignar / Recojo en local —</option>
                                            <?php foreach ($repartidoresActivos as $ra): ?>
                                                <option value="<?= (int)$ra['id_usuario'] ?>" <?= (int)$pedidoActivo['id_repartidor'] === (int)$ra['id_usuario'] ? 'selected' : '' ?>>
                                                    <?= e($ra['nombre_completo']) ?> · Repartidor
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-block">
                                        Guardar y asignar entrega
                                    </button>
                                </form>

                                <?php if (!in_array($pedidoActivo['estado'], ['Entregado', 'Cancelado', 'Anulado'], true)): ?>
                                    <details class="mt-3" style="font-size: 0.82rem;">
                                        <summary style="cursor: pointer; color: #9F1D35; font-weight: 600;">Anular pedido administrativamente (CU16)</summary>
                                        <form method="POST" style="display: flex; gap: 8px; margin-top: 8px;">
                                            <input type="hidden" name="accion" value="anular_pedido">
                                            <input type="hidden" name="id_pedido" value="<?= $idPedAct ?>">
                                            <input type="text" name="motivo_anulacion" placeholder="Motivo obligatorio de anulación" required style="flex: 1; padding: 8px 10px; border: 1px solid var(--amore-border); border-radius: 8px;">
                                            <button type="submit" class="btn btn-danger btn-sm">Anular</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>

                        <p class="text-muted mt-3" style="font-size: 0.83rem;">
                            Al aprobar: confirmar pedido, emitir comprobante de venta y registrar automáticamente el ingreso contable.
                        </p>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'contabilidad'):
            $stBal = $pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN tipo = 'Ingreso' THEN monto ELSE 0 END), 0) AS ing,
                    COALESCE(SUM(CASE WHEN tipo = 'Egreso'  THEN monto ELSE 0 END), 0) AS egr
                FROM movimiento_contable
                WHERE DATE(fecha_movimiento) BETWEEN ? AND ?
            ");
            $stBal->execute([$fechaDesde, $fechaHasta]);
            $bal = $stBal->fetch();
            $utilidadPeriodo = (float)$bal['ing'] - (float)$bal['egr'];

            $stMovs = $pdo->prepare("SELECT * FROM movimiento_contable WHERE DATE(fecha_movimiento) BETWEEN ? AND ? ORDER BY fecha_movimiento DESC");
            $stMovs->execute([$fechaDesde, $fechaHasta]);
            $movimientos = $stMovs->fetchAll();

            $stTop = $pdo->prepare("
                SELECT pr.codigo, pr.nombre, SUM(dp.cantidad) AS cant_vendida, SUM(dp.subtotal_item) AS recaudado
                FROM detalle_pedido dp
                INNER JOIN producto pr ON dp.id_producto = pr.id_producto
                INNER JOIN pedido pe ON dp.id_pedido = pe.id_pedido
                WHERE pe.estado NOT IN ('Cancelado', 'Anulado')
                  AND DATE(pe.fecha_pedido) BETWEEN ? AND ?
                GROUP BY pr.id_producto, pr.codigo, pr.nombre
                ORDER BY cant_vendida DESC, recaudado DESC
            ");
            $stTop->execute([$fechaDesde, $fechaHasta]);
            $topProductos = $stTop->fetchAll();

            $stResVentas = $pdo->prepare("
                SELECT COUNT(*) AS cant_pedidos, COALESCE(SUM(total), 0) AS total_vendido
                FROM pedido
                WHERE estado NOT IN ('Cancelado', 'Anulado', 'Pendiente de pago')
                  AND DATE(fecha_pedido) BETWEEN ? AND ?
            ");
            $stResVentas->execute([$fechaDesde, $fechaHasta]);
            $resVentas = $stResVentas->fetch();
        ?>
            <!-- 09 · BALANCE FINANCIERO FIEL AL MOCKUP -->
            <div class="grid-3 mb-4">
                <div class="kpi-card">
                    <div class="kpi-label">Ingresos</div>
                    <div class="kpi-value"><?= formatoBs($bal['ing']) ?></div>
                    <div class="kpi-sub">Cobros aprobados</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Egresos</div>
                    <div class="kpi-value"><?= formatoBs($bal['egr']) ?></div>
                    <div class="kpi-sub">Materiales y operación</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Utilidad neta</div>
                    <div class="kpi-value"><?= formatoBs($utilidadPeriodo) ?></div>
                    <div class="kpi-sub">Ingresos menos egresos</div>
                </div>
            </div>

            <!-- FILTRO DE PERÍODO Y EXPORTACIONES (RN-22 / CP-20 / CP-22 / CP-23) -->
            <div class="card mb-4 no-print">
                <div style="display: flex; justify-content: space-between; align-items: end; flex-wrap: wrap; gap: 14px;">
                    <form method="GET" style="display: flex; gap: 12px; align-items: end; flex-wrap: wrap;">
                        <input type="hidden" name="tab" value="contabilidad">
                        <div class="form-group">
                            <label>Desde</label>
                            <input type="date" name="desde" value="<?= e($fechaDesde) ?>">
                        </div>
                        <div class="form-group">
                            <label>Hasta</label>
                            <input type="date" name="hasta" value="<?= e($fechaHasta) ?>">
                        </div>
                        <button type="submit" class="btn btn-primary">Consultar período</button>
                    </form>

                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="admin.php?tab=contabilidad&desde=<?= e($fechaDesde) ?>&hasta=<?= e($fechaHasta) ?>&exportar=excel" class="btn btn-outline btn-sm">Excel Balance (.csv)</a>
                        <a href="admin.php?tab=contabilidad&desde=<?= e($fechaDesde) ?>&hasta=<?= e($fechaHasta) ?>&exportar=ventas" class="btn btn-outline btn-sm">Excel Ventas (.csv)</a>
                        <a href="admin.php?tab=contabilidad&desde=<?= e($fechaDesde) ?>&hasta=<?= e($fechaHasta) ?>&exportar=compras" class="btn btn-outline btn-sm">Excel Compras (.csv)</a>
                        <button type="button" onclick="window.print()" class="btn btn-outline btn-sm">Exportar PDF</button>
                    </div>
                </div>
            </div>

            <!-- TABLA PRINCIPAL: MOVIMIENTOS RECIENTES (EXACTO A PANTALLA 09) -->
            <section class="card mb-4">
                <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
                    <h2 class="serif-title" style="font-size: 1.55rem;">Movimientos recientes</h2>
                    <span class="text-muted" style="font-size: 0.82rem;">
                        Ventas confirmadas del período: <strong><?= (int)$resVentas['cant_pedidos'] ?> pedidos</strong> (<?= formatoBs($resVentas['total_vendido']) ?>) · Generado el <?= date('d/m/Y H:i') ?>
                    </span>
                </div>

                <div class="table-wrap">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Concepto</th>
                                <th>Tipo</th>
                                <th>Monto</th>
                                <th>Origen</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($movimientos as $m):
                                $origen = match ($m['categoria_contable']) {
                                    'Cobro de pedido'    => 'Pago aprobado',
                                    'Compra de material' => 'Registro de compra',
                                    default              => $m['categoria_contable'],
                                };
                            ?>
                                <tr>
                                    <td><?= e($m['concepto']) ?></td>
                                    <td><?= e($m['tipo']) ?></td>
                                    <td><strong><?= formatoBs($m['monto']) ?></strong></td>
                                    <td class="text-muted"><?= e($origen) ?></td>
                                    <td class="text-muted"><?= formatoFecha($m['fecha_movimiento'], true) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid-2">
                <div class="card no-print">
                    <h3 class="serif-title mb-2" style="font-size: 1.3rem;">Registrar movimiento manual (CU19)</h3>
                    <form method="POST" class="form-grid">
                        <input type="hidden" name="accion" value="registrar_movimiento">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Tipo</label>
                                <select name="tipo">
                                    <option value="Egreso">Egreso</option>
                                    <option value="Ingreso">Ingreso</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Categoría</label>
                                <select name="categoria_contable">
                                    <option value="Gasto de envío">Gasto de envío</option>
                                    <option value="Compra de material">Compra menor de insumos</option>
                                    <option value="Otro">Operación general</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Monto (Bs)</label>
                                <input type="number" step="0.01" min="0.5" name="monto" required>
                            </div>
                            <div class="form-group">
                                <label>Concepto</label>
                                <input type="text" name="concepto" placeholder="Ej. Tarjetas kraft o envío" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Guardar movimiento</button>
                    </form>
                </div>

                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.3rem;">Productos más vendidos (CU24)</h3>
                    <div class="table-wrap">
                        <table class="amore-table">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Detalle</th>
                                    <th>Unid.</th>
                                    <th>Importe</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topProductos as $tp): ?>
                                    <tr>
                                        <td><?= e($tp['codigo']) ?></td>
                                        <td><strong><?= e($tp['nombre']) ?></strong></td>
                                        <td><?= (int)$tp['cant_vendida'] ?></td>
                                        <td><?= formatoBs($tp['recaudado']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'catalogo'):
            $cats = $pdo->query("SELECT * FROM categoria ORDER BY id_categoria")->fetchAll();
            $prods = $pdo->query("SELECT p.*, c.nombre AS cat_nombre FROM producto p INNER JOIN categoria c ON p.id_categoria = c.id_categoria ORDER BY p.id_producto DESC")->fetchAll();
        ?>
            <div class="grid-2 mb-4">
                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.35rem;">Registrar nuevo producto (CU11)</h3>
                    <form method="POST" enctype="multipart/form-data" class="form-grid">
                        <input type="hidden" name="accion" value="crear_producto">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Código único</label>
                                <input type="text" name="codigo" placeholder="AMR-011" required>
                            </div>
                            <div class="form-group">
                                <label>Categoría</label>
                                <select name="id_categoria" required>
                                    <?php foreach ($cats as $c): ?>
                                        <option value="<?= (int)$c['id_categoria'] ?>"><?= e($c['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Nombre comercial</label>
                            <input type="text" name="nombre" required>
                        </div>
                        <div class="grid-3">
                            <div class="form-group">
                                <label>Precio venta (Bs)</label>
                                <input type="number" step="0.01" name="precio_venta" required>
                            </div>
                            <div class="form-group">
                                <label>Costo prod. (Bs)</label>
                                <input type="number" step="0.01" name="costo_produccion" required>
                            </div>
                            <div class="form-group">
                                <label>Elaboración (h)</label>
                                <input type="number" name="tiempo_elaboracion_horas" value="24" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Opciones de personalización</label>
                            <input type="text" name="opciones_personalizacion" placeholder="Colores, nombres, dedicatoria...">
                        </div>
                        <div class="form-group">
                            <label>Descripción</label>
                            <textarea name="descripcion" rows="2"></textarea>
                        </div>
                        <div class="grid-2" style="align-items: center;">
                            <div class="form-group">
                                <label>Fotografía (JPG/PNG)</label>
                                <input type="file" name="imagen_producto" accept=".jpg,.jpeg,.png">
                            </div>
                            <label class="checkbox-row">
                                <input type="checkbox" name="permite_combo" value="1" checked>
                                <span>Habilitado para Combo -5%</span>
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary">Publicar producto</button>
                    </form>
                </div>

                <div class="form-grid">
                    <div class="card">
                        <h3 class="serif-title mb-2" style="font-size: 1.3rem;">Categorías del catálogo (CU10)</h3>
                        <form method="POST" class="form-grid mb-3">
                            <input type="hidden" name="accion" value="crear_categoria">
                            <div class="grid-2">
                                <input type="text" name="nombre" placeholder="Nueva categoría" required style="padding: 9px 12px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);">
                                <input type="text" name="descripcion" placeholder="Descripción breve" style="padding: 9px 12px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);">
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm">Registrar categoría</button>
                        </form>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <?php foreach ($cats as $c): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="accion" value="toggle_categoria">
                                    <input type="hidden" name="id_categoria" value="<?= (int)$c['id_categoria'] ?>">
                                    <input type="hidden" name="activo" value="<?= $c['activo'] ? 0 : 1 ?>">
                                    <button type="submit" class="btn <?= $c['activo'] ? 'btn-soft' : 'btn-outline' ?> btn-sm" title="Clic para activar/desactivar">
                                        <?= e($c['nombre']) ?> (<?= $c['activo'] ? 'Activa' : 'Inactiva' ?>)
                                    </button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="card">
                        <h3 class="serif-title mb-2" style="font-size: 1.3rem;">Configurar promoción (CU13)</h3>
                        <form method="POST" class="form-grid">
                            <input type="hidden" name="accion" value="crear_promocion">
                            <div class="grid-2">
                                <div class="form-group">
                                    <label>Nombre de campaña</label>
                                    <input type="text" name="nombre" placeholder="Promo Temporada" required>
                                </div>
                                <div class="form-group">
                                    <label>Descuento (%)</label>
                                    <input type="number" step="0.5" min="1" max="80" name="porcentaje_descuento" value="10" required>
                                </div>
                            </div>
                            <div class="grid-2">
                                <div class="form-group">
                                    <label>Inicio</label>
                                    <input type="date" name="fecha_inicio" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="form-group">
                                    <label>Fin</label>
                                    <input type="date" name="fecha_fin" value="<?= date('Y-12-31') ?>" required>
                                </div>
                            </div>
                            <div class="grid-2">
                                <div class="form-group">
                                    <label>Por producto</label>
                                    <select name="id_producto">
                                        <option value="">— O elegir categoría —</option>
                                        <?php foreach ($prods as $p): ?>
                                            <option value="<?= (int)$p['id_producto'] ?>"><?= e($p['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Por categoría</label>
                                    <select name="id_categoria">
                                        <option value="">— Ninguna —</option>
                                        <?php foreach ($cats as $c): ?>
                                            <option value="<?= (int)$c['id_categoria'] ?>"><?= e($c['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Guardar promoción</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card">
                <h3 class="serif-title mb-3" style="font-size: 1.35rem;">Productos registrados, precios y estado (CU12 / CU13)</h3>
                <div class="table-wrap">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th>Descripción</th>
                                <th>Venta (Bs)</th>
                                <th>Costo (Bs)</th>
                                <th>Estado</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prods as $pr): ?>
                                <tr>
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="actualizar_producto">
                                        <input type="hidden" name="id_producto" value="<?= (int)$pr['id_producto'] ?>">
                                        <td><strong><?= e($pr['codigo']) ?></strong></td>
                                        <td><?= e($pr['nombre']) ?><br><small class="text-muted"><?= e($pr['cat_nombre']) ?></small></td>
                                        <td><input type="text" name="descripcion" value="<?= e($pr['descripcion']) ?>" style="min-width: 210px; padding: 6px 9px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);"></td>
                                        <td><input type="number" step="0.01" name="precio_venta" value="<?= (float)$pr['precio_venta'] ?>" style="width: 90px; padding: 6px 8px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);"></td>
                                        <td><input type="number" step="0.01" name="costo_produccion" value="<?= (float)$pr['costo_produccion'] ?>" style="width: 90px; padding: 6px 8px; border: 1px solid var(--amore-border); border-radius: 8px; background: var(--amore-bg);"></td>
                                        <td>
                                            <select name="activo" style="padding: 6px 8px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                                                <option value="1" <?= $pr['activo'] ? 'selected' : '' ?>>Activo</option>
                                                <option value="0" <?= !$pr['activo'] ? 'selected' : '' ?>>Inactivo</option>
                                            </select>
                                        </td>
                                        <td><button type="submit" class="btn btn-outline btn-sm">Guardar</button></td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'materiales'):
            $pedidosMat = $pdo->query("
                SELECT pm.*, u.nombre_completo AS proveedor_nombre, u.empresa
                FROM pedido_material pm
                INNER JOIN usuario u ON pm.id_proveedor = u.id_usuario
                ORDER BY pm.id_pedido_material DESC
            ")->fetchAll();
        ?>
            <div class="grid-2 mb-4">
                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.35rem;">Registrar pedido de material (CU18)</h3>
                    <form method="POST" class="form-grid">
                        <input type="hidden" name="accion" value="crear_pedido_material">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Proveedor registrado</label>
                                <select name="id_proveedor" required>
                                    <?php foreach ($proveedoresActivos as $pa): ?>
                                        <option value="<?= (int)$pa['id_usuario'] ?>"><?= e($pa['empresa'] ?: $pa['nombre_completo']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Fecha límite</label>
                                <input type="date" name="fecha_limite" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
                            </div>
                        </div>
                        <div class="grid-3">
                            <div class="form-group">
                                <label>Material 1</label>
                                <input type="text" name="nombre_insumo" placeholder="Caja de regalo mediana" required>
                            </div>
                            <div class="form-group">
                                <label>Cantidad</label>
                                <input type="number" name="cantidad" value="20" min="1" required>
                            </div>
                            <div class="form-group">
                                <label>Unidad</label>
                                <input type="text" name="unidad" value="unidades" required>
                            </div>
                        </div>
                        <div class="grid-3">
                            <div class="form-group">
                                <label>Material 2 (opcional)</label>
                                <input type="text" name="nombre_insumo_2" placeholder="Cinta rosa">
                            </div>
                            <div class="form-group">
                                <label>Cantidad</label>
                                <input type="number" name="cantidad_2" value="5" min="1">
                            </div>
                            <div class="form-group">
                                <label>Unidad</label>
                                <input type="text" name="unidad_2" value="rollos">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Especificaciones técnicas</label>
                            <input type="text" name="especificaciones" placeholder="Color, tamaño y estándar de calidad">
                        </div>
                        <button type="submit" class="btn btn-primary">Enviar solicitud al proveedor</button>
                    </form>
                </div>

                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.35rem;">Control de abastecimiento y egresos</h3>
                    <p class="text-muted" style="font-size: 0.9rem; line-height: 1.7;">
                        Cada orden de material sigue la secuencia trazable: <strong>Pendiente &rarr; Ofertado &rarr; Aceptado &rarr; Entregado &rarr; Recibido</strong>.<br><br>
                        Cuando la administradora confirma la recepción física del pedido de material, el sistema genera automáticamente el asiento de <strong>Egreso</strong> en el Balance financiero (RN-14 / RF-46).
                    </p>
                </div>
            </div>

            <div class="card">
                <h3 class="serif-title mb-3" style="font-size: 1.35rem;">Solicitudes de material registradas</h3>
                <div class="table-wrap">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Solicitud</th>
                                <th>Proveedor</th>
                                <th>Fecha límite</th>
                                <th>Cotización</th>
                                <th>Estado</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pedidosMat as $pm): ?>
                                <tr>
                                    <td><strong><?= e($pm['codigo_material']) ?></strong></td>
                                    <td><?= e($pm['empresa'] ?: $pm['proveedor_nombre']) ?></td>
                                    <td><?= formatoFecha($pm['fecha_limite']) ?></td>
                                    <td><?= $pm['monto_total'] !== null ? formatoBs($pm['monto_total']) : 'Pendiente' ?></td>
                                    <td><span class="badge <?= claseEstado($pm['estado']) ?>"><?= e($pm['estado']) ?></span></td>
                                    <td>
                                        <form method="POST" style="display: flex; gap: 6px; flex-wrap: wrap;">
                                            <input type="hidden" name="accion" value="gestionar_material">
                                            <input type="hidden" name="id_pedido_material" value="<?= (int)$pm['id_pedido_material'] ?>">
                                            <?php if ($pm['estado'] === 'Ofertado'): ?>
                                                <button type="submit" name="operacion" value="aceptar_oferta" class="btn btn-primary btn-sm">Aceptar</button>
                                                <button type="submit" name="operacion" value="rechazar_oferta" class="btn btn-outline btn-sm">Rechazar</button>
                                            <?php elseif ($pm['estado'] === 'Entregado'): ?>
                                                <button type="submit" name="operacion" value="confirmar_recepcion" class="btn btn-primary btn-sm">Confirmar recepción</button>
                                            <?php else: ?>
                                                <small class="text-muted"><?= e($pm['observaciones']) ?></small>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'usuarios'):
            $usuariosLista = $pdo->query("SELECT u.*, r.nombre AS rol_nombre FROM usuario u INNER JOIN rol r ON u.id_rol = r.id_rol ORDER BY u.id_usuario ASC")->fetchAll();
            $rolesInternos = $pdo->query("SELECT * FROM rol WHERE nombre IN ('Repartidor', 'Proveedor', 'Administrador')")->fetchAll();

            // Filtros de auditoría (RF-54 / CP-21)
            $fTipo = trim($_GET['tipo_op'] ?? '');
            $fUsr = (int)($_GET['id_usr'] ?? 0);
            $fFecha = trim($_GET['fecha_op'] ?? '');
            $condB = [];
            $paramB = [];
            if ($fTipo !== '') {
                $condB[] = "b.tipo_operacion = ?";
                $paramB[] = $fTipo;
            }
            if ($fUsr > 0) {
                $condB[] = "b.id_usuario = ?";
                $paramB[] = $fUsr;
            }
            if ($fFecha !== '') {
                $condB[] = "DATE(b.fecha_hora) = ?";
                $paramB[] = $fFecha;
            }
            $whereB = !empty($condB) ? ('WHERE ' . implode(' AND ', $condB)) : '';
            $stBit = $pdo->prepare("
                SELECT b.*, u.nombre_completo
                FROM bitacora_operacion b
                INNER JOIN usuario u ON b.id_usuario = u.id_usuario
                {$whereB}
                ORDER BY b.id_bitacora DESC LIMIT 40
            ");
            $stBit->execute($paramB);
            $bitacora = $stBit->fetchAll();

            $tiposBitacora = $pdo->query("SELECT DISTINCT tipo_operacion FROM bitacora_operacion ORDER BY tipo_operacion")->fetchAll(PDO::FETCH_COLUMN);
        ?>
            <div class="grid-2 mb-4">
                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.35rem;">Crear cuenta interna (CU09)</h3>
                    <form method="POST" class="form-grid">
                        <input type="hidden" name="accion" value="crear_usuario">
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Nombre completo</label>
                                <input type="text" name="nombre_completo" required>
                            </div>
                            <div class="form-group">
                                <label>Rol asignado</label>
                                <select name="id_rol" required>
                                    <?php foreach ($rolesInternos as $ri): ?>
                                        <option value="<?= (int)$ri['id_rol'] ?>"><?= e($ri['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Correo de acceso</label>
                                <input type="email" name="correo" required>
                            </div>
                            <div class="form-group">
                                <label>Contraseña inicial</label>
                                <input type="text" name="contrasena" value="123456" required>
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Teléfono</label>
                                <input type="text" name="telefono">
                            </div>
                            <div class="form-group">
                                <label>Empresa (si es Proveedor)</label>
                                <input type="text" name="empresa">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Registrar usuario</button>
                    </form>
                </div>

                <div class="card">
                    <h3 class="serif-title mb-2" style="font-size: 1.35rem;">Control de acceso y roles</h3>
                    <div class="table-wrap" style="max-height: 340px; overflow-y: auto;">
                        <table class="amore-table">
                            <thead>
                                <tr>
                                    <th>Usuario</th>
                                    <th>Rol</th>
                                    <th>Estado</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usuariosLista as $ul): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($ul['nombre_completo']) ?></strong><br>
                                            <small class="text-muted"><?= e($ul['correo']) ?></small>
                                        </td>
                                        <td><?= e($ul['rol_nombre']) ?></td>
                                        <td><span class="badge <?= $ul['activo'] ? 'badge-entregado' : 'badge-cancelado' ?>"><?= $ul['activo'] ? 'Activo' : 'Inactivo' ?></span></td>
                                        <td>
                                            <?php if ((int)$ul['id_usuario'] !== $admin['id_usuario']): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="accion" value="toggle_usuario">
                                                    <input type="hidden" name="id_usuario" value="<?= (int)$ul['id_usuario'] ?>">
                                                    <input type="hidden" name="activo" value="<?= $ul['activo'] ? 0 : 1 ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm"><?= $ul['activo'] ? 'Desactivar' : 'Activar' ?></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                    <h3 class="serif-title" style="font-size: 1.35rem;">Historial de operaciones críticas (CU21)</h3>
                    <form method="GET" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                        <input type="hidden" name="tab" value="usuarios">
                        <select name="tipo_op" onchange="this.form.submit()" style="padding: 7px 10px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                            <option value="">Todos los tipos</option>
                            <?php foreach ($tiposBitacora as $tb): ?>
                                <option value="<?= e($tb) ?>" <?= $fTipo === $tb ? 'selected' : '' ?>><?= e($tb) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="id_usr" onchange="this.form.submit()" style="padding: 7px 10px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                            <option value="0">Todos los usuarios</option>
                            <?php foreach ($usuariosLista as $ul): ?>
                                <option value="<?= (int)$ul['id_usuario'] ?>" <?= $fUsr === (int)$ul['id_usuario'] ? 'selected' : '' ?>><?= e($ul['nombre_completo']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="date" name="fecha_op" value="<?= e($fFecha) ?>" onchange="this.form.submit()" style="padding: 6px 10px; border-radius: 8px; border: 1px solid var(--amore-border); background: var(--amore-bg);">
                    </form>
                </div>

                <div class="table-wrap">
                    <table class="amore-table">
                        <thead>
                            <tr>
                                <th>Fecha y hora</th>
                                <th>Usuario responsable</th>
                                <th>Tipo de operación</th>
                                <th>Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bitacora as $b): ?>
                                <tr>
                                    <td class="text-muted"><?= formatoFecha($b['fecha_hora'], true) ?></td>
                                    <td><strong><?= e($b['nombre_completo']) ?></strong></td>
                                    <td><span class="badge"><?= e($b['tipo_operacion']) ?></span></td>
                                    <td><?= e($b['detalle']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
