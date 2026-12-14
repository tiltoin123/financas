<?php

declare(strict_types=1);

require_once '../../core/bootstrap.php';

use Services\ValidacaoEmail;

$token = strtolower(trim((string) ($_GET['token'] ?? '')));
$validado = false;

try {
    $validado = (new ValidacaoEmail())->validarToken($token);
} catch (Throwable $e) {
    error_log($e->getMessage());
}

$titulo = $validado ? 'E-mail validado' : 'Link inválido ou expirado';
$mensagem = $validado
    ? 'Seu e-mail foi validado. Você já pode entrar no sistema.'
    : 'Não foi possível validar este link. Tente entrar novamente para solicitar outro e-mail de validação.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="../login/index.css">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>
</head>
<body>
    <main>
        <h1><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></p>
        <p><a href="../login/index.php">Ir para o login</a></p>
    </main>
</body>
</html>