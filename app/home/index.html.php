<?php

/** @var Models\Categoria[] $categorias */
/** @var string $mesAtual */

$h = fn(?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Painel</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
</head>

<body>
    <main id="painel" data-mes="<?= $h($mesAtual) ?>">
        <h1>Painel</h1>
        <nav class="menu-principal" aria-label="Navegação principal">
            <a class="menu-principal__item" href="../lancamento/index.php">Lançamentos</a>
            <a class="menu-principal__item" href="../categoria/index.php">Categorias</a>
            <a class="menu-principal__item" href="../perfil/index.php">Minha conta</a>
            <a class="menu-principal__item menu-principal__item--sair" href="../logout/index.php">Sair</a>
        </nav>
        <section id="navegacao">
            <button type="button" id="mes-anterior" title="Exibir o mês anterior" aria-label="Mês anterior">&larr;</button>
            <strong id="mes-titulo"></strong>
            <button type="button" id="mes-proximo" title="Exibir o próximo mês" aria-label="Próximo mês">&rarr;</button>
            <button type="button" id="mes-hoje" title="Voltar ao mês atual">Mês atual</button>
        </section>

        <section id="numeros">
            <div><span>Saldo atual</span> <strong id="saldo-atual">—</strong></div>
            <div title="Estimativa do saldo após considerar todos os lançamentos previstos até o fim do mês."><span>Saldo previsto no fim do mês</span> <strong id="saldo-previsto">—</strong></div>
            <div><span>Receitas do mês</span> <strong id="receitas">—</strong></div>
            <div><span>Despesas do mês</span> <strong id="despesas">—</strong></div>
        </section>

        <section id="fechamento">
            <span id="situacao-mes"></span>
            <button type="button" id="fechar-mes"
                title="Consolida os lançamentos previstos deste mês e dos meses anteriores ainda abertos." hidden>Fechar mês</button>
        </section>

        <section>
            <h2>Lançamentos</h2>

            <p id="lista-vazia" hidden>Nenhum lançamento neste mês.</p>

            <table id="tabela" hidden>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Nome</th>
                        <th>Categoria</th>
                        <th>Valor</th>
                        <th>Situação</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="lancamentos"></tbody>
            </table>
        </section>
    </main>

    <dialog id="modal-ocorrencia">
        <h2>Editar lançamento</h2>
        <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>

        <div class="ajuda-info">
            <button class="ajuda-info__botao" type="button" aria-label="Informações sobre a edição em mês fechado" aria-expanded="false" aria-controls="ajuda-mes-fechado" title="Informações sobre a edição"><span class="material-symbols-outlined" aria-hidden="true">info</span></button>
            <div id="ajuda-mes-fechado" class="ajuda-info__balao" role="status">Este mês já está fechado: ao salvar, os saldos dos meses fechados a partir dele são refeitos.</div>
        </div>

        <input type="hidden" id="ocorrencia-id">

        <fieldset>
            <legend>Tipo <span class="obrigatorio" aria-hidden="true">*</span></legend>
            <label><input type="radio" name="ocorrencia-tipo" value="despesa" title="Saída de dinheiro"> Despesa</label>
            <label><input type="radio" name="ocorrencia-tipo" value="receita" title="Entrada de dinheiro"> Receita</label>
        </fieldset>

        <label><span class="rotulo-campo">Nome <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="text" id="ocorrencia-nome" maxlength="150" placeholder="Ex.: Aluguel ou Salário"
                title="Nome exibido neste mês fechado." required>
        </label>

        <label>Descrição
            <input type="text" id="ocorrencia-descricao" maxlength="255" placeholder="Detalhes adicionais"
                title="Informação complementar desta ocorrência.">
        </label>

        <label><span class="rotulo-campo">Valor (R$) <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="number" id="ocorrencia-valor" step="0.01" min="0.01" max="99999999.99"
                inputmode="decimal" placeholder="0,00" title="Valor entre R$ 0,01 e R$ 99.999.999,99." required>
        </label>

        <label>Categoria
            <select id="ocorrencia-categoria" title="Agrupa esta ocorrência para organização e relatórios.">
                <option value="">Sem categoria</option>
                <?php foreach (['despesa' => 'Despesas', 'receita' => 'Receitas'] as $tipo => $rotulo): ?>
                    <optgroup label="<?= $rotulo ?>">
                        <?php foreach ($categorias as $c): ?>
                            <?php if ($c->tipo === $tipo): ?>
                                <option value="<?= $c->id ?>"><?= $h($c->nome) ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </label>

        <label><span class="rotulo-campo">Data <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="date" id="ocorrencia-data" aria-describedby="ajuda-data-ocorrencia"
                title="A nova data deve permanecer em um mês já fechado." required>
        </label>
        <small id="ajuda-data-ocorrencia" class="ajuda-campo">A data precisa continuar em um mês já fechado.</small>

        <button type="button" id="ocorrencia-salvar">Salvar</button>
        <button type="button" id="ocorrencia-cancelar">Cancelar</button>
    </dialog>

    <script type="module" src="./index.js"></script>
</body>

</html>