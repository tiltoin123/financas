<!DOCTYPE html>
<html lang="pt">

<head>
    <link rel="stylesheet" href="./index.css">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Finanças</title>
</head>

<body>

    <div id="login-form">
        <div class="campo">
            <label for="email">
                Email
                <input id="email" type="email" name="email" value="<?= htmlspecialchars((string) ($_GET['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </label>
        </div>
        <div class="campo">
            <label for="senha">
                Senha
                <input id="senha" type="password" name="senha">
            </label>
        </div>
        <button id="logar" type="button">Entrar</button>
        <button id="esqueci-senha" type="button">Esqueci minha senha</button>
        <button id="reenviar-validacao" type="button">Reenviar validação de e-mail</button>
        <p id="mensagem-login" role="status" hidden></p>
        <div id="cadastro">
            <p>Ainda não tem conta?</p>
            <a id="cadastrar" href="../cadastro/index.php">Cadastre-se</a>
        </div>
    </div>

    <script src="./index.js"></script>

</body>

</html>