<?php

/**
 * TG — Teste de integração: consistência dos saldos mensais persistidos.
 * Instalar em tests/testar_saldos_cadeia.php e acessar pelo navegador.
 * Inspeciona dados de teste existentes, sem exigir autenticação ou criar tabelas.
 * Não altera registros. Remover o arquivo após executar.
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$linhas = [];
$ok = 0;
$falhas = 0;
$ignorados = 0;
function registrar(string $situacao, string $teste, string $detalhe = ''): void
{
    global $linhas, $ok, $falhas, $ignorados;
    if ($situacao === 'PASSOU') $ok++;
    elseif ($situacao === 'FALHOU') $falhas++;
    else $ignorados++;
    $linhas[] = compact('situacao', 'teste', 'detalhe');
}
function citar(string $identificador): string
{
    return '`' . str_replace('`', '``', $identificador) . '`';
}
function arredondarCentavos(mixed $n): int
{
    return (int) round((float)$n * 100);
}
function colunas(PDO $pdo, string $tabela): array
{
    $q = $pdo->query('SHOW COLUMNS FROM ' . citar($tabela));
    return array_column($q->fetchAll(PDO::FETCH_ASSOC), 'Field');
}
function escolhe(array $nomes, array $preferidos): ?string
{
    foreach ($preferidos as $p) if (in_array($p, $nomes, true)) return $p;
    return null;
}
try {
    require_once dirname(__DIR__) . '../../core/bootstrap.php';
    if (!class_exists('Core\\Db') || !method_exists('Core\\Db', 'con')) {
        throw new RuntimeException('Core\\Db::con() não está disponível.');
    }
    $pdo = \Core\Db::con();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $saldoTabela = escolhe($tabelas, ['saldos_mensais', 'saldo_mensal']);
    $eventoTabela = escolhe($tabelas, ['eventos', 'evento']);
    if (!$saldoTabela || !$eventoTabela) {
        throw new RuntimeException('Tabelas não encontradas. Esperado: saldos_mensais e eventos. Encontradas: ' . implode(', ', $tabelas));
    }
    $sc = colunas($pdo, $saldoTabela);
    $ec = colunas($pdo, $eventoTabela);
    $sUser = escolhe($sc, ['usuario_id', 'cod_usuario']);
    $sMes  = escolhe($sc, ['ano_mes', 'mes', 'referencia']);
    $sIni  = escolhe($sc, ['saldo_inicial']);
    $sFim  = escolhe($sc, ['saldo_final']);
    $sFechado = escolhe($sc, ['fechado', 'status']);
    $eUser = escolhe($ec, ['usuario_id', 'cod_usuario']);
    $eValor = escolhe($ec, ['valor']);
    $eMes = escolhe($ec, ['ano_mes', 'mes', 'referencia']);
    $eData = escolhe($ec, ['data', 'data_evento', 'data_prevista']);
    $faltando = [];
    foreach (compact('sUser', 'sMes', 'sIni', 'sFim', 'sFechado', 'eUser', 'eValor') as $nome => $col) if (!$col) $faltando[] = $nome;
    if (!$eMes && !$eData) $faltando[] = 'eMes/eData';
    if ($faltando) throw new RuntimeException('Colunas indispensáveis ausentes: ' . implode(', ', $faltando)
        . '. Colunas de saldos: ' . implode(', ', $sc) . '; eventos: ' . implode(', ', $ec));

    $sqlS = sprintf(
        'SELECT %s AS usuario, %s AS periodo, %s AS inicial, %s AS final, %s AS fechado FROM %s ORDER BY %s, %s',
        citar($sUser),
        citar($sMes),
        citar($sIni),
        citar($sFim),
        citar($sFechado),
        citar($saldoTabela),
        citar($sUser),
        citar($sMes)
    );
    $saldos = $pdo->query($sqlS)->fetchAll(PDO::FETCH_ASSOC);
    registrar('PASSOU', 'Conexão e estrutura', "Tabelas: {$saldoTabela}, {$eventoTabela}; saldos encontrados: " . count($saldos));
    if (!$saldos) registrar('IGNORADO', 'Cenários financeiros', 'Não existem saldos persistidos para conferir.');

    $mesExpr = $eMes ? citar($eMes) : 'DATE_FORMAT(' . citar($eData) . ', "%Y-%m")';
    $sqlE = sprintf(
        'SELECT COALESCE(SUM(%s),0) AS total FROM %s WHERE %s = :usuario AND %s = :periodo',
        citar($eValor),
        citar($eventoTabela),
        citar($eUser),
        $mesExpr
    );
    $evt = $pdo->prepare($sqlE);
    $ultimo = [];
    $periodos = [];
    foreach ($saldos as $s) {
        $usuario = (string)$s['usuario'];
        $periodo = (string)$s['periodo'];
        $chave = $usuario . '|' . $periodo;
        if (isset($periodos[$chave])) registrar('FALHOU', 'Período único', "Usuário {$usuario}, período {$periodo} duplicado");
        $periodos[$chave] = true;
        $fechado = in_array(strtolower((string)$s['fechado']), ['1', 'true', 'fechado'], true);
        if (!$fechado) continue;
        $evt->execute(['usuario' => $usuario, 'periodo' => $periodo]);
        $soma = $evt->fetchColumn();
        $esperado = arredondarCentavos($s['inicial']) + arredondarCentavos($soma);
        $obtido = arredondarCentavos($s['final']);
        registrar(
            $esperado === $obtido ? 'PASSOU' : 'FALHOU',
            'Saldo final = inicial + eventos',
            "Usuário {$usuario}; mês {$periodo}; inicial={$s['inicial']}; eventos={$soma}; esperado=" . number_format($esperado / 100, 2, ',', '.') . "; obtido={$s['final']}"
        );
        if (isset($ultimo[$usuario])) {
            $anterior = $ultimo[$usuario];
            $a = preg_match('/^\d{4}-\d{2}$/', $anterior['periodo']) ? $anterior['periodo'] : null;
            $b = preg_match('/^\d{4}-\d{2}$/', $periodo) ? $periodo : null;
            if ($a && $b && date('Y-m', strtotime($a . '-01 +1 month')) === $b) {
                registrar(
                    arredondarCentavos($s['inicial']) === arredondarCentavos($anterior['final']) ? 'PASSOU' : 'FALHOU',
                    'Continuidade entre meses fechados',
                    "Usuário {$usuario}; {$a} final={$anterior['final']}; {$b} inicial={$s['inicial']}"
                );
            } else {
                registrar('IGNORADO', 'Continuidade entre períodos não consecutivos', "Usuário {$usuario}; {$anterior['periodo']} -> {$periodo}");
            }
        }
        $ultimo[$usuario] = ['periodo' => $periodo, 'final' => $s['final']];
    }
    registrar('IGNORADO', 'Edição histórica com recálculo automático', 'Este arquivo verifica a consistência persistida; não executa uma edição pela aplicação.');
    registrar('IGNORADO', 'Rollback de falha induzida', 'Exige teste separado que provoque exceção dentro da transação real do serviço.');
} catch (Throwable $e) {
    registrar('FALHOU', 'Inicialização / esquema', get_class($e) . ': ' . $e->getMessage());
}

if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['resumo' => compact('ok', 'falhas', 'ignorados'), 'resultados' => $linhas], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>TG | Teste de saldos</title><style>body{font:15px system-ui;max-width:1050px;margin:36px auto;padding:0 16px;color:#222}table{border-collapse:collapse;width:100%}th,td{padding:11px;border-bottom:1px solid #ddd;text-align:left;vertical-align:top}.PASSOU{color:green;font-weight:bold}.FALHOU{color:#b00;font-weight:bold}.IGNORADO{color:#875a00;font-weight:bold}td:last-child{overflow-wrap:anywhere}small{color:#555}</style>';
echo '<h1>Teste TG — Consistência dos saldos em cadeia</h1>';
echo '<p><b>' . $ok . ' passou / ' . $falhas . ' falhou / ' . $ignorados . ' ignorado(s)</b></p>';
echo '<p><small>Verifica dados persistidos. Não demonstra, sozinho, que uma edição dispara recálculo automático.</small></p>';
echo '<table><tr><th>Resultado</th><th>Verificação</th><th>Detalhes</th></tr>';
foreach ($linhas as $linha) echo '<tr><td class="' . h($linha['situacao']) . '">' . h($linha['situacao']) . '</td><td>' . h($linha['teste']) . '</td><td>' . h($linha['detalhe']) . '</td></tr>';
echo '</table><p><a href="?json=1">Resultado em JSON</a></p></html>';
