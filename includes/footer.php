<?php
$pagDock = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$tabDock = $_GET['tab'] ?? '';
?>
<!-- Selector rápido de las 9 pantallas del Mockup para demostración fluida -->
<div class="screen-dock no-print" title="Navegación rápida entre las 9 pantallas del Mockup Amore">
    <span class="dock-title">Vistas Mockup:</span>
    <a href="cambiar_vista.php?ir=visitante" class="<?= in_array($pagDock, ['index.php', 'catalogo.php'], true) ? 'active' : '' ?>">01 Catálogo</a>
    <a href="cambiar_vista.php?ir=login" class="<?= in_array($pagDock, ['login.php', 'registro.php'], true) ? 'active' : '' ?>">02 Acceso</a>
    <a href="cambiar_vista.php?ir=personalizar" class="<?= $pagDock === 'pedido_nuevo.php' ? 'active' : '' ?>">03 Personalizar</a>
    <a href="cambiar_vista.php?ir=anticipo" class="<?= $pagDock === 'registrar_anticipo.php' ? 'active' : '' ?>">04 Anticipo</a>
    <a href="cambiar_vista.php?ir=mis_pedidos" class="<?= in_array($pagDock, ['mis_pedidos.php', 'cliente.php'], true) ? 'active' : '' ?>">05 Seguimiento</a>
    <a href="cambiar_vista.php?ir=admin" class="<?= ($pagDock === 'admin.php' && $tabDock !== 'contabilidad') ? 'active' : '' ?>">06 Gestión</a>
    <a href="cambiar_vista.php?ir=repartidor" class="<?= $pagDock === 'repartidor.php' ? 'active' : '' ?>">07 Repartidor</a>
    <a href="cambiar_vista.php?ir=proveedor" class="<?= $pagDock === 'proveedor.php' ? 'active' : '' ?>">08 Material</a>
    <a href="cambiar_vista.php?ir=balance" class="<?= ($pagDock === 'admin.php' && $tabDock === 'contabilidad') ? 'active' : '' ?>">09 Balance</a>
</div>

<footer class="footer no-print">
    <div class="container footer-row">
        <span>SISTEMA WEB AMORE · Santa Cruz de la Sierra, Bolivia · Calle René Moreno #245</span>
        <span>Motor activo: <strong><?= e($motorActivo ?? 'MySQL 8.0 (amore_bd)') ?></strong> · <a href="instalar.php" style="color:var(--amore-primary); font-weight:600;">Configurar MySQL</a></span>
    </div>
</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
