<?php

namespace Services;

use Models\Usuario;

class Aut
{
    public static function login(string $email, string $senha): bool
    {
        $usuario = Usuario::buscarPorEmail($email);
        if (!$usuario) {
            return false;
        }

        if (!$usuario->verificarSenha($senha)) {
            return false;
        }

        if ($usuario->getStatus() !== Usuario::STATUS_ATIVO) {
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = $usuario->id;
        $_SESSION['auth_version'] = $usuario->getAuthVersion();

        return true;
    }

    public static function user(): ?Usuario
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        $usuario = Usuario::buscarPorId((int) $_SESSION['user_id']);
        $versaoSessao = isset($_SESSION['auth_version']) ? (int) $_SESSION['auth_version'] : null;
        if (
            $usuario === null
            || $usuario->getStatus() !== Usuario::STATUS_ATIVO
            || $versaoSessao === null
            || $versaoSessao !== $usuario->getAuthVersion()
        ) {
            unset($_SESSION['user_id'], $_SESSION['auth_version']);
            return null;
        }

        return $usuario;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();
    }
    /** ID do usuário autenticado, após validar status e versão da sessão. */
    public static function id(): ?int
    {
        return self::user()?->id;
    }

    /** Para rotas protegidas: devolve o ID ou manda para o login. */
    public static function exigir(): int
    {
        $usuario = self::user();

        if ($usuario === null) {
            header('Location: /login/index.php'); // ajuste para a rota real do seu login
            exit;
        }

        return $usuario->id;
    }
}
