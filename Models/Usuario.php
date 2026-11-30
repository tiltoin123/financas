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

    public function __construct(
        ?int $id,
        string $nome,
        string $email,
        string $senha,
        bool $senhaHash = false,
        int $status = self::STATUS_ATIVO,
        ?string $emailTokenHash = null,
        ?DateTimeImmutable $emailTokenExpiracao = null
    ) {
        $this->id = $id;
        $this->setNome($nome);
        $this->setEmail($email);
        $this->setSenha($senha, $senhaHash);
        $this->setStatus($status);
        $this->emailTokenHash = $emailTokenHash;
        $this->emailTokenExpiracao = $emailTokenExpiracao;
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

        $sql = "SELECT id, nome, email, senha, email_token_hash, email_token_expiracao, status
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

        $sql = "SELECT id, nome, email, senha, email_token_hash, email_token_expiracao, status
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
            'SELECT id, nome, email, senha, email_token_hash, email_token_expiracao, status
             FROM usuarios
             WHERE email_token_hash = :token_hash
               AND email_token_expiracao IS NOT NULL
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
                        (nome, email, senha, email_token_hash, email_token_expiracao, status)
                    VALUES
                        (:nome, :email, :senha, :email_token_hash, :email_token_expiracao, :status)";

            $stmt = $db->prepare($sql);

            $ok = $stmt->execute([
                ':nome'  => $this->nome,
                ':email' => $this->email,
                ':senha' => $this->senha,
                ':email_token_hash' => $this->emailTokenHash,
                ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
                ':status' => $this->status,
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
                status = :status
            WHERE id = :id";

        $stmt = $db->prepare($sql);

        return $stmt->execute([
            ':nome'  => $this->nome,
            ':email' => $this->email,
            ':senha' => $this->senha,
            ':email_token_hash' => $this->emailTokenHash,
            ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
            ':status' => $this->status,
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

    private static function deLinha(array $data): self
    {
        $expiracao = $data['email_token_expiracao'] !== null
            ? new DateTimeImmutable($data['email_token_expiracao'])
            : null;

        return new self(
            (int) $data['id'],
            $data['nome'],
            $data['email'],
            $data['senha'],
            true,
            (int) $data['status'],
            $data['email_token_hash'],
            $expiracao
        );
    }
}
