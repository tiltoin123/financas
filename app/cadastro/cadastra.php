<?php

require_once "../../core/bootstrap.php";

use Models\Usuario;
use Models\Categoria;
use Services\ValidacaoEmail;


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
        Usuario::STATUS_PENDENTE
    );
    $usuario->salvar();
    Categoria::criarPadrao($usuario->id);

    try {
        (new ValidacaoEmail())->enviarParaNovoCadastro($usuario);
        $mensagem = 'Usuário cadastrado. Enviamos um link de validação para o seu e-mail.';
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $mensagem = 'Usuário cadastrado, mas não foi possível enviar o e-mail de validação. Solicite um novo envio na tela de login.';
    }

    $ret = ['success' => true, 'message' => $mensagem];
} catch (Throwable $e) {
    error_log($e->getMessage());
    $ret = [
        'success' => false,
        'message' => 'Não foi possível concluir o cadastro.'
    ];
}

Functions::printJson($ret);
