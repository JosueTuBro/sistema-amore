<?php
/**
 * Configuración central y conexión PDO - Sistema Web Amore
 * Motor exclusivo: MySQL 8.0 / MariaDB (esquema amore_bd, InnoDB, utf8mb4).
 */

date_default_timezone_set('America/La_Paz');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// RNF-04: Cierre automático de sesión tras 30 minutos (1800 s) de inactividad
$tiempoMaximoInactividad = 1800;
if (isset($_SESSION['ultima_actividad']) && (time() - $_SESSION['ultima_actividad'] > $tiempoMaximoInactividad)) {
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['flash_aviso'] = 'Por seguridad, tu sesión se cerró tras 30 minutos de inactividad.';
}
$_SESSION['ultima_actividad'] = time();

// Parámetros de conexión al servidor MySQL 8.0 (amore_bd)
$db_host = '127.0.0.1';
$db_port = '3307';
$db_name = 'amore_bd';
$db_user = 'root';
$db_pass = '';

$pdo = null;
$motorActivo = 'MySQL 8.0 (amore_bd)';
$errorConexionBD = null;

try {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 3,
    ]);
} catch (PDOException $e) {
    $errorConexionBD = $e->getMessage();
    $paginaActual = basename($_SERVER['PHP_SELF'] ?? '');
    if ($paginaActual !== 'instalar.php') {
        header('Location: instalar.php');
        exit;
    }
}

function e(?string $texto): string {
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function formatoBs($monto): string {
    return 'Bs ' . number_format((float)$monto, 2, '.', ',');
}

function formatoFecha(?string $fecha, bool $conHora = false): string {
    if (!$fecha) {
        return '—';
    }
    $ts = strtotime($fecha);
    if (!$ts) {
        return $fecha;
    }
    return date($conHora ? 'd/m/Y H:i' : 'd/m/Y', $ts);
}

function usuarioActual(): ?array {
    return $_SESSION['usuario'] ?? null;
}

function requerirRol(array $rolesPermitidos): array {
    $u = usuarioActual();
    if (!$u) {
        $_SESSION['url_retorno'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        $_SESSION['flash_aviso'] = 'Inicia sesión o crea una cuenta para continuar con tu pedido.';
        header('Location: login.php');
        exit;
    }
    if (!in_array($u['rol'], $rolesPermitidos, true)) {
        http_response_code(403);
        $_SESSION['flash_error'] = 'Acceso restringido: esta sección corresponde al rol ' . implode(' o ', $rolesPermitidos) . '.';
        header('Location: index.php');
        exit;
    }
    return $u;
}

function registrarBitacora(PDO $pdo, int $idUsuario, string $tipoOperacion, string $detalle): void {
    $stmt = $pdo->prepare(
        "INSERT INTO bitacora_operacion (tipo_operacion, detalle, fecha_hora, id_usuario)
         VALUES (:tipo, :detalle, :fecha, :usr)"
    );
    $stmt->execute([
        ':tipo'    => $tipoOperacion,
        ':detalle' => $detalle,
        ':fecha'   => date('Y-m-d H:i:s'),
        ':usr'     => $idUsuario,
    ]);
}

function cambiarEstadoPedido(PDO $pdo, int $idPedido, string $nuevoEstado, int $idUsuario, ?string $observacion = null): void {
    $st = $pdo->prepare("SELECT estado FROM pedido WHERE id_pedido = ?");
    $st->execute([$idPedido]);
    $actual = $st->fetch();
    $estadoAnterior = $actual ? $actual['estado'] : null;

    $upd = $pdo->prepare("UPDATE pedido SET estado = ?, motivo_estado = COALESCE(?, motivo_estado) WHERE id_pedido = ?");
    $upd->execute([$nuevoEstado, $observacion, $idPedido]);

    $ins = $pdo->prepare(
        "INSERT INTO historial_estado_pedido (estado_anterior, estado_nuevo, observacion, fecha_cambio, id_pedido, id_usuario)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $ins->execute([$estadoAnterior, $nuevoEstado, $observacion, date('Y-m-d H:i:s'), $idPedido, $idUsuario]);
}

function guardarArchivoSubido(array $archivo, string $prefijo = 'doc'): array {
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'mensaje' => 'Selecciona una imagen JPG, PNG o documento PDF válido.'];
    }
    $maxBytes = 5 * 1024 * 1024;
    if ($archivo['size'] > $maxBytes) {
        return ['ok' => false, 'mensaje' => 'El archivo supera el tamaño máximo permitido de 5 MB (RNF-06).'];
    }
    $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
        return ['ok' => false, 'mensaje' => 'Formato no permitido: solo se aceptan archivos JPG, PNG o PDF (RNF-06).'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $archivo['tmp_name']);
    finfo_close($finfo);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
        return ['ok' => false, 'mensaje' => 'El contenido del archivo no corresponde a una imagen JPG/PNG o documento PDF válido.'];
    }

    $carpeta = __DIR__ . '/../uploads';
    if (!is_dir($carpeta)) {
        mkdir($carpeta, 0775, true);
    }
    $nombreFinal = $prefijo . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($archivo['tmp_name'], $carpeta . '/' . $nombreFinal)) {
        return ['ok' => false, 'mensaje' => 'No fue posible almacenar el archivo en el servidor.'];
    }
    return ['ok' => true, 'ruta' => 'uploads/' . $nombreFinal];
}

function claseEstado(string $estado): string {
    $mapa = [
        'Pendiente de pago' => 'badge-pendiente',
        'Pago en revisión'  => 'badge-revision',
        'Confirmado'        => 'badge-confirmado',
        'En producción'     => 'badge-produccion',
        'Terminado'         => 'badge-terminado',
        'En ruta'           => 'badge-ruta',
        'Entregado'         => 'badge-entregado',
        'No entregado'      => 'badge-fallo',
        'Cancelado'         => 'badge-cancelado',
        'Anulado'           => 'badge-anulado',
        'Aprobado'          => 'badge-entregado',
        'En revisión'       => 'badge-revision',
        'Rechazado'         => 'badge-fallo',
        'Pendiente'         => 'badge-pendiente',
        'Ofertado'          => 'badge-revision',
        'Aceptado'          => 'badge-confirmado',
        'Retrasado'         => 'badge-fallo',
        'Recibido'          => 'badge-entregado',
    ];
    return $mapa[$estado] ?? 'badge-pendiente';
}
