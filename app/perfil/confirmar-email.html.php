<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Confirmar alteração de e-mail</title>
    <link rel="stylesheet" href="./index.css">
</head>
<body>
    <main>
        <section>
            <h1>Confirmar alteração de e-mail</h1>
            <?php if ($linkValido): ?>
                <p>Clique abaixo para validar este endereço como o novo e-mail da conta.</p>
                <input id="token-confirmacao" type="hidden" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <button id="confirmar-email" type="button">Confirmar</button>
                <p id="mensagem-confirmacao" class="mensagem" role="status" hidden></p>
            <?php else: ?>
                <p>O link informado é inválido.</p>
            <?php endif; ?>
            <a href="./">Voltar para Minha conta</a>
        </section>
    </main>
    <?php if ($linkValido): ?><script src="./confirmar-email.js"></script><?php endif; ?>
</body>
</html>