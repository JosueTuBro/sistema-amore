<?php
require_once __DIR__ . '/config/conexion.php';
$tituloPagina = 'Iniciar sesión';

if (isset($_GET['producto'])) {
    $_SESSION['url_retorno'] = 'pedido_nuevo.php?id_producto=' . (int)$_GET['producto'];
}

if (usuarioActual()) {
    header('Location: index.php');
    exit;
}

$error = null;
$infoRecuperacion = null;

$_SESSION['intentos_login'] = $_SESSION['intentos_login'] ?? 0;
$_SESSION['bloqueo_hasta'] = $_SESSION['bloqueo_hasta'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['accion']) && $_POST['accion'] === 'recuperar') {
        $correoRec = trim($_POST['correo_recuperar'] ?? '');
        $infoRecuperacion = "Si el correo «{$correoRec}» se encuentra registrado, enviaremos un enlace para restablecer tu contraseña.";
    } else {
        if (time() < $_SESSION['bloqueo_hasta']) {
            $restante = max(1, (int)ceil(($_SESSION['bloqueo_hasta'] - time()) / 60));
            $error = "Cuenta bloqueada temporalmente tras 5 intentos fallidos (RNF-05). Intenta nuevamente en {$restante} minuto(s).";
        } else {
            $correo = trim($_POST['correo'] ?? '');
            $clave = $_POST['contrasena'] ?? '';

            $stmt = $pdo->prepare("
                SELECT u.*, r.nombre AS rol_nombre
                FROM usuario u
                INNER JOIN rol r ON u.id_rol = r.id_rol
                WHERE u.correo = ?
                LIMIT 1
            ");
            $stmt->execute([$correo]);
            $usr = $stmt->fetch();

            if (!$usr || !password_verify($clave, $usr['contrasena'])) {
                $_SESSION['intentos_login']++;
                if ($_SESSION['intentos_login'] >= 5) {
                    $_SESSION['bloqueo_hasta'] = time() + 300;
                    $error = 'Se alcanzó el límite de 5 intentos fallidos. Tu acceso se bloqueó temporalmente por 5 minutos (RNF-05).';
                } else {
                    $restantes = 5 - $_SESSION['intentos_login'];
                    $error = "Correo o contraseña incorrectos. Verifica tus datos ({$restantes} intento(s) disponible(s)).";
                }
            } elseif (!(bool)$usr['activo']) {
                $error = 'Esta cuenta se encuentra desactivada y no puede iniciar sesión (RN-20).';
            } else {
                $_SESSION['intentos_login'] = 0;
                $_SESSION['bloqueo_hasta'] = 0;
                $_SESSION['usuario'] = [
                    'id_usuario' => (int)$usr['id_usuario'],
                    'nombre'     => $usr['nombre_completo'],
                    'correo'     => $usr['correo'],
                    'telefono'   => $usr['telefono'],
                    'rol'        => $usr['rol_nombre'],
                ];

                if (!empty($_SESSION['url_retorno']) && $usr['rol_nombre'] === 'Cliente') {
                    $destino = $_SESSION['url_retorno'];
                    unset($_SESSION['url_retorno']);
                    header('Location: ' . $destino);
                    exit;
                }

                $rutasRol = [
                    'Administrador' => 'admin.php?tab=pedidos',
                    'Cliente'       => 'mis_pedidos.php',
                    'Repartidor'    => 'repartidor.php',
                    'Proveedor'     => 'proveedor.php',
                ];
                header('Location: ' . ($rutasRol[$usr['rol_nombre']] ?? 'index.php'));
                exit;
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- 02 · INICIAR SESIÓN Y ACCESO A REGISTRO FIEL AL MOCKUP -->
<main class="section-tight">
    <div class="container">
        <div class="auth-split">
            <div class="auth-promo-panel">
                <div>
                    <h1 class="display-serif">Cada detalle empieza<br>con una historia.</h1>
                    <p class="text-muted mt-3" style="font-size: 1rem;">
                        Personaliza tus regalos y consulta tus pedidos.
                    </p>
                </div>

                <div class="gift-illustration-wrap">
                    <img src="assets/img/regalo_amore.svg" alt="Caja de regalo Amore" class="gift-vector">
                </div>

                <div class="text-muted" style="font-size: 0.78rem;">
                    Acceso rápido de prueba (clave <code>123456</code>):
                    <a href="cambiar_vista.php?ir=mis_pedidos" style="color:var(--amore-primary); font-weight:600; margin-left:6px;">Cliente</a> ·
                    <a href="cambiar_vista.php?ir=admin" style="color:var(--amore-primary); font-weight:600;">Administradora</a> ·
                    <a href="cambiar_vista.php?ir=repartidor" style="color:var(--amore-primary); font-weight:600;">Repartidor</a> ·
                    <a href="cambiar_vista.php?ir=proveedor" style="color:var(--amore-primary); font-weight:600;">Proveedor</a>
                </div>
            </div>

            <div class="card auth-form-card">
                <h2 class="serif-heading">Bienvenida a Amore</h2>
                <p class="text-muted mt-1 mb-3" style="font-size: 0.9rem;">Inicia sesión para continuar con tu pedido.</p>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?= e($error) ?></div>
                <?php endif; ?>
                <?php if ($infoRecuperacion): ?>
                    <div class="alert alert-info"><?= e($infoRecuperacion) ?></div>
                <?php endif; ?>

                <form method="POST" class="form-grid">
                    <div class="form-group">
                        <label for="correo">Correo electrónico</label>
                        <input type="email" id="correo" name="correo" placeholder="nombre@correo.com" required>
                    </div>
                    <div class="form-group">
                        <label for="contrasena">Contraseña</label>
                        <input type="password" id="contrasena" name="contrasena" placeholder="••••••••" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Ingresar</button>
                </form>

                <div class="mt-3 pt-2">
                    <p class="text-muted mb-2" style="font-size: 0.88rem;">¿Todavía no tienes una cuenta?</p>
                    <a href="registro.php" class="btn btn-outline btn-block">Crear una cuenta</a>
                </div>

                <details class="mt-3" style="font-size: 0.82rem; color: var(--amore-muted);">
                    <summary style="cursor: pointer;">¿Olvidaste tu contraseña?</summary>
                    <form method="POST" class="form-grid mt-2">
                        <input type="hidden" name="accion" value="recuperar">
                        <div class="form-group">
                            <input type="email" name="correo_recuperar" placeholder="Ingresa tu correo registrado" required>
                        </div>
                        <button type="submit" class="btn btn-soft btn-sm">Enviar enlace de recuperación</button>
                    </form>
                </details>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
