<?php

/** @var Models\Lancamento[] $lancamentos */
/** @var Models\Categoria[] $categorias */
/** @var array<int, string> $nomesCategoria */

$h = fn(?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$dataBr = fn(?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Lançamentos</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined">
    <link rel="stylesheet" href="./index.css">
    <link rel="stylesheet" href="../estilos/form-help.css">
</head>

<body>
    <h1>Lançamentos</h1>

    <p><a href="../home/index.php">Voltar</a></p>

    <button type="button" id="nova" title="Cadastre uma receita ou despesa única ou mensal.">Novo lançamento</button>

    <?php if (!$lancamentos): ?>
        <p>Nenhum lançamento cadastrado ainda.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Tipo</th>
                    <th>Valor (R$)</th>
                    <th>Repetição</th>
                    <th>Início</th>
                    <th>Fim</th>
                    <th>Categoria</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lancamentos as $r): ?>
                    <tr>
                        <td><?= $h($r->nome) ?></td>
                        <td><?= $r->valor < 0 ? 'Despesa' : 'Receita' ?></td>
                        <td><?= number_format(abs($r->valor), 2, ',', '.') ?></td>
                        <td><?= $r->periodicidade === 'mensal' ? 'Mensal (dia ' . $r->diaDoMes . ')' : 'Única' ?></td>
                        <td><?= $dataBr($r->dataInicio) ?></td>
                        <td><?= $r->periodicidade === 'mensal' ? ($r->dataFim ? $dataBr($r->dataFim) : 'Sem fim') : '—' ?></td>
                        <td><?= $h($r->categoriaId !== null ? ($nomesCategoria[$r->categoriaId] ?? 'Sem categoria') : 'Sem categoria') ?></td>
                        <td>
                            <button type="button" class="editar"
                                data-id="<?= $r->id ?>"
                                data-tipo="<?= $r->valor < 0 ? 'despesa' : 'receita' ?>"
                                data-nome="<?= $h($r->nome) ?>"
                                data-descricao="<?= $h($r->descricao) ?>"
                                data-valor="<?= number_format(abs($r->valor), 2, '.', '') ?>"
                                data-categoria-id="<?= $r->categoriaId ?? '' ?>"
                                data-periodicidade="<?= $h($r->periodicidade) ?>"
                                data-data-inicio="<?= $h($r->dataInicio) ?>"
                                data-data-fim="<?= $r->periodicidade === 'mensal' ? $h($r->dataFim) : '' ?>">
                                Editar
                            </button>
                            <button type="button" class="excluir" data-id="<?= $r->id ?>">Apagar</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <dialog id="modal" data-hoje="<?= date('Y-m-d') ?>">
        <h2 id="modal-titulo">Novo lançamento</h2>
        <p class="legenda-obrigatorios"><span class="obrigatorio">*</span> Campos obrigatórios</p>

        <div id="aviso-edicao" class="ajuda-info" hidden>
            <button class="ajuda-info__botao" type="button" aria-label="Informações sobre a edição do lançamento" aria-expanded="false" aria-controls="ajuda-edicao-lancamento" title="Informações sobre a edição"><span class="material-symbols-outlined" aria-hidden="true">info</span></button>
            <div id="ajuda-edicao-lancamento" class="ajuda-info__balao" role="status">Mudanças em valor, nome e categoria valem só para os meses ainda não fechados. Meses já fechados não são alterados.</div>
        </div>

        <input type="hidden" id="id">

        <fieldset>
            <legend>Tipo <span class="obrigatorio" aria-hidden="true">*</span></legend>
            <label><input type="radio" name="tipo" value="despesa" title="Saída de dinheiro"> Despesa</label>
            <label><input type="radio" name="tipo" value="receita" title="Entrada de dinheiro"> Receita</label>
        </fieldset>

        <label><span class="rotulo-campo">Nome <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="text" id="nome" maxlength="150" placeholder="Ex.: Aluguel ou Salário"
                title="Use um nome curto para identificar o lançamento." required>
        </label>

        <label>Descrição
            <input type="text" id="descricao" maxlength="255" placeholder="Detalhes adicionais"
                title="Informação complementar exibida como dica na linha do painel.">
        </label>

        <label><span class="rotulo-campo">Valor (R$) <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="number" id="valor" step="0.01" min="0.01" max="99999999.99"
                inputmode="decimal" placeholder="0,00" title="Valor entre R$ 0,01 e R$ 99.999.999,99." required>
        </label>

        <label>Categoria
            <select id="categoria_id" title="Agrupa o lançamento para facilitar organização e relatórios.">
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

        <label><span class="rotulo-campo">Repetição <span class="obrigatorio" aria-hidden="true">*</span></span>
            <select id="periodicidade" title="Escolha se o lançamento acontece uma vez ou todos os meses.">
                <option value="unica">Única (acontece uma vez)</option>
                <option value="mensal">Mensal</option>
            </select>
        </label>

        <label><span class="rotulo-campo">Data (ou início, se for mensal) <span class="obrigatorio" aria-hidden="true">*</span></span>
            <input type="date" id="data_inicio" aria-describedby="ajuda-data-inicio"
                title="Na repetição mensal, esta data define o início e o dia da recorrência." required>
        </label>
        <small id="ajuda-data-inicio" class="ajuda-campo">Na repetição mensal, esta data define o dia da cobrança ou recebimento.</small>

        <label id="linha-data-fim">Data final
            <input type="date" id="data_fim" title="Última data da repetição mensal. Deixe vazio para continuar sem prazo final.">
        </label>

        <button type="button" id="salvar">Salvar</button>
        <button type="button" id="cancelar">Cancelar</button>
    </dialog>

    <script type="module" src="./index.js"></script>
</body>

</html>