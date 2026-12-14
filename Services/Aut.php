<?php

namespace Services;

use Core\EmailException;
use Core\Usuario;
use DateTimeImmutable;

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

        if (!$usuario->emailEstaValidado()) {
            return false;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = $usuario->id;
        $_SESSION['auth_version'] = $usuario->getAuthVersion();

        if (!$usuario->registrarLogin(new DateTimeImmutable('now'))) {
            unset($_SESSION['user_id'], $_SESSION['auth_version']);
            return false;
        }

        return true;
    }

    /** @return array{success: bool, code: string, message: string} */
    public static function autenticar(
        string $email,
        string $senha,
        ?ValidacaoEmail $validacaoEmail = null,
        ?DateTimeImmutable $agora = null
    ): array {
        $usuario = Usuario::buscarPorEmail($email);
        if ($usuario === null || !$usuario->verificarSenha($senha)) {
            return self::resultado(false, 'INVALID_CREDENTIALS', 'Usuário ou senha incorretos.');
        }

        if ($usuario->getStatus() !== Usuario::STATUS_ATIVO) {
            return self::resultado(false, 'ACCOUNT_UNAVAILABLE', 'Esta conta não está disponível para acesso.');
        }

        if (!$usuario->emailEstaValidado()) {
            try {
                ($validacaoEmail ?? new ValidacaoEmail())->reenviar($usuario->getEmail());
                return self::resultado(
                    false,
                    'EMAIL_VALIDATION_REQUIRED',
                    'Seu e-mail ainda não foi validado. Enviamos um link de confirmação. Verifique sua caixa de entrada e a pasta de spam.'
                );
            } catch (LimiteReenvioEmailException) {
                return self::resultado(
                    false,
                    'EMAIL_VALIDATION_ALREADY_SENT',
                    'Seu e-mail ainda não foi validado. Um link foi enviado recentemente. Aguarde alguns minutos e verifique sua caixa de entrada.'
                );
            } catch (EmailException $e) {
                error_log($e->getMessage());
                return self::resultado(
                    false,
                    'EMAIL_VALIDATION_SEND_FAILED',
                    'Seu e-mail ainda não foi validado, mas não foi possível enviar a confirmação agora. Tente novamente mais tarde.'
                );
            }
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $usuario->id;
        $_SESSION['auth_version'] = $usuario->getAuthVersion();
        if (!$usuario->registrarLogin($agora ?? new DateTimeImmutable('now'))) {
            unset($_SESSION['user_id'], $_SESSION['auth_version']);
            return self::resultado(false, 'AUTHENTICATION_FAILED', 'Não foi possível concluir o login.');
        }

        return self::resultado(true, 'AUTHENTICATED', 'Login realizado com sucesso!');
    }

    /** @return array{success: bool, code: string, message: string} */
    private static function resultado(bool $success, string $code, string $message): array
    {
        return compact('success', 'code', 'message');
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
