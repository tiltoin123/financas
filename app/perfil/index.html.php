<?php
$h = fn(?string $valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $h(\Core\Csrf::token()) ?>">
    <title>Minha conta</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
</head>
<body>
    <main>
        <header>
            <div>
                <h1>Minha conta</h1>
                <p>Altere seus dados de acesso e identificação.</p>
            </div>
            <a href="../home/">Voltar ao painel</a>
        </header>

        <section>
            <h2>Nome</h2>
            <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>
            <label for="nome"><span class="rotulo-campo">Nome <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="nome" type="text" maxlength="100" value="<?= $h($usuario->getNome()) ?>"
                    autocomplete="name" placeholder="Ex.: Maria da Silva" title="Informe seu nome com até 100 caracteres." required>
            </label>
            <button id="salvar-nome" type="button">Salvar nome</button>
            <p id="mensagem-nome" class="mensagem" role="status" hidden></p>
        </section>

        <section>
            <h2>Senha</h2>
            <label for="senha-atual"><span class="rotulo-campo">Senha atual <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="senha-atual" type="password" autocomplete="current-password"
                    title="Confirme sua identidade usando a senha atual." required>
            </label>
            <label for="nova-senha"><span class="rotulo-campo">Nova senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="nova-senha" type="password" minlength="8" autocomplete="new-password"
                    aria-describedby="ajuda-senha-perfil" title="A nova senha deve ser diferente da atual." required>
            </label>
            <label for="confirmacao-senha"><span class="rotulo-campo">Confirme a nova senha <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="confirmacao-senha" type="password" minlength="8" autocomplete="new-password"
                    aria-describedby="ajuda-senha-perfil" title="Repita exatamente a nova senha." required>
            </label>
            <small id="ajuda-senha-perfil" class="ajuda-campo">Mínimo de 8 caracteres, com maiúscula, minúscula, número e caractere especial.</small>
            <button id="alterar-senha" type="button">Alterar senha</button>
            <p id="mensagem-senha" class="mensagem" role="status" hidden></p>
        </section>

        <section>
            <h2>E-mail</h2>
            <p>E-mail atual: <strong><?= $h($usuario->getEmail()) ?></strong></p>
            <div class="ajuda-info">
                <button class="ajuda-info__botao" type="button" aria-label="Informações sobre a alteração de e-mail" aria-expanded="false" aria-controls="ajuda-alteracao-email" title="Informações sobre a alteração de e-mail"><span class="material-symbols-outlined" aria-hidden="true">info</span></button>
                <div id="ajuda-alteracao-email" class="ajuda-info__balao" role="status"><strong>Importante:</strong> trocar o e-mail exige validar o novo endereço. Depois de solicitar, mantenha esta página aberta e acesse o link enviado. A troca só será efetivada após essa validação.</div>
            </div>

            <?php if ($usuario->getEmailPendente() !== null): ?>
                <div class="pendente">
                    <p>Alteração aguardando validação para <strong><?= $h($usuario->getEmailPendente()) ?></strong>.</p>
                    <small>Se você recarregou ou saiu da tela que iniciou a solicitação, cancele e solicite novamente para concluir com segurança.</small>
                    <?php if ($usuario->getEmailAlteracaoExpiracao() !== null): ?>
                        <small>Os links expiram em <?= $h($usuario->getEmailAlteracaoExpiracao()->format('d/m/Y H:i')) ?>.</small>
                    <?php endif; ?>
                    <button id="verificar-email" type="button" title="Consulta se o novo endereço já foi confirmado pelo link recebido.">Já validei o novo e-mail</button>
                    <button id="cancelar-email" class="perigo" type="button" title="Descarta a solicitação pendente e mantém o e-mail atual.">Cancelar alteração</button>
                </div>
            <?php endif; ?>

            <label for="novo-email"><span class="rotulo-campo">Novo e-mail <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="novo-email" type="email" maxlength="100" autocomplete="email"
                    placeholder="novo@exemplo.com" title="O link de confirmação será enviado para este endereço." required>
            </label>
            <label for="confirmacao-email"><span class="rotulo-campo">Confirme o novo e-mail <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="confirmacao-email" type="email" maxlength="100" autocomplete="email"
                    placeholder="novo@exemplo.com" title="Repita o novo endereço de e-mail." required>
            </label>
            <label for="senha-email"><span class="rotulo-campo">Senha atual <span class="obrigatorio" aria-hidden="true">*</span></span>
                <input id="senha-email" type="password" autocomplete="current-password"
                    title="A senha atual é necessária para autorizar a troca de e-mail." required>
            </label>
            <button id="alterar-email" type="button">Solicitar alteração</button>
            <p id="mensagem-email" class="mensagem" role="status" hidden></p>
        </section>
    </main>
    <script type="module" src="./index.js"></script>
</body>
</html>