<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Finanças</title>
</head>

<body>

    <div id="login-form">
        <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>
        <div class="campo">
            <label for="email">
                <span class="rotulo-campo">E-mail <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="email" type="email" name="email" maxlength="100" autocomplete="email"
                    placeholder="nome@exemplo.com" title="Informe o e-mail cadastrado. Este campo também é usado para recuperar a senha."
                    value="<?= htmlspecialchars((string) ($_GET['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </label>
        </div>
        <div class="campo">
            <label for="senha">
                <span class="rotulo-campo">Senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="senha" type="password" name="senha" autocomplete="current-password"
                    title="Informe a senha da sua conta." required>
            </label>
        </div>
        <button id="logar" type="button">Entrar</button>
        <button id="esqueci-senha" type="button"
            title="Envia um link de redefinição para o e-mail preenchido acima.">Esqueci minha senha</button>
        <p id="mensagem-login" role="status" hidden></p>
        <div id="cadastro">
            <p>Ainda não tem conta?</p>
            <a id="cadastrar" href="../cadastro/index.php">Cadastre-se</a>
        </div>
    </div>

    <script src="./index.js"></script>

</body>

</html>