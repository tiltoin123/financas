<?php

declare(strict_types=1);

use Core\Csrf;
use Core\Db;

$raiz = dirname(__DIR__, 2);
$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#(?:^|/)\.#', $caminho)) {
    http_response_code(404);
    echo 'Não encontrado.';
    return true;
}

if (preg_match('/\.(?:css|js|mjs|png|jpg|jpeg|gif|svg|ico|woff2?)$/i', $caminho)) {
    return false;
}

function ambienteTeste(): array
{
    global $raiz;
    $ambiente = parse_ini_file($raiz . '/.env', false, INI_SCANNER_RAW);
    if (!is_array($ambiente)) {
        throw new RuntimeException('Não foi possível ler a configuração do banco de testes.');
    }
    return $ambiente;
}

function bancoTesteBrowser(): string
{
    $banco = getenv('BROWSER_TEST_DATABASE');
    if (!is_string($banco) || $banco === '' || !str_ends_with($banco, '_test')) {
        throw new RuntimeException('O teste de navegador exige banco exclusivo com sufixo _test.');
    }
    return $banco;
}

function conexaoTeste(bool $servidor = false): PDO
{
    $ambiente = ambienteTeste();
    $dsn = 'mysql:host=' . ($ambiente['DB_HOST'] ?? '127.0.0.1')
        . ';port=' . ($ambiente['DB_PORT'] ?? '3306')
        . ($servidor ? '' : ';dbname=' . bancoTesteBrowser())
        . ';charset=utf8mb4';

    return new PDO($dsn, $ambiente['DB_USERNAME'] ?? 'root', $ambiente['DB_PASSWORD'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function prepararBanco(): PDO
{
    $banco = bancoTesteBrowser();
    $servidor = conexaoTeste(true);
    $identificador = '`' . str_replace('`', '``', $banco) . '`';
    $servidor->exec("DROP DATABASE IF EXISTS {$identificador}");
    $servidor->exec("CREATE DATABASE {$identificador} CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");

    $pdo = conexaoTeste();
    $pdo->exec('CREATE TABLE usuarios (
        id INT NOT NULL AUTO_INCREMENT,
        nome VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        email_pendente VARCHAR(100) NULL,
        senha VARCHAR(255) NOT NULL,
        email_token_hash CHAR(64) NULL,
        email_token_expiracao DATETIME NULL,
        email_validado_em DATETIME NULL,
        email_alteracao_token_atual_hash CHAR(64) NULL,
        email_alteracao_token_novo_hash CHAR(64) NULL,
        email_alteracao_chave_conclusao_hash CHAR(64) NULL,
        email_alteracao_atual_confirmado_em DATETIME NULL,
        email_alteracao_novo_confirmado_em DATETIME NULL,
        email_alteracao_expiracao DATETIME NULL,
        senha_reset_token_hash CHAR(64) NULL,
        senha_reset_token_expiracao DATETIME NULL,
        status TINYINT UNSIGNED NOT NULL DEFAULT 1,
        auth_version INT UNSIGNED NOT NULL DEFAULT 0,
        last_login DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    $pdo->exec('CREATE TABLE categorias (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT NOT NULL,
        nome VARCHAR(100) NOT NULL,
        tipo VARCHAR(10) NOT NULL,
        PRIMARY KEY (id),
        KEY idx_categorias_usuario (usuario_id),
        CONSTRAINT fk_browser_categorias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    $pdo->exec('CREATE TABLE lancamentos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT NOT NULL,
        categoria_id INT UNSIGNED NULL,
        nome VARCHAR(150) NOT NULL,
        descricao VARCHAR(255) NULL,
        valor DECIMAL(10,2) NOT NULL,
        data_inicio DATE NOT NULL,
        data_fim DATE NULL,
        periodicidade VARCHAR(10) NOT NULL,
        dia_do_mes TINYINT UNSIGNED NOT NULL,
        criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_lancamentos_usuario (usuario_id),
        KEY idx_lancamentos_categoria (categoria_id),
        KEY idx_lancamentos_periodo (data_inicio, data_fim),
        CONSTRAINT fk_browser_lancamentos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
        CONSTRAINT fk_browser_lancamentos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    $pdo->exec('CREATE TABLE ocorrencias (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT NOT NULL,
        categoria_id INT UNSIGNED NULL,
        lancamento_id INT UNSIGNED NOT NULL,
        nome VARCHAR(150) NOT NULL,
        descricao VARCHAR(255) NULL,
        valor DECIMAL(10,2) NOT NULL,
        data DATE NOT NULL,
        criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_ocorrencias_usuario_data (usuario_id, data),
        CONSTRAINT fk_browser_ocorrencias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE,
        CONSTRAINT fk_browser_ocorrencias_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id) ON DELETE SET NULL,
        CONSTRAINT fk_browser_ocorrencias_lancamento FOREIGN KEY (lancamento_id) REFERENCES lancamentos (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    $pdo->exec('CREATE TABLE saldos_mensais (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        usuario_id INT NOT NULL,
        ano_mes CHAR(7) NOT NULL,
        saldo_inicial DECIMAL(10,2) NOT NULL,
        saldo_final DECIMAL(10,2) NOT NULL,
        fechado TINYINT(1) NOT NULL DEFAULT 0,
        fechado_em TIMESTAMP NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_saldos_usuario_mes (usuario_id, ano_mes),
        CONSTRAINT fk_browser_saldos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');

    $stmt = $pdo->prepare('INSERT INTO usuarios
        (id, nome, email, senha, email_validado_em, status, auth_version)
        VALUES (1, :nome, :email, :senha, NOW(), 1, 0)');
    $stmt->execute([
        ':nome' => 'Usuário Browser',
        ':email' => 'browser@example.test',
        ':senha' => password_hash('Senha@123', PASSWORD_DEFAULT),
    ]);
    $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo) VALUES (1, 1, 'Moradia', 'despesa')");

    return $pdo;
}

function injetarConexao(PDO $pdo): void
{
    $reflexao = new ReflectionClass(Db::class);
    $reflexao->getProperty('instance')->setValue(null, $pdo);
}

function incluirAplicacao(string $arquivo): void
{
    $diretorioAnterior = getcwd();
    chdir(dirname($arquivo));
    try {
        require $arquivo;
    } finally {
        if (is_string($diretorioAnterior)) {
            chdir($diretorioAnterior);
        }
    }
}

try {
    if ($caminho === '/e2e/reset') {
        prepararBanco();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        return true;
    }

    if ($caminho === '/e2e/lancamento') {
        require_once $raiz . '/core/bootstrap.php';
        injetarConexao(conexaoTeste());
        $_SESSION['user_id'] = 1;
        $_SESSION['auth_version'] = 0;

        ob_start();
        incluirAplicacao($raiz . '/app/lancamento/index.php');
        $html = (string) ob_get_clean();
        $script = <<<'HTML'
<script type="module">
const esperar = (ms) => new Promise(resolve => setTimeout(resolve, ms))
const fase = sessionStorage.getItem('fase-lancamento') || 'novo'
const falhar = (mensagem) => {
  document.body.dataset.teste = 'falhou'
  document.body.dataset.erro = mensagem
}
window.addEventListener('error', evento => falhar(evento.message))
window.addEventListener('unhandledrejection', evento => falhar(String(evento.reason)))
await esperar(100)
if (fase === 'novo') {
  document.querySelector('#nova').click()
  document.querySelector('#nome').value = 'Browser Novo'
  document.querySelector('#descricao').value = 'Criado pelo teste HTTP real'
  document.querySelector('#valor').value = '123.45'
  document.querySelector('#categoria_id').value = '1'
  document.querySelector('#data_inicio').value = document.querySelector('#modal').dataset.hoje
  sessionStorage.setItem('fase-lancamento', 'criado')
  document.querySelector('#salvar').click()
} else if (fase === 'criado') {
  const editar = [...document.querySelectorAll('.editar')].find(botao => botao.dataset.nome === 'Browser Novo')
  if (!editar) falhar('Lançamento criado não apareceu após recarregar.')
  else {
    editar.click()
    const preenchido = document.querySelector('#nome').value === 'Browser Novo'
      && document.querySelector('#valor').value === '123.45'
      && document.querySelector('#categoria_id').value === '1'
    if (!preenchido) falhar('Editar não preencheu os dados persistidos.')
    else {
      document.querySelector('#nome').value = 'Browser Editado'
      document.querySelector('#valor').value = '234.56'
      sessionStorage.setItem('fase-lancamento', 'editado')
      document.querySelector('#salvar').click()
    }
  }
} else {
  const editado = [...document.querySelectorAll('.editar')].find(botao => botao.dataset.nome === 'Browser Editado')
  const sucesso = editado?.dataset.valor === '234.56'
  document.body.dataset.teste = sucesso ? 'ok' : 'falhou'
  document.body.dataset.resultado = sucesso ? 'Novo e Editar persistidos no banco exclusivo.' : 'Edição não persistiu.'
  sessionStorage.removeItem('fase-lancamento')
}
</script>
HTML;
        $html = str_replace('<head>', '<head><base href="/app/lancamento/">', $html);
        echo str_replace('</body>', $script . '</body>', $html);
        return true;
    }

    if ($caminho === '/e2e/auth') {
        require_once $raiz . '/core/bootstrap.php';
        injetarConexao(conexaoTeste());
        unset($_SESSION['user_id'], $_SESSION['auth_version']);
        $token = htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!doctype html><html><head><meta name="csrf-token" content="{$token}"></head><body data-teste="executando">
<script type="module">
const token = document.querySelector('meta').content
const login = await fetch('/app/login/login.php', {
  method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token},
  body: JSON.stringify({email: 'browser@example.test', senha: 'Senha@123'})
}).then(resposta => resposta.json())
const protegida = await fetch('/app/lancamento/index.php')
const html = await protegida.text()
const sucesso = login.success === true && protegida.status === 200 && html.includes('<h1>Lançamentos</h1>')
document.body.dataset.teste = sucesso ? 'ok' : 'falhou'
document.body.dataset.resultado = JSON.stringify({login, status: protegida.status})
</script></body></html>
HTML;
        return true;
    }

    if ($caminho === '/e2e/session-expired') {
        require_once $raiz . '/core/bootstrap.php';
        injetarConexao(conexaoTeste());
        unset($_SESSION['user_id'], $_SESSION['auth_version']);
        $token = htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!doctype html><html><head><meta name="csrf-token" content="{$token}"></head><body data-teste="executando">
<script type="module">
const resposta = await fetch('/app/lancamento/salva.php', {
  method: 'POST',
  headers: {'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta').content},
  body: JSON.stringify({id: 0})
})
const dados = await resposta.json()
const sucesso = dados.success === false && dados.message === 'Sessão expirada. Recarregue a página.'
document.body.dataset.teste = sucesso ? 'ok' : 'falhou'
document.body.dataset.resultado = JSON.stringify(dados)
</script></body></html>
HTML;
        return true;
    }

    if (str_ends_with($caminho, '.php') && is_file($raiz . $caminho)) {
        require_once $raiz . '/core/bootstrap.php';
        injetarConexao(conexaoTeste());
        incluirAplicacao($raiz . $caminho);
        return true;
    }

    $arquivo = $raiz . $caminho;
    if (is_file($arquivo)) {
        return false;
    }

    http_response_code(404);
    echo 'Não encontrado.';
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Falha no ambiente de browser test: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}