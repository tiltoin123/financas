<?php

use Services\Aut;

require_once "../../core/bootstrap.php";

try {
    $ret = [
        'success' => false,
        'message' => 'Usuário ou senha incorretos.'
    ];

    if (!Aut::check()) {
        $json = file_get_contents('php://input');
        $dados = json_decode($json, true) ?? [];

        $email = trim($dados['email'] ?? '');
        $senha = $dados['senha'] ?? '';

        if ($email === '' || $senha === '') {
            throw new Exception('Preencha todos os campos!');
        }

        $limite = 5;
        $bloqueio = 15 * 60;

        $_SESSION['login_tentativas'] ??= 0;
        $_SESSION['login_bloqueado_ate'] ??= 0;

        if ($_SESSION['login_bloqueado_ate'] > time()) {
            http_response_code(429);

            $ret['message'] = 'Muitas tentativas. Tente novamente em 15 minutos.';
        } else {
            $logado = Aut::login($email, $senha);

            if ($logado) {
                unset(
                    $_SESSION['login_tentativas'],
                    $_SESSION['login_bloqueado_ate']
                );

                $ret['success'] = true;
                $ret['message'] = 'Login realizado com sucesso!';
            } else {
                $_SESSION['login_tentativas']++;

                if ($_SESSION['login_tentativas'] >= $limite) {
                    $_SESSION['login_bloqueado_ate'] = time() + $bloqueio;
                    $_SESSION['login_tentativas'] = 0;

                    http_response_code(429);
                    $ret['message'] = 'Muitas tentativas. Tente novamente em 15 minutos.';
                }
            }
        }
    } else {
        $ret['success'] = true;
        $ret['message'] = 'Usuário já está logado.';
    }
} catch (Throwable $e) {
    error_log($e);
    $ret = [
        'success' => false,
        'erro' => true,
        'message' => $e->getMessage()
    ];
}

Functions::printJson($ret);
