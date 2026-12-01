<?php

$consulta = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../lancamento/index.php' . ($consulta !== '' ? '?' . $consulta : ''), true, 301);
exit;