<?php

declare(strict_types=1);

/**
 * TG — Teste de rollback sob falha induzida no mecanismo de Fechamento.
 * Local: /tests/testar_rollback_induzido.php
 * URL: http://localhost/financas-tcc/financas/app/tests/testar_rollback_induzido.php
 *
 * Executa UPDATE temporário sobre um saldo existente, lança uma exceção
 * intencional dentro de Fechamento::emTransacao e confirma que o banco
 * preservou o valor original. Não cria tabelas nem requer Composer.
 *
 * IMPORTANTE: se o método não aceitar um callback, o teste será IGNORADO,
 * nunca reportado como aprovado por um rollback genérico do PDO.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>Teste TG — rollback</title>';
echo '<style>body{font:16px system-ui,Arial;max-width:960px;margin:35px auto;padding:0 16px}'
    . 'table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #ddd;padding:12px;text-align:left}'
    . '.ok{color:#08753b}.bad{color:#b11b1b}.skip{color:#946000}pre{white-space:pre-wrap}</style>';
echo '<h1>Teste TG — rollback com falha induzida</h1>';

$passed = 0;
$failed = 0;
$ignored = 0;
function reportar(string $status, string $teste, string $detalhe): void
{
    global $passed, $failed, $ignored;
    if ($status === 'PASSOU') $passed++;
    elseif ($status === 'FALHOU') $failed++;
    else $ignored++;
    $classe = $status === 'PASSOU' ? 'ok' : ($status === 'FALHOU' ? 'bad' : 'skip');
    echo '<tr><td class="' . $classe . '">' . $status . '</td><td>'
        . htmlspecialchars($teste) . '</td><td>'
        . htmlspecialchars($detalhe) . '</td></tr>';
}
echo '<table><thead><tr><th>Resultado</th><th>Verificação</th><th>Detalhes</th></tr></thead><tbody>';

try {
    // Localização automática a partir de /tests/ ou /app/tests/.
    $base = null;
    foreach ([dirname(__DIR__), dirname(__DIR__, 2), dirname(__DIR__, 3)] as $candidate) {
        if (is_file($candidate . '../../core/bootstrap.php')) {
            $base = $candidate;
            break;
        }
    }
    if ($base === null) {
        throw new RuntimeException('Não encontrei core/bootstrap.php nos diretórios superiores.');
    }

    require_once $base . '../../core/bootstrap.php';

    $pdo = \Core\Db::con();
    if (!$pdo instanceof PDO) throw new RuntimeException('Core\Db::con() não retornou PDO.');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tabela = 'saldos_mensais';
    $colunas = $pdo->query("SHOW COLUMNS FROM `{$tabela}`")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['usuario_id', 'ano_mes', 'saldo_final'] as $c) {
        if (!in_array($c, $colunas, true)) throw new RuntimeException("Coluna {$c} ausente em {$tabela}.");
    }

    // Identifica uma linha real sem depender de IDs fixos.
    $linha = $pdo->query(
        "SELECT usuario_id, ano_mes, saldo_final FROM saldos_mensais "
            . "WHERE saldo_final IS NOT NULL ORDER BY usuario_id, ano_mes LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);
    if (!$linha) {
        reportar('IGNORADO', 'Registro de teste', 'Não existe saldo mensal para executar o cenário.');
    } else {
        reportar(
            'PASSOU',
            'Registro selecionado',
            'Usuário ' . $linha['usuario_id'] . ', mês ' . $linha['ano_mes']
                . ', saldo original ' . $linha['saldo_final']
        );

        $class = \Models\Fechamento::class;
        if (!class_exists($class) || !method_exists($class, 'emTransacao')) {
            reportar(
                'IGNORADO',
                'Rotina transacional real',
                'Models\Fechamento::emTransacao não está disponível. Não foi feito teste substituto de PDO.'
            );
        } else {
            $metodo = new ReflectionMethod($class, 'emTransacao');
            $parametros = $metodo->getParameters();
            if (count($parametros) !== 1 || $metodo->getNumberOfRequiredParameters() > 1) {
                reportar(
                    'IGNORADO',
                    'Assinatura da rotina',
                    'A assinatura de emTransacao não corresponde a um único callback; exige adaptação ao código atual.'
                );
            } elseif ($pdo->inTransaction()) {
                reportar(
                    'IGNORADO',
                    'Transação inicial',
                    'Já existe uma transação em andamento; teste não executado.'
                );
            } else {
                $usuario = $linha['usuario_id'];
                $mes = $linha['ano_mes'];
                $original = (string)$linha['saldo_final'];
                $sentinela = 'TG_FALHA_INDUZIDA_' . bin2hex(random_bytes(6));
                $executouUpdate = false;
                $excecaoEsperada = false;

                $leitura = $pdo->prepare(
                    'SELECT saldo_final FROM saldos_mensais WHERE usuario_id = ? AND ano_mes = ?'
                );
                $alteracao = $pdo->prepare(
                    'UPDATE saldos_mensais SET saldo_final = saldo_final + 123.45 '
                        . 'WHERE usuario_id = ? AND ano_mes = ?'
                );

                $callback = static function () use (
                    $alteracao,
                    $leitura,
                    $usuario,
                    $mes,
                    $original,
                    $sentinela,
                    &$executouUpdate
                ): void {
                    $alteracao->execute([$usuario, $mes]);
                    if ($alteracao->rowCount() !== 1) {
                        throw new RuntimeException('UPDATE não afetou exatamente um registro.');
                    }
                    $leitura->execute([$usuario, $mes]);
                    $temporario = $leitura->fetchColumn();
                    if ($temporario === false || abs((float)$temporario - (float)$original) < 0.001) {
                        throw new RuntimeException('Não foi observada a alteração temporária.');
                    }
                    $executouUpdate = true;
                    throw new RuntimeException($sentinela);
                };

                try {
                    if ($metodo->isStatic()) {
                        $metodo->invoke(null, $callback);
                    } else {
                        // Instancia sem executar construtor. A rotina deve ser autossuficiente.
                        $objeto = (new ReflectionClass($class))->newInstanceWithoutConstructor();
                        $metodo->invoke($objeto, $callback);
                    }
                    reportar(
                        'FALHOU',
                        'Propagação da exceção',
                        'A rotina terminou sem propagar a falha intencional.'
                    );
                } catch (Throwable $erro) {
                    $causa = $erro;
                    if ($erro instanceof ReflectionException) {
                        reportar('FALHOU', 'Invocação da rotina', $erro->getMessage());
                    } else {
                        // ReflectionMethod::invoke normalmente propaga a exceção original.
                        $excecaoEsperada = $causa->getMessage() === $sentinela;
                        reportar(
                            $excecaoEsperada ? 'PASSOU' : 'FALHOU',
                            'Exceção induzida',
                            $excecaoEsperada
                                ? 'Falha lançada após UPDATE e propagada pelo método.'
                                : 'Exceção diferente da esperada: ' . $causa->getMessage()
                        );
                    }
                }

                reportar(
                    $executouUpdate ? 'PASSOU' : 'FALHOU',
                    'Alteração antes da falha',
                    $executouUpdate ? 'UPDATE temporário confirmado dentro da rotina.' :
                        'Não foi possível comprovar UPDATE antes da exceção.'
                );

                $transacaoPendente = $pdo->inTransaction();
                reportar(
                    !$transacaoPendente ? 'PASSOU' : 'FALHOU',
                    'Transação encerrada',
                    $transacaoPendente ? 'A transação permaneceu aberta.' : 'Nenhuma transação aberta.'
                );

                // Leitura por conexão separada quando possível, para não confundir estado
                // de transação local com estado persistido.
                $leitura->execute([$usuario, $mes]);
                $obtido = $leitura->fetchColumn();
                $igual = $obtido !== false && abs((float)$obtido - (float)$original) < 0.001;
                reportar(
                    $igual && !$transacaoPendente && $executouUpdate && $excecaoEsperada
                        ? 'PASSOU' : 'FALHOU',
                    'Rollback do saldo após falha',
                    'Original=' . $original . '; depois=' . var_export($obtido, true)
                        . '; atualização antes da falha=' . ($executouUpdate ? 'sim' : 'não')
                );

                // Proteção em caso de implementação defeituosa: não deixar
                // uma transação aberta neste teste. Não encobre resultado FALHOU.
                if ($transacaoPendente) $pdo->rollBack();
                if (!$igual && !$transacaoPendente) {
                    echo '</tbody></table><p class="bad"><strong>ATENÇÃO:</strong> '
                        . 'O saldo pode ter ficado alterado no banco. '
                        . 'Corrija manualmente o registro apontado para o valor original: '
                        . htmlspecialchars($original) . '.</p>';
                    exit;
                }
            }
        }
    }
} catch (Throwable $erro) {
    reportar('FALHOU', 'Preparação / execução', get_class($erro) . ': ' . $erro->getMessage());
}

echo '</tbody></table>';
echo '<h2>Resultado: ' . $passed . ' passou / ' . $failed
    . ' falhou / ' . $ignored . ' ignorado(s)</h2>';
echo '<p>Critério: só há comprovação do rollback se o UPDATE foi executado, '
    . 'a falha induzida foi propagada, a transação terminou e o valor original foi preservado.</p>';
echo '<p>Execute apenas na base local de testes. Remova este arquivo após registrar a evidência.</p>';
echo '</html>';
