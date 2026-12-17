<?php

declare(strict_types=1);

const HOST_TESTE = '127.0.0.1';
const ORCAMENTO_TEMPO_NAVEGADOR_MS = 14000;

$bancoBrowserTest = 'financas_browser_' . bin2hex(random_bytes(5)) . '_test';

$raiz = dirname(__DIR__, 2);
$fixture = '/tests/Browser/fixtures/lancamento.html';
$temporarios = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'financas-browser-' . bin2hex(random_bytes(6));
$perfilChrome = $temporarios . DIRECTORY_SEPARATOR . 'chrome-profile';
$logServidor = $temporarios . DIRECTORY_SEPARATOR . 'php-server.log';
$servidor = null;
$codigoSaida = 0;

final class FalhaTesteNavegador extends RuntimeException
{
}

function falhar(string $mensagem, string $detalhes = ''): never
{
    throw new FalhaTesteNavegador($detalhes !== '' ? "{$mensagem}\n{$detalhes}" : $mensagem);
}

function navegadorDisponivel(): string
{
    $configurado = getenv('CHROME_PATH');
    $candidatos = array_filter([
        is_string($configurado) ? $configurado : null,
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
        'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
    ]);

    foreach ($candidatos as $candidato) {
        if (is_file($candidato)) {
            return $candidato;
        }
    }

    falhar('Chrome ou Edge não encontrado. Defina CHROME_PATH com o executável do navegador.');
}

function portaLivre(): int
{
    $socket = stream_socket_server('tcp://' . HOST_TESTE . ':0', $errno, $erro);
    if ($socket === false) {
        falhar('Não foi possível reservar uma porta local.', "{$errno}: {$erro}");
    }

    $endereco = stream_socket_get_name($socket, false);
    fclose($socket);

    if (!is_string($endereco) || !preg_match('/:(\d+)$/', $endereco, $partes)) {
        falhar('Não foi possível identificar a porta local reservada.');
    }

    return (int) $partes[1];
}

function aguardarServidor(string $url): void
{
    $contexto = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]);

    for ($tentativa = 0; $tentativa < 50; $tentativa++) {
        $conteudo = @file_get_contents($url, false, $contexto);
        if ($conteudo !== false) {
            return;
        }
        usleep(100000);
    }

    falhar('O servidor temporário não iniciou a tempo.', $url);
}

function removerDiretorio(string $diretorio): void
{
    if (!is_dir($diretorio)) {
        return;
    }

    for ($tentativa = 0; $tentativa < 10; $tentativa++) {
        $itens = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($diretorio, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($itens as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        if (@rmdir($diretorio) || !is_dir($diretorio)) {
            return;
        }

        usleep(200000);
    }

    fwrite(STDERR, "AVISO: diretório temporário ainda está em uso: {$diretorio}\n");
}

function encerrarProcesso(mixed $processo): void
{
    if (!is_resource($processo)) {
        return;
    }

    $estado = proc_get_status($processo);
    $pid = (int) ($estado['pid'] ?? 0);

    if ($estado['running'] ?? false) {
        proc_terminate($processo);

        for ($tentativa = 0; $tentativa < 20; $tentativa++) {
            usleep(100000);
            $estado = proc_get_status($processo);
            if (!($estado['running'] ?? false)) {
                break;
            }
        }
    }

    $estado = proc_get_status($processo);
    if (($estado['running'] ?? false) && PHP_OS_FAMILY === 'Windows' && $pid > 0) {
        $encerrador = proc_open(
            ['taskkill', '/PID', (string) $pid, '/T', '/F'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );

        if (is_resource($encerrador)) {
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($encerrador);
        }
    }

    proc_close($processo);
}

function executarNavegador(string $navegador, string $url, string $perfil, string $raiz): array
{
    if (!mkdir($perfil, 0777, true) && !is_dir($perfil)) {
        falhar('Não foi possível criar o perfil temporário do navegador.', $perfil);
    }

    $comando = [
        $navegador,
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        '--disable-extensions',
        '--disable-background-networking',
        '--user-data-dir=' . $perfil,
        '--virtual-time-budget=' . ORCAMENTO_TEMPO_NAVEGADOR_MS,
        '--dump-dom',
        $url,
    ];
    $arquivoErros = dirname($perfil) . DIRECTORY_SEPARATOR . basename($perfil) . '-chrome.err';
    $arquivoDom = dirname($perfil) . DIRECTORY_SEPARATOR . basename($perfil) . '-dom.html';
    $processo = proc_open($comando, [
        0 => ['file', 'NUL', 'r'],
        1 => ['file', $arquivoDom, 'w'],
        2 => ['file', $arquivoErros, 'a'],
    ], $pipes, $raiz);
    if (!is_resource($processo)) {
        falhar('Não foi possível iniciar o navegador headless.', $url);
    }

    $terminou = false;
    $codigoObservado = null;
    for ($tentativa = 0; $tentativa < 300; $tentativa++) {
        $estado = proc_get_status($processo);
        if (!($estado['running'] ?? false)) {
            $terminou = true;
            $codigoObservado = is_int($estado['exitcode'] ?? null) ? $estado['exitcode'] : null;
            break;
        }
        usleep(100000);
    }

    if (!$terminou) {
        encerrarProcesso($processo);
        $erros = is_file($arquivoErros) ? (string) file_get_contents($arquivoErros) : '';
        falhar('O navegador excedeu 30 segundos.', $url . ($erros !== '' ? "\n{$erros}" : ''));
    }

    $codigoFechamento = proc_close($processo);
    $codigo = $codigoObservado !== null && $codigoObservado >= 0 ? $codigoObservado : $codigoFechamento;
    $dom = is_file($arquivoDom) ? (string) file_get_contents($arquivoDom) : '';
    $erros = is_file($arquivoErros) ? (string) file_get_contents($arquivoErros) : '';

    return [$codigo, $dom, $erros];
}

function removerBancoBrowserTeste(string $banco): void
{
    $ambiente = parse_ini_file(dirname(__DIR__, 2) . '/.env', false, INI_SCANNER_RAW);
    if (!is_array($ambiente) || !str_ends_with($banco, '_test')) {
        return;
    }

    try {
        $pdo = new PDO(
            'mysql:host=' . ($ambiente['DB_HOST'] ?? '127.0.0.1')
                . ';port=' . ($ambiente['DB_PORT'] ?? '3306') . ';charset=utf8mb4',
            $ambiente['DB_USERNAME'] ?? 'root',
            $ambiente['DB_PASSWORD'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $pdo->exec('DROP DATABASE IF EXISTS `' . str_replace('`', '``', $banco) . '`');
    } catch (Throwable $e) {
        fwrite(STDERR, "AVISO: não foi possível remover o banco de browser test: {$e->getMessage()}\n");
    }
}

try {
    if (!mkdir($perfilChrome, 0777, true) && !is_dir($perfilChrome)) {
        falhar('Não foi possível criar o diretório temporário do navegador.');
    }

    $porta = portaLivre();
    $urlBase = 'http://' . HOST_TESTE . ':' . $porta;
    $urlFixture = $urlBase . $fixture;
    putenv('BROWSER_TEST_DATABASE=' . $bancoBrowserTest);

    $descritoresServidor = [
        0 => ['pipe', 'r'],
        1 => ['file', $logServidor, 'a'],
        2 => ['file', $logServidor, 'a'],
    ];
    $servidor = proc_open(
        [PHP_BINARY, '-S', HOST_TESTE . ':' . $porta, '-t', $raiz, $raiz . '/tests/Browser/router.php'],
        $descritoresServidor,
        $pipesServidor,
        $raiz
    );

    if (!is_resource($servidor)) {
        falhar('Não foi possível iniciar o servidor PHP temporário.');
    }
    fclose($pipesServidor[0]);

    aguardarServidor($urlFixture);

    foreach ([
        '/app/funcoes/ajuda-info.js',
        '/app/estilos/form-help.css',
        '/app/lancamento/index.js',
    ] as $recurso) {
        $cabecalhos = @get_headers($urlBase . $recurso);
        if (!is_array($cabecalhos) || !str_contains($cabecalhos[0] ?? '', '200')) {
            falhar('Recurso obrigatório indisponível.', $recurso);
        }
    }

    $reset = @file_get_contents($urlBase . '/e2e/reset');
    if ($reset === false || !str_contains($reset, '"success":true')) {
        falhar('Não foi possível preparar o banco exclusivo do navegador.', (string) $reset);
    }

    $cenarios = [
        'Lançamentos e ajuda flutuante' => '/tests/Browser/fixtures/lancamento.html',
        'Login no navegador' => '/tests/Browser/fixtures/login.html',
        'Home com ocorrência fechada' => '/tests/Browser/fixtures/painel.html',
        'Ocorrências sem lançamentos' => '/tests/Browser/fixtures/ocorrencia.html',
        'Perfil e sessão expirada' => '/tests/Browser/fixtures/perfil.html',
        'Autenticação HTTP real' => '/e2e/auth',
        'Novo e Editar via HTTP real' => '/e2e/lancamento',
        'Sessão expirada no endpoint real' => '/e2e/session-expired',
    ];
    $executavel = navegadorDisponivel();

    foreach ($cenarios as $nome => $caminhoCenario) {
        $perfil = $perfilChrome . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9]+/i', '-', $nome);
        [$codigoNavegador, $dom, $errosNavegador] = executarNavegador(
            $executavel,
            $urlBase . $caminhoCenario,
            $perfil,
            $raiz
        );

        if ($codigoNavegador !== 0) {
            falhar("O navegador terminou com erro em: {$nome}.", trim($errosNavegador));
        }
        if (!preg_match('/<body[^>]*data-teste="ok"/i', $dom)) {
            preg_match('/data-(?:erro|resultado)="([^"]*)"/i', $dom, $detalhes);
            preg_match('/<pre id="resultado">(.*?)<\/pre>/is', $dom, $resultadoHtml);
            $resultado = html_entity_decode(
                $detalhes[1] ?? strip_tags($resultadoHtml[1] ?? ''),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            falhar("A regressão falhou em: {$nome}.", $resultado !== '' ? $resultado : trim($errosNavegador));
        }

        echo "OK: {$nome}\n";
    }

    echo 'Resultado: ' . count($cenarios) . " cenários de navegador aprovados.\n";
} catch (Throwable $e) {
    $codigoSaida = 1;
    fwrite(STDERR, "FALHOU: {$e->getMessage()}\n");
} finally {
    encerrarProcesso($servidor);
    removerBancoBrowserTeste($bancoBrowserTest);
    removerDiretorio($temporarios);
}

exit($codigoSaida);