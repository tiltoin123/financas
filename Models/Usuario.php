<?php

namespace Models;

use Core\Db;
use DateTimeImmutable;
use Throwable;

class Usuario
{
    public const STATUS_PENDENTE = 0;
    public const STATUS_ATIVO = 1;
    public const STATUS_BLOQUEADO = 2;
    public const STATUS_INATIVO = 3;

    public ?int $id;
    private string $nome;
    private string $email;
    private ?string $senha;
    private int $status;
    private ?string $emailTokenHash;
    private ?DateTimeImmutable $emailTokenExpiracao;
    private ?string $senhaResetTokenHash;
    private ?DateTimeImmutable $senhaResetTokenExpiracao;
    private int $authVersion;

    public function __construct(
        ?int $id,
        string $nome,
        string $email,
        string $senha,
        bool $senhaHash = false,
        int $status = self::STATUS_ATIVO,
        ?string $emailTokenHash = null,
        ?DateTimeImmutable $emailTokenExpiracao = null,
        ?string $senhaResetTokenHash = null,
        ?DateTimeImmutable $senhaResetTokenExpiracao = null,
        int $authVersion = 0
    ) {
        $this->id = $id;
        $this->setNome($nome);
        $this->setEmail($email);
        $this->setSenha($senha, $senhaHash);
        $this->setStatus($status);
        $this->emailTokenHash = $emailTokenHash;
        $this->emailTokenExpiracao = $emailTokenExpiracao;
        $this->senhaResetTokenHash = $senhaResetTokenHash;
        $this->senhaResetTokenExpiracao = $senhaResetTokenExpiracao;
        $this->authVersion = $authVersion;
    }

    public function setNome(string $nome): void
    {
        // remove espaços nas pontas
        $nome = trim($nome);

        // valida (letras + acentos + espaço)
        if (!preg_match('/^[a-zA-ZÀ-ÿ\s]+$/u', $nome)) {
            throw new \InvalidArgumentException("Nome inválido");
        }

        $this->nome = $nome;
    }

    public function getNome(): string
    {
        return $this->nome;
    }

    public function setEmail(string $email): void
    {
        $email = trim($email);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Email inválido");
        }

        // opcional: normalizar
        $this->email = strtolower($email);
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function setStatus(int $status): void
    {
        if (!in_array($status, [
            self::STATUS_PENDENTE,
            self::STATUS_ATIVO,
            self::STATUS_BLOQUEADO,
            self::STATUS_INATIVO,
        ], true)) {
            throw new \InvalidArgumentException('Status de usuário inválido.');
        }

        $this->status = $status;
    }

    public function getEmailTokenHash(): ?string
    {
        return $this->emailTokenHash;
    }

    public function getEmailTokenExpiracao(): ?DateTimeImmutable
    {
        return $this->emailTokenExpiracao;
    }

    public function getSenhaResetTokenExpiracao(): ?DateTimeImmutable
    {
        return $this->senhaResetTokenExpiracao;
    }

    public function getAuthVersion(): int
    {
        return $this->authVersion;
    }

    private function validarSenha(string $senha): void
    {
        if (!preg_match(
            '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z0-9]).{8,}$/',
            $senha
        )) {
            throw new \InvalidArgumentException(
                "Senha inválida. Deve ter no mínimo 8 caracteres, incluindo maiúscula, minúscula, número e caractere especial."
            );
        }
    }

    public function getSenha()
    {
        return $this->senha;
    }

    public function setSenha(?string $senha, bool $jaHasheada = false): void
    {
        if (!$senha) {
            $this->senha = null;
            return;
        }

        if ($jaHasheada) {
            $this->senha = $senha;
            return;
        }

        $this->validarSenha($senha);
        $this->senha = password_hash($senha, PASSWORD_DEFAULT);
    }

    public static function buscarPorEmail(string $email): ?self
    {
        $db = Db::con();

        $sql = "SELECT id, nome, email, senha, email_token_hash, email_token_expiracao,
                       senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version
                FROM usuarios 
                WHERE email = :email 
                LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':email' => strtolower(trim($email))
        ]);
        $data = $stmt->fetch();

        if (!$data) {
            return null;
        }

        return self::deLinha($data);
    }

    public static function buscarPorId(int $id): ?self
    {
        $db = Db::con();

        $sql = "SELECT id, nome, email, senha, email_token_hash, email_token_expiracao,
                       senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version
                FROM usuarios 
                WHERE id = :id 
                LIMIT 1";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':id' => $id
        ]);

        $data = $stmt->fetch();

        if (!$data) {
            return null;
        }

        return self::deLinha($data);
    }

    public static function buscarPorTokenEmail(string $tokenHash): ?self
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            return null;
        }

        $stmt = Db::con()->prepare(
            'SELECT id, nome, email, senha, email_token_hash, email_token_expiracao,
                    senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version
             FROM usuarios
             WHERE email_token_hash = :token_hash
               AND email_token_expiracao IS NOT NULL
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $data = $stmt->fetch();

        return $data ? self::deLinha($data) : null;
    }

    public static function buscarPorTokenRedefinicaoSenha(string $tokenHash): ?self
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            return null;
        }

        $stmt = Db::con()->prepare(
            'SELECT id, nome, email, senha, email_token_hash, email_token_expiracao,
                    senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version
             FROM usuarios
             WHERE senha_reset_token_hash = :token_hash
               AND senha_reset_token_expiracao IS NOT NULL
             LIMIT 1'
        );
        $stmt->execute([':token_hash' => $tokenHash]);
        $data = $stmt->fetch();

        return $data ? self::deLinha($data) : null;
    }

    public function verificarSenha(string $senha): bool
    {

        return password_verify($senha, $this->senha);
    }

    private function inserir(): bool
    {
        $db = Db::con();
        $iniciouTransacao = !$db->inTransaction();

        if ($iniciouTransacao) {
            $db->beginTransaction();
        }

        try {
            $sql = "INSERT INTO usuarios
                        (nome, email, senha, email_token_hash, email_token_expiracao,
                         senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version)
                    VALUES
                        (:nome, :email, :senha, :email_token_hash, :email_token_expiracao,
                         :senha_reset_token_hash, :senha_reset_token_expiracao, :status, :auth_version)";

            $stmt = $db->prepare($sql);

            $ok = $stmt->execute([
                ':nome'  => $this->nome,
                ':email' => $this->email,
                ':senha' => $this->senha,
                ':email_token_hash' => $this->emailTokenHash,
                ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
                ':senha_reset_token_hash' => $this->senhaResetTokenHash,
                ':senha_reset_token_expiracao' => $this->senhaResetTokenExpiracao?->format('Y-m-d H:i:s'),
                ':status' => $this->status,
                ':auth_version' => $this->authVersion,
            ]);

            if (!$ok) {
                if ($iniciouTransacao) {
                    $db->rollBack();
                }
                return false;
            }

            $id = (int) $db->lastInsertId();


            if ($iniciouTransacao) {
                $db->commit();
            }

            $this->id = $id;

            return true;
        } catch (Throwable $e) {
            if ($iniciouTransacao && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function atualizar(): bool
    {
        $db = Db::con();

        $sql = "UPDATE usuarios
            SET nome = :nome,
                email = :email,
                senha = :senha,
                email_token_hash = :email_token_hash,
                email_token_expiracao = :email_token_expiracao,
                senha_reset_token_hash = :senha_reset_token_hash,
                senha_reset_token_expiracao = :senha_reset_token_expiracao,
                status = :status,
                auth_version = :auth_version
            WHERE id = :id";

        $stmt = $db->prepare($sql);

        return $stmt->execute([
            ':nome'  => $this->nome,
            ':email' => $this->email,
            ':senha' => $this->senha,
            ':email_token_hash' => $this->emailTokenHash,
            ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
            ':senha_reset_token_hash' => $this->senhaResetTokenHash,
            ':senha_reset_token_expiracao' => $this->senhaResetTokenExpiracao?->format('Y-m-d H:i:s'),
            ':status' => $this->status,
            ':auth_version' => $this->authVersion,
            ':id'    => $this->id
        ]);
    }

    public function salvar(): bool
    {
        if ($this->id === null) {
            return $this->inserir();
        }

        return $this->atualizar();
    }

    public function definirTokenEmail(string $tokenHash, DateTimeImmutable $expiracao): void
    {
        if ($this->id === null) {
            throw new \DomainException('O usuário precisa estar salvo antes de receber um token.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new \InvalidArgumentException('Hash de token inválido.');
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET email_token_hash = :token_hash,
                 email_token_expiracao = :expiracao
             WHERE id = :id AND status = :status'
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':expiracao' => $expiracao->format('Y-m-d H:i:s'),
            ':id' => $this->id,
            ':status' => self::STATUS_PENDENTE,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('Somente usuários pendentes podem receber token de validação.');
        }

        $this->emailTokenHash = $tokenHash;
        $this->emailTokenExpiracao = $expiracao;
    }

    public function ativarPorToken(string $tokenHash, DateTimeImmutable $agora): bool
    {
        if ($this->id === null || $this->status !== self::STATUS_PENDENTE) {
            return false;
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET status = :ativo,
                 email_token_hash = NULL,
                 email_token_expiracao = NULL
             WHERE id = :id
               AND status = :pendente
               AND email_token_hash = :token_hash
               AND email_token_expiracao > :agora'
        );
        $stmt->execute([
            ':ativo' => self::STATUS_ATIVO,
            ':id' => $this->id,
            ':pendente' => self::STATUS_PENDENTE,
            ':token_hash' => $tokenHash,
            ':agora' => $agora->format('Y-m-d H:i:s'),
        ]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->status = self::STATUS_ATIVO;
        $this->emailTokenHash = null;
        $this->emailTokenExpiracao = null;

        return true;
    }

    public function definirTokenRedefinicaoSenha(string $tokenHash, DateTimeImmutable $expiracao): void
    {
        if ($this->id === null) {
            throw new \DomainException('O usuário precisa estar salvo antes de receber um token.');
        }
        if ($this->status !== self::STATUS_ATIVO) {
            throw new \DomainException('Somente usuários ativos podem redefinir a senha.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new \InvalidArgumentException('Hash de token inválido.');
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET senha_reset_token_hash = :token_hash,
                 senha_reset_token_expiracao = :expiracao
             WHERE id = :id AND status = :status'
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':expiracao' => $expiracao->format('Y-m-d H:i:s'),
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('Não foi possível registrar a redefinição de senha.');
        }

        $this->senhaResetTokenHash = $tokenHash;
        $this->senhaResetTokenExpiracao = $expiracao;
    }

    public function redefinirSenhaPorToken(
        string $tokenHash,
        string $novaSenha,
        DateTimeImmutable $agora
    ): bool {
        if ($this->id === null || $this->status !== self::STATUS_ATIVO) {
            return false;
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            return false;
        }

        $this->validarSenha($novaSenha);
        $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET senha = :senha,
                 senha_reset_token_hash = NULL,
                 senha_reset_token_expiracao = NULL,
                 auth_version = auth_version + 1
             WHERE id = :id
               AND status = :status
               AND senha_reset_token_hash = :token_hash
               AND senha_reset_token_expiracao > :agora'
        );
        $stmt->execute([
            ':senha' => $senhaHash,
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
            ':token_hash' => $tokenHash,
            ':agora' => $agora->format('Y-m-d H:i:s'),
        ]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->senha = $senhaHash;
        $this->senhaResetTokenHash = null;
        $this->senhaResetTokenExpiracao = null;
        $this->authVersion++;

        return true;
    }

    private static function deLinha(array $data): self
    {
        $expiracao = $data['email_token_expiracao'] !== null
            ? new DateTimeImmutable($data['email_token_expiracao'])
            : null;
        $senhaResetExpiracao = $data['senha_reset_token_expiracao'] !== null
            ? new DateTimeImmutable($data['senha_reset_token_expiracao'])
            : null;

        return new self(
            (int) $data['id'],
            $data['nome'],
            $data['email'],
            $data['senha'],
            true,
            (int) $data['status'],
            $data['email_token_hash'],
            $expiracao,
            $data['senha_reset_token_hash'],
            $senhaResetExpiracao,
            (int) $data['auth_version']
        );
    }
}
