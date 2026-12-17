<!DOCTYPE html>
<html lang="pt">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
    <title>Finanças</title>
</head>

<body>
    <p><a href="../home/index.php">Voltar</a></p>
    <div id="cadastro-form">
        <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>
        <div class="campo">
            <label for="nome">
                <span class="rotulo-campo">Nome <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="nome" type="text" name="nome" maxlength="100" autocomplete="name"
                    placeholder="Ex.: Maria da Silva" title="Informe seu nome com até 100 caracteres." required>
            </label>
        </div>
        <div class="campo">
            <label for="email">
                <span class="rotulo-campo">E-mail <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="email" type="email" name="email" maxlength="100" autocomplete="email"
                    placeholder="nome@exemplo.com" title="Informe um endereço de e-mail válido." required>
            </label>
        </div>
        <div class="campo">
            <label for="senha">
                <span class="rotulo-campo">Senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="senha" type="password" name="senha" minlength="8" autocomplete="new-password"
                    aria-describedby="ajuda-senha" title="Crie uma senha forte com pelo menos 8 caracteres." required>
            </label>
            <small id="ajuda-senha" class="ajuda-campo">Mínimo de 8 caracteres, com maiúscula, minúscula, número e caractere especial.</small>
        </div>
        <div class="campo">
            <label for="repetir-senha">
                <span class="rotulo-campo">Repetir Senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="repetir-senha" type="password" name="repetir-senha" minlength="8"
                    autocomplete="new-password" title="Digite exatamente a mesma senha informada acima." required>
            </label>
        </div>
        <button id="cadastrar" type="button">Cadastrar</button>
    </div>

    <script src="./index.js"></script>

</body>

</html>