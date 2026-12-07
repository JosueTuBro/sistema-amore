<?php
/**
 * Controlador unificado del módulo Cliente referenciado en Parte VIII (cliente.php)
 * Soporta ?vista=personalizar (CU04/CU05), ?vista=anticipo (CU06) y seguimiento por defecto (CU07/CU08).
 */
$vistaCliente = $_GET['vista'] ?? 'seguimiento';

if ($vistaCliente === 'personalizar') {
    require __DIR__ . '/pedido_nuevo.php';
} elseif ($vistaCliente === 'anticipo') {
    require __DIR__ . '/registrar_anticipo.php';
} else {
    require __DIR__ . '/mis_pedidos.php';
}
