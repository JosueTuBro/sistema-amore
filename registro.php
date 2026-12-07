<?php
require_once __DIR__ . '/config/conexion.php';
$tituloPagina = 'Crear una cuenta';

if (usuarioActual()) {
    header('Location: index.php');
    exit;
}

$error = null;
$nombre = '';
$correo = '';
$telefono = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre_completo'] ?? '');
    $correo = trim(strtolower($_POST['correo'] ?? ''));
    $telefono = trim($_POST['telefono'] ?? '');
    $clave = $_POST['contrasena'] ?? '';
    $clave2 = $_POST['confirmar_contrasena'] ?? '';

    if ($nombre === '' || $correo === '' || $telefono === '' || $clave === '') {
        $error = 'Completa todos los campos obligatorios para registrar tu cuenta.';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa una dirección de correo electrónico válida.';
    } elseif (strlen($clave) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } elseif ($clave !== $clave2) {
        $error = 'Las contraseñas ingresadas no coinciden.';
    } else {
        $stCheck = $pdo->prepare("SELECT id_usuario FROM usuario WHERE correo = ?");
        $stCheck->execute([$correo]);
        if ($stCheck->fetch()) {
            $error = 'Ya existe una cuenta registrada con ese correo electrónico. Inicia sesión o utiliza otro correo.';
        } else {
            $hash = password_hash($clave, PASSWORD_BCRYPT);
            $stRol = $pdo->query("SELECT id_rol FROM rol WHERE nombre = 'Cliente' LIMIT 1");
            $idRolCliente = (int)($stRol->fetchColumn() ?: 2);

            $ins = $pdo->prepare("
                INSERT INTO usuario (nombre_completo, correo, contrasena, telefono, empresa, activo, fecha_registro, id_rol)
                VALUES (?, ?, ?, ?, NULL, 1, ?, ?)
            ");
            $ins->execute([$nombre, $correo, $hash, $telefono, date('Y-m-d H:i:s'), $idRolCliente]);
            $nuevoId = (int)$pdo->lastInsertId();

            $_SESSION['usuario'] = [
                'id_usuario' => $nuevoId,
                'nombre'     => $nombre,
                'correo'     => $correo,
                'telefono'   => $telefono,
                'rol'        => 'Cliente',
            ];
            $_SESSION['flash_exito'] = "¡Cuenta creada correctamente, {$nombre}! Ya puedes personalizar tu pedido.";

            if (!empty($_SESSION['url_retorno'])) {
                $dest = $_SESSION['url_retorno'];
                unset($_SESSION['url_retorno']);
                header('Location: ' . $dest);
                exit;
            }
            header('Location: pedido_nuevo.php');
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="section-tight">
    <div class="container">
        <div class="auth-split">
            <div class="auth-promo-panel">
                <div>
                    <h1 class="display-serif">Cada detalle empieza<br>con una historia.</h1>
                    <p class="text-muted mt-3" style="font-size: 1rem;">
                        Crea tu cuenta de cliente para personalizar regalos, subir tu anticipo y seguir cada etapa de tu entrega.
                    </p>
                </div>

                <div class="gift-illustration-wrap">
                    <img src="assets/img/regalo_amore.svg" alt="Caja de regalo Amore" class="gift-vector">
                </div>

                <div class="text-muted" style="font-size: 0.78rem;">
                    Santa Cruz de la Sierra · Atención personalizada
                </div>
            </div>

            <div class="card auth-form-card">
                <h2 class="serif-heading">Crear una cuenta</h2>
                <p class="text-muted mt-1 mb-3" style="font-size: 0.9rem;">Regístrate como cliente en pocos pasos.</p>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" class="form-grid">
                    <div class="form-group">
                        <label>Nombre completo</label>
                        <input type="text" name="nombre_completo" value="<?= e($nombre) ?>" placeholder="Valeria Méndez Roca" required>
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Correo electrónico</label>
                            <input type="email" name="correo" value="<?= e($correo) ?>" placeholder="nombre@correo.com" required>
                        </div>
                        <div class="form-group">
                            <label>Teléfono de contacto</label>
                            <input type="text" name="telefono" value="<?= e($telefono) ?>" placeholder="70000000" required>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Contraseña</label>
                            <input type="password" name="contrasena" placeholder="Mínimo 6 caracteres" required>
                        </div>
                        <div class="form-group">
                            <label>Confirmar contraseña</label>
                            <input type="password" name="confirmar_contrasena" placeholder="••••••••" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Registrar cuenta</button>
                </form>

                <div class="mt-3">
                    <p class="text-muted mb-2" style="font-size: 0.88rem;">¿Ya tienes una cuenta registrada?</p>
                    <a href="login.php" class="btn btn-outline btn-block">Iniciar sesión</a>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
