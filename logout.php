<?php
session_start();
session_unset();
session_destroy();
session_start();
$_SESSION['flash_aviso'] = 'Has cerrado tu sesión correctamente.';
header('Location: index.php');
exit;
