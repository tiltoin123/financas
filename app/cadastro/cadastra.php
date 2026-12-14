<?php

require_once "../../core/bootstrap.php";

use Core\Usuario;
use Models\Categoria;


header('Content-Type: application/json');

try {
    // Lê o JSON enviado pelo fetch
    $json = file_get_contents('php://input');
    $dados = json_decode($json, true) ?? [];

    $nome  = trim($dados['nome'] ?? '');
    $email = trim($dados['email'] ?? '');
    $senha = $dados['senha'] ?? '';

    if ($nome === '' || $email === '' || $senha === '') {
        throw new Exception('Preencha todos os campos!');
    }

    $usuario = new Usuario(
        null,
        $nome,
        $email,
        $senha,
        false,
        Usuario::STATUS_ATIVO,
        emailValidadoPorPadrao: false
    );
    $usuario->salvar();
    Categoria::criarPadrao($usuario->id);

    $ret = [
        'success' => true,
        'message' => 'Usuário cadastrado com sucesso. No primeiro acesso, enviaremos um link para validar seu e-mail.'
    ];
} catch (Throwable $e) {
    error_log($e->getMessage());
    $ret = [
        'success' => false,
        'message' => 'Não foi possível concluir o cadastro.'
    ];
}

Functions::printJson($ret);
