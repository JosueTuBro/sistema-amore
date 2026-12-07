<?php
require_once __DIR__ . '/config/conexion.php';
$tituloPagina = 'Catálogo Público';

$categorias = $pdo->query("SELECT * FROM categoria WHERE activo = 1 ORDER BY id_categoria")->fetchAll();

$hoy = date('Y-m-d');
$sqlProductos = "
    SELECT p.*, c.nombre AS categoria_nombre,
           (SELECT MAX(pr.porcentaje_descuento)
            FROM promocion pr
            WHERE pr.activo = 1
              AND :hoy1 BETWEEN pr.fecha_inicio AND pr.fecha_fin
              AND (pr.id_producto = p.id_producto OR pr.id_categoria = p.id_categoria)
           ) AS descuento_vigente,
           (SELECT MIN(pr.fecha_fin)
            FROM promocion pr
            WHERE pr.activo = 1
              AND :hoy2 BETWEEN pr.fecha_inicio AND pr.fecha_fin
              AND (pr.id_producto = p.id_producto OR pr.id_categoria = p.id_categoria)
           ) AS fin_promocion
    FROM producto p
    INNER JOIN categoria c ON p.id_categoria = c.id_categoria
    WHERE p.activo = 1 AND c.activo = 1
    ORDER BY p.id_producto ASC
";
$stProd = $pdo->prepare($sqlProductos);
$stProd->execute([':hoy1' => $hoy, ':hoy2' => $hoy]);
$productos = $stProd->fetchAll();

$stPromos = $pdo->prepare("
    SELECT pr.*, p.nombre AS producto_nombre, c.nombre AS categoria_nombre
    FROM promocion pr
    LEFT JOIN producto p ON pr.id_producto = p.id_producto
    LEFT JOIN categoria c ON pr.id_categoria = c.id_categoria
    WHERE pr.activo = 1 AND :hoy BETWEEN pr.fecha_inicio AND pr.fecha_fin
    ORDER BY pr.porcentaje_descuento DESC
");
$stPromos->execute([':hoy' => $hoy]);
$promociones = $stPromos->fetchAll();

$zonas = $pdo->query("SELECT * FROM zona_entrega WHERE activo = 1 ORDER BY costo_envio ASC")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<main class="section">
    <div class="container">

        <!-- 01 · HERO EDITORIAL FIEL AL MOCKUP -->
        <section class="hero-banner">
            <div>
                <span class="eyebrow">HECHO PARA ALGUIEN ESPECIAL</span>
                <h1>Un detalle que cuenta tu historia.</h1>
                <p>Elige un regalo y personalízalo para esa persona especial.</p>
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <a href="pedido_nuevo.php" class="btn btn-primary">Crear mi detalle</a>
                    <a href="#zonas" class="btn btn-outline">Zonas y horarios</a>
                </div>
            </div>
            <div class="hero-art">
                <img src="assets/img/regalo_amore.svg" alt="Caja de regalo Amore">
            </div>
        </section>

        <!-- ENCABEZADO Y FILTROS DEL CATÁLOGO -->
        <section id="catalogo">
            <div class="section-header">
                <h2>Encuentra tu próximo detalle</h2>
                <span class="text-muted" style="font-size: 0.9rem;">Santa Cruz de la Sierra</span>
            </div>

            <div class="catalog-toolbar">
                <div class="category-pills">
                    <button type="button" class="cat-pill active" data-cat="todos">Todos</button>
                    <?php foreach ($categorias as $cat): ?>
                        <button type="button" class="cat-pill" data-cat="<?= (int)$cat['id_categoria'] ?>">
                            <?= e($cat['nombre']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="search-box">
                    <input type="search" id="buscadorCatalogo" placeholder="Buscar por nombre o detalle...">
                </div>
            </div>

            <!-- TARJETAS DE PRODUCTO MINIMALISTAS -->
            <div class="product-grid">
                <?php foreach ($productos as $prod):
                    $precioOriginal = (float)$prod['precio_venta'];
                    $descPct = (float)($prod['descuento_vigente'] ?? 0);
                    $precioFinal = $descPct > 0 ? $precioOriginal * (1 - $descPct / 100) : $precioOriginal;
                    $imgSubida = (!empty($prod['imagen_url']) && str_starts_with($prod['imagen_url'], 'uploads/')) ? $prod['imagen_url'] : null;
                ?>
                    <article class="product-card"
                             data-cat="<?= (int)$prod['id_categoria'] ?>"
                             data-nombre="<?= e(mb_strtolower($prod['nombre'] . ' ' . $prod['codigo'])) ?>"
                             data-desc="<?= e(mb_strtolower($prod['descripcion'] . ' ' . $prod['opciones_personalizacion'] . ' ' . $prod['categoria_nombre'])) ?>">
                        <div class="product-thumb">
                            <?php if ($imgSubida): ?>
                                <img src="<?= e($imgSubida) ?>" alt="<?= e($prod['nombre']) ?>">
                            <?php else: ?>
                                <img src="assets/img/regalo_amore.svg" alt="<?= e($prod['nombre']) ?>" class="gift-icon-thumb">
                            <?php endif; ?>

                            <?php if ($descPct > 0): ?>
                                <span class="promo-ribbon">-<?= number_format($descPct, 0) ?>% hasta <?= formatoFecha($prod['fin_promocion']) ?></span>
                            <?php endif; ?>
                            <?php if ($prod['permite_combo']): ?>
                                <span class="combo-tag">Combo -5%</span>
                            <?php endif; ?>
                        </div>

                        <div class="product-body">
                            <span class="product-code"><?= e($prod['codigo']) ?> · PERSONALIZABLE · <?= e(mb_strtoupper($prod['categoria_nombre'])) ?></span>
                            <h3 class="product-title"><?= e($prod['nombre']) ?></h3>
                            <p class="product-desc"><?= e($prod['descripcion']) ?></p>
                            <div class="product-submeta">
                                Opciones: <?= e($prod['opciones_personalizacion'] ?: 'Colores y dedicatoria') ?> · Elaboración: <?= (int)$prod['tiempo_elaboracion_horas'] ?> h
                            </div>

                            <div class="product-footer">
                                <div class="price-block">
                                    <?php if ($descPct > 0): ?>
                                        <span class="old-price"><?= formatoBs($precioOriginal) ?></span>
                                    <?php endif; ?>
                                    <span class="current-price"><?= formatoBs($precioFinal) ?></span>
                                </div>
                                <a href="pedido_nuevo.php?id_producto=<?= (int)$prod['id_producto'] ?>" class="btn btn-primary">
                                    Personalizar
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- PROMOCIONES Y ZONAS DE COBERTURA (RF-17, RF-18) -->
        <section id="zonas" class="mt-4" style="padding-top: 12px;">
            <div class="grid-2">
                <div class="card">
                    <span class="eyebrow">BENEFICIOS Y CAMPAÑAS</span>
                    <h3 class="serif-title mt-1 mb-2" style="font-size: 1.35rem;">Promociones vigentes</h3>
                    <p class="text-muted mb-3" style="font-size: 0.86rem;">
                        Combina 2 o más productos habilitados para obtener un <strong>5% de descuento automático</strong> e incluye una tarjeta de dedicatoria sin costo (Bs 0,00).
                    </p>
                    <?php if (empty($promociones)): ?>
                        <p class="text-muted" style="font-size: 0.86rem;">Los descuentos de temporada activos se aplican automáticamente al personalizar tu pedido.</p>
                    <?php else: ?>
                        <div style="display: flex; flex-direction: column; gap: 10px;">
                            <?php foreach ($promociones as $pr): ?>
                                <div class="blush-note" style="margin: 0; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                                    <div>
                                        <strong><?= e($pr['nombre']) ?></strong>
                                        <div class="text-muted" style="font-size: 0.78rem;">
                                            <?= e($pr['producto_nombre'] ?: 'Categoría: ' . $pr['categoria_nombre']) ?> · Vigente hasta <?= formatoFecha($pr['fecha_fin']) ?>
                                        </div>
                                    </div>
                                    <span class="badge">-<?= number_format((float)$pr['porcentaje_descuento'], 0) ?>%</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <span class="eyebrow">COBERTURA LOGÍSTICA</span>
                    <h3 class="serif-title mt-1 mb-2" style="font-size: 1.35rem;">Zonas de entrega y horarios</h3>
                    <p class="text-muted mb-2" style="font-size: 0.84rem;">
                        Recojo en local: 10:00–12:00 y 14:00–19:00 (Bs 0,00) · Delivery: 10:00–19:00.
                    </p>
                    <div class="table-wrap">
                        <table class="amore-table">
                            <thead>
                                <tr>
                                    <th>Zona en Santa Cruz de la Sierra</th>
                                    <th>Tarifa</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($zonas as $z): ?>
                                    <tr>
                                        <td><?= e($z['nombre_zona']) ?></td>
                                        <td><strong><?= (float)$z['costo_envio'] == 0 ? 'Sin costo (Bs 0.00)' : formatoBs($z['costo_envio']) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
