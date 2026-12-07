<?php
/**
 * Configuración e Importación Directa a MySQL 8.0 (amore_bd) - Sistema Web Amore
 * Conecta con MySQL Server 8.0 / XAMPP e importa base_datos_amore.sql actualizando config/conexion.php.
 */
session_start();
date_default_timezone_set('America/La_Paz');

$mensajeError = null;

$host = $_POST['db_host'] ?? '127.0.0.1';
$port = $_POST['db_port'] ?? '3306';
$user = $_POST['db_user'] ?? 'root';
$pass = $_POST['db_pass'] ?? '';
$name = $_POST['db_name'] ?? 'amore_bd';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdoTemp = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE                 => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    ]);

    if (isset($_POST['importar_sql'])) {
        $rutaSql = realpath(__DIR__ . '/base_datos_amore.sql');
        if (!$rutaSql || !file_exists($rutaSql)) {
            throw new Exception('No se encontró base_datos_amore.sql en la carpeta raíz del proyecto.');
        }
        $contenidoSql = file_get_contents($rutaSql);
        if ($name !== 'amore_bd') {
            $contenidoSql = str_replace('amore_bd', $name, $contenidoSql);
        }
        $contenidoSql = preg_replace('/\/\*.*?\*\//s', '', $contenidoSql);
        $lineasLimpias = [];
        foreach (explode("\n", $contenidoSql) as $linea) {
            $trim = trim($linea);
            if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                continue;
            }
            $lineasLimpias[] = $linea;
        }
        foreach (explode(';', implode("\n", $lineasLimpias)) as $sentencia) {
            $sentencia = trim($sentencia);
            if ($sentencia !== '') {
                $stmt = $pdoTemp->prepare($sentencia);
                $stmt->execute();
                $stmt->closeCursor();
            }
        }
    } else {
        $stmt = $pdoTemp->prepare("USE `{$name}`");
        $stmt->execute();
        $stmt->closeCursor();
    }

        // Actualizar credenciales directamente en config/conexion.php para mantener limpio el directorio config/
        $rutaConexion = __DIR__ . '/config/conexion.php';
        $codigo = file_get_contents($rutaConexion);
        $reemplazos = [
            '/^\$db_host\s*=\s*.*?;/m' => '$db_host = ' . var_export($host, true) . ';',
            '/^\$db_port\s*=\s*.*?;/m' => '$db_port = ' . var_export($port, true) . ';',
            '/^\$db_name\s*=\s*.*?;/m' => '$db_name = ' . var_export($name, true) . ';',
            '/^\$db_user\s*=\s*.*?;/m' => '$db_user = ' . var_export($user, true) . ';',
            '/^\$db_pass\s*=\s*.*?;/m' => '$db_pass = ' . var_export($pass, true) . ';',
        ];
        foreach ($reemplazos as $patron => $nuevo) {
            $codigo = preg_replace($patron, $nuevo, $codigo, 1);
        }
        file_put_contents($rutaConexion, $codigo);

        $_SESSION['flash_exito'] = "Conexión establecida con MySQL 8.0 ({$name}). El Sistema Web Amore está listo.";
        header('Location: index.php');
        exit;
    } catch (Exception $ex) {
        $mensajeError = 'No se pudo conectar con MySQL: ' . $ex->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Conexión MySQL 8.0 — Amore</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<header class="navbar">
    <div class="container navbar-inner">
        <a href="instalar.php" class="brand">
            <img src="assets/img/logo-amore.png" alt="Logo Amore" class="brand-logo">
            <div class="brand-text">
                <strong>amore</strong>
                <span>DETALLES PERSONALIZADOS</span>
            </div>
        </a>
        <div class="nav-actions">
            <span class="role-indicator">Configuración MySQL 8.0</span>
        </div>
    </div>
</header>

<main class="container section-tight">
    <div class="auth-split">
        <div class="auth-promo-panel">
            <div>
                <span class="eyebrow">ARQUITECTURA FULL STACK PHP + MYSQL</span>
                <h1 class="display-serif mt-2">Base de datos relacional amore_bd.</h1>
                <p class="text-muted mt-3">
                    Conecta el sistema directamente con tu servidor local <strong>MySQL 8.0</strong> (o MariaDB en XAMPP) e importa las 15 tablas normalizadas con datos de prueba.
                </p>
            </div>
            <div class="gift-illustration-wrap">
                <img src="assets/img/regalo_amore.svg" alt="Detalle Amore" class="gift-vector">
            </div>
        </div>

        <div class="card auth-form-card">
            <h2 class="serif-heading">Conectar servidor MySQL</h2>
            <p class="text-muted mb-3" style="font-size: 0.9rem;">Ingresa las credenciales de tu motor MySQL local (puerto 3306).</p>

            <?php if ($mensajeError): ?>
                <div class="alert alert-error"><?= htmlspecialchars($mensajeError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" class="form-grid">
                <div class="grid-2">
                    <div class="form-group">
                        <label>Servidor (Host)</label>
                        <input type="text" name="db_host" value="<?= htmlspecialchars($host, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Puerto</label>
                        <input type="text" name="db_port" value="<?= htmlspecialchars($port, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label>Usuario MySQL</label>
                        <input type="text" name="db_user" value="<?= htmlspecialchars($user, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Contraseña MySQL</label>
                        <input type="password" name="db_pass" value="<?= htmlspecialchars($pass, ENT_QUOTES, 'UTF-8') ?>" placeholder="Vacío en XAMPP o tu clave root">
                    </div>
                </div>
                <div class="form-group">
                    <label>Esquema de Base de Datos</label>
                    <input type="text" name="db_name" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <label class="checkbox-row">
                    <input type="checkbox" name="importar_sql" value="1" checked>
                    <span>Crear e importar automáticamente las 15 tablas pobladas desde <strong>base_datos_amore.sql</strong></span>
                </label>
                <button type="submit" class="btn btn-primary btn-block">Conectar e iniciar Amore</button>
            </form>
        </div>
    </div>
</main>
</body>
</html>
