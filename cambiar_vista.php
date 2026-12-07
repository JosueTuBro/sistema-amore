<?php
/**
 * Selector rápido de vistas y actores en 1 clic para recorrer las 9 pantallas del Mockup Amore.
 */
require_once __DIR__ . '/config/conexion.php';

$vista = $_GET['ir'] ?? 'visitante';

$cuentasDemo = [
    'cliente'    => 'camila@amore.bo',
    'admin'      => 'admin@amore.bo',
    'repartidor' => 'repartidor@amore.bo',
    'proveedor'  => 'proveedor@flores.bo',
];

if (in_array($vista, ['visitante', 'login', 'registro'], true)) {
    unset($_SESSION['usuario']);
    $dest = match ($vista) {
        'login'    => 'login.php',
        'registro' => 'registro.php',
        default    => 'index.php',
    };
    header('Location: ' . $dest);
    exit;
}

$perfilNecesario = match ($vista) {
    'personalizar', 'anticipo', 'mis_pedidos', 'comprobante' => 'cliente',
    'admin', 'balance', 'comanda'                            => 'admin',
    'repartidor'                                             => 'repartidor',
    'proveedor'                                              => 'proveedor',
    default                                                  => null,
};

if ($perfilNecesario && isset($cuentasDemo[$perfilNecesario])) {
    $st = $pdo->prepare("
        SELECT u.*, r.nombre AS rol_nombre
        FROM usuario u
        INNER JOIN rol r ON u.id_rol = r.id_rol
        WHERE u.correo = ?
        LIMIT 1
    ");
    $st->execute([$cuentasDemo[$perfilNecesario]]);
    $usr = $st->fetch();
    if ($usr) {
        $_SESSION['usuario'] = [
            'id_usuario' => (int)$usr['id_usuario'],
            'nombre'     => $usr['nombre_completo'],
            'correo'     => $usr['correo'],
            'telefono'   => $usr['telefono'],
            'rol'        => $usr['rol_nombre'],
        ];
    }
}

$destino = match ($vista) {
    'personalizar' => 'pedido_nuevo.php',
    'anticipo'     => 'registrar_anticipo.php',
    'mis_pedidos'  => 'mis_pedidos.php',
    'admin'        => 'admin.php?tab=pedidos',
    'balance'      => 'admin.php?tab=contabilidad',
    'repartidor'   => 'repartidor.php',
    'proveedor'    => 'proveedor.php',
    'comprobante'  => 'comprobante_venta.php?id_pedido=1',
    'comanda'      => 'comanda_produccion.php?id_pedido=3',
    default        => 'index.php',
};

header('Location: ' . $destino);
exit;
