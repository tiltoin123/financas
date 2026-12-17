<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
    <title>Redefinir senha</title>
</head>
<body>
    <main id="redefinicao-senha">
        <h1>Redefinir senha</h1>

        <?php if ($tokenValido): ?>
            <p>Informe e confirme sua nova senha.</p>
            <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>
            <input id="token-redefinicao" type="hidden" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="campo">
                <label for="nova-senha">
                    <span class="rotulo-campo">Nova senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                    <input id="nova-senha" type="password" minlength="8" autocomplete="new-password"
                        aria-describedby="ajuda-nova-senha" title="Crie uma nova senha forte." required>
                </label>
            </div>
            <div class="campo">
                <label for="confirmacao-senha">
                    <span class="rotulo-campo">Confirme a nova senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                    <input id="confirmacao-senha" type="password" minlength="8" autocomplete="new-password"
                        aria-describedby="ajuda-nova-senha" title="Repita exatamente a nova senha." required>
                </label>
            </div>
            <small id="ajuda-nova-senha" class="ajuda-campo">A senha deve ter ao menos 8 caracteres, com maiúscula, minúscula, número e caractere especial.</small>
            <button id="salvar-nova-senha" type="button">Redefinir senha</button>
            <p id="mensagem-redefinicao" role="status" hidden></p>
        <?php else: ?>
            <p>O link de redefinição é inválido. Solicite um novo link na tela de login.</p>
        <?php endif; ?>

        <p><a href="./index.php">Voltar para o login</a></p>
    </main>

    <?php if ($tokenValido): ?>
        <script src="./redefinir-senha.js"></script>
    <?php endif; ?>
</body>
</html>