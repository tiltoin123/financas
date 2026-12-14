<?php

namespace Core;

use DateTimeImmutable;
use PDOException;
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
    private ?string $emailPendente;
    private ?DateTimeImmutable $emailAlteracaoExpiracao;
    private ?DateTimeImmutable $lastLogin;
    private ?DateTimeImmutable $emailValidadoEm;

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
        int $authVersion = 0,
        ?string $emailPendente = null,
        ?DateTimeImmutable $emailAlteracaoExpiracao = null,
        ?DateTimeImmutable $lastLogin = null,
        ?DateTimeImmutable $emailValidadoEm = null,
        bool $emailValidadoPorPadrao = true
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
        $this->emailPendente = $emailPendente;
        $this->emailAlteracaoExpiracao = $emailAlteracaoExpiracao;
        $this->lastLogin = $lastLogin;
        $this->emailValidadoEm = $emailValidadoEm
            ?? ($id === null && $status === self::STATUS_ATIVO && $emailValidadoPorPadrao
                ? new DateTimeImmutable('now')
                : null);
    }

    public function setNome(string $nome): void
    {
        // remove espaços nas pontas
        $nome = trim($nome);

        // valida (letras + acentos + espaço)
        if (mb_strlen($nome) > 100 || !preg_match('/^[a-zA-ZÀ-ÿ\s]+$/u', $nome)) {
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
        $this->email = self::normalizarEmail($email);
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

    public function getEmailPendente(): ?string
    {
        return $this->emailPendente;
    }

    public function getEmailAlteracaoExpiracao(): ?DateTimeImmutable
    {
        return $this->emailAlteracaoExpiracao;
    }

    public function getLastLogin(): ?DateTimeImmutable
    {
        return $this->lastLogin;
    }

    public function getEmailValidadoEm(): ?DateTimeImmutable
    {
        return $this->emailValidadoEm;
    }

    public function emailEstaValidado(): bool
    {
        return $this->emailValidadoEm !== null;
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

        $sql = "SELECT id, nome, email, email_pendente, senha, email_token_hash, email_token_expiracao,
                       email_validado_em, last_login,
                       email_alteracao_expiracao,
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

        $sql = "SELECT id, nome, email, email_pendente, senha, email_token_hash, email_token_expiracao,
                       email_validado_em, last_login,
                       email_alteracao_expiracao,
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
                    email_validado_em, last_login,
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
                    email_validado_em, last_login,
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

    public function alterarNome(string $novoNome): bool
    {
        $this->exigirUsuarioSalvoEAtivo();
        $this->setNome($novoNome);

        $stmt = Db::con()->prepare(
            'UPDATE usuarios SET nome = :nome WHERE id = :id AND status = :status'
        );
        return $stmt->execute([
            ':nome' => $this->nome,
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
        ]);
    }

    public function alterarSenha(string $senhaAtual, string $novaSenha): bool
    {
        $this->exigirUsuarioSalvoEAtivo();
        if (!$this->verificarSenha($senhaAtual)) {
            throw new \DomainException('Senha atual incorreta.');
        }
        if (password_verify($novaSenha, $this->senha)) {
            throw new \InvalidArgumentException('A nova senha deve ser diferente da senha atual.');
        }

        $this->validarSenha($novaSenha);
        $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);
        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET senha = :senha,
                 senha_reset_token_hash = NULL,
                 senha_reset_token_expiracao = NULL,
                 auth_version = auth_version + 1
             WHERE id = :id AND status = :status'
        );
        $stmt->execute([
            ':senha' => $senhaHash,
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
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

    public function iniciarAlteracaoEmail(
        string $novoEmail,
        string $senhaAtual,
        string $tokenNovoHash,
        string $chaveConclusaoHash,
        DateTimeImmutable $expiracao,
        DateTimeImmutable $agora
    ): void {
        $this->exigirUsuarioSalvoEAtivo();
        if (!$this->verificarSenha($senhaAtual)) {
            throw new \DomainException('Senha atual incorreta.');
        }

        $novoEmail = self::normalizarEmail($novoEmail);
        if ($novoEmail === $this->email) {
            throw new \InvalidArgumentException('Informe um e-mail diferente do atual.');
        }
        if (self::buscarPorEmail($novoEmail) !== null) {
            throw new \DomainException('Não foi possível utilizar o e-mail informado.');
        }
        self::validarHashToken($tokenNovoHash);
        self::validarHashToken($chaveConclusaoHash);
        if ($expiracao <= $agora) {
            throw new \InvalidArgumentException('Expiração da alteração de e-mail inválida.');
        }

        if ($this->emailAlteracaoExpiracao !== null) {
            $ttl = max(1, (int) Config::get('EMAIL_CHANGE_TTL_MINUTES', 30));
            $intervalo = max(1, (int) Config::get('EMAIL_CHANGE_RESEND_INTERVAL_SECONDS', 300));
            $geradoEm = $this->emailAlteracaoExpiracao->modify("-{$ttl} minutes");
            $permitidoEm = $geradoEm->modify("+{$intervalo} seconds");
            if ($permitidoEm > $agora) {
                throw new \DomainException('Aguarde antes de solicitar uma nova alteração de e-mail.');
            }
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET email_pendente = :email_pendente,
                  email_alteracao_token_atual_hash = NULL,
                 email_alteracao_token_novo_hash = :token_novo,
                  email_alteracao_chave_conclusao_hash = :chave_conclusao,
                 email_alteracao_atual_confirmado_em = NULL,
                 email_alteracao_novo_confirmado_em = NULL,
                 email_alteracao_expiracao = :expiracao
             WHERE id = :id AND status = :status'
        );
        $stmt->execute([
            ':email_pendente' => $novoEmail,
            ':token_novo' => $tokenNovoHash,
            ':chave_conclusao' => $chaveConclusaoHash,
            ':expiracao' => $expiracao->format('Y-m-d H:i:s'),
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('Não foi possível iniciar a alteração de e-mail.');
        }

        $this->emailPendente = $novoEmail;
        $this->emailAlteracaoExpiracao = $expiracao;
    }

    public static function confirmarNovoEmail(string $tokenHash, DateTimeImmutable $agora): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            return false;
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET email_alteracao_novo_confirmado_em = :confirmado_em,
                 email_alteracao_token_novo_hash = NULL
             WHERE email_alteracao_token_novo_hash = :token_hash
               AND email_pendente IS NOT NULL
               AND email_alteracao_expiracao > :agora_limite
               AND email_alteracao_novo_confirmado_em IS NULL
               AND status = :status'
        );
        $stmt->execute([
            ':confirmado_em' => $agora->format('Y-m-d H:i:s'),
            ':agora_limite' => $agora->format('Y-m-d H:i:s'),
            ':token_hash' => $tokenHash,
            ':status' => self::STATUS_ATIVO,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function estadoAlteracaoEmail(DateTimeImmutable $agora): string
    {
        if ($this->id === null) {
            return 'ausente';
        }
        $stmt = Db::con()->prepare(
            'SELECT email_pendente, email_alteracao_novo_confirmado_em, email_alteracao_expiracao
             FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $this->id]);
        $linha = $stmt->fetch();
        if (!$linha || $linha['email_pendente'] === null) {
            return 'ausente';
        }
        if ($linha['email_alteracao_expiracao'] === null
            || new DateTimeImmutable($linha['email_alteracao_expiracao']) <= $agora) {
            return 'expirada';
        }
        return $linha['email_alteracao_novo_confirmado_em'] !== null ? 'confirmada' : 'aguardando';
    }

    public function concluirAlteracaoEmail(string $chaveConclusaoHash, DateTimeImmutable $agora): ?string
    {
        $this->exigirUsuarioSalvoEAtivo();
        self::validarHashToken($chaveConclusaoHash);
        $db = Db::con();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                'SELECT email_pendente FROM usuarios
                 WHERE id = :id
                   AND email_pendente IS NOT NULL
                   AND email_alteracao_chave_conclusao_hash = :chave
                   AND email_alteracao_novo_confirmado_em IS NOT NULL
                   AND email_alteracao_expiracao > :agora
                   AND status = :status
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([
                ':id' => $this->id,
                ':chave' => $chaveConclusaoHash,
                ':agora' => $agora->format('Y-m-d H:i:s'),
                ':status' => self::STATUS_ATIVO,
            ]);
            $novoEmail = $stmt->fetchColumn();
            if ($novoEmail === false) {
                $db->rollBack();
                return null;
            }

            $concluir = $db->prepare(
                'UPDATE usuarios
                 SET email = email_pendente,
                     email_pendente = NULL,
                     email_validado_em = email_alteracao_novo_confirmado_em,
                     email_alteracao_token_atual_hash = NULL,
                     email_alteracao_token_novo_hash = NULL,
                     email_alteracao_chave_conclusao_hash = NULL,
                     email_alteracao_atual_confirmado_em = NULL,
                     email_alteracao_novo_confirmado_em = NULL,
                     email_alteracao_expiracao = NULL,
                     auth_version = auth_version + 1
                 WHERE id = :id'
            );
            try {
                $concluir->execute([':id' => $this->id]);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                self::limparAlteracaoEmailNoBanco($this->id);
                $db->commit();
                return null;
            }
            $db->commit();
            return (string) $novoEmail;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function cancelarAlteracaoEmail(): bool
    {
        $this->exigirUsuarioSalvoEAtivo();
        self::limparAlteracaoEmailNoBanco($this->id);
        $this->emailPendente = null;
        $this->emailAlteracaoExpiracao = null;
        return true;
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
                        (nome, email, senha, email_token_hash, email_token_expiracao, email_validado_em,
                         senha_reset_token_hash, senha_reset_token_expiracao, status, auth_version, last_login)
                    VALUES
                        (:nome, :email, :senha, :email_token_hash, :email_token_expiracao, :email_validado_em,
                         :senha_reset_token_hash, :senha_reset_token_expiracao, :status, :auth_version, :last_login)";

            $stmt = $db->prepare($sql);

            $ok = $stmt->execute([
                ':nome'  => $this->nome,
                ':email' => $this->email,
                ':senha' => $this->senha,
                ':email_token_hash' => $this->emailTokenHash,
                ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
                ':email_validado_em' => $this->emailValidadoEm?->format('Y-m-d H:i:s'),
                ':senha_reset_token_hash' => $this->senhaResetTokenHash,
                ':senha_reset_token_expiracao' => $this->senhaResetTokenExpiracao?->format('Y-m-d H:i:s'),
                ':status' => $this->status,
                ':auth_version' => $this->authVersion,
                ':last_login' => $this->lastLogin?->format('Y-m-d H:i:s'),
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
                 email_validado_em = :email_validado_em,
                senha_reset_token_hash = :senha_reset_token_hash,
                senha_reset_token_expiracao = :senha_reset_token_expiracao,
                status = :status,
                 auth_version = :auth_version,
                 last_login = :last_login
            WHERE id = :id";

        $stmt = $db->prepare($sql);

        return $stmt->execute([
            ':nome'  => $this->nome,
            ':email' => $this->email,
            ':senha' => $this->senha,
            ':email_token_hash' => $this->emailTokenHash,
            ':email_token_expiracao' => $this->emailTokenExpiracao?->format('Y-m-d H:i:s'),
            ':email_validado_em' => $this->emailValidadoEm?->format('Y-m-d H:i:s'),
            ':senha_reset_token_hash' => $this->senhaResetTokenHash,
            ':senha_reset_token_expiracao' => $this->senhaResetTokenExpiracao?->format('Y-m-d H:i:s'),
            ':status' => $this->status,
            ':auth_version' => $this->authVersion,
            ':last_login' => $this->lastLogin?->format('Y-m-d H:i:s'),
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
             WHERE id = :id
               AND status IN (:ativo, :pendente)
               AND email_validado_em IS NULL'
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':expiracao' => $expiracao->format('Y-m-d H:i:s'),
            ':id' => $this->id,
            ':ativo' => self::STATUS_ATIVO,
            ':pendente' => self::STATUS_PENDENTE,
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('Somente usuários com e-mail não validado podem receber token de validação.');
        }

        $this->emailTokenHash = $tokenHash;
        $this->emailTokenExpiracao = $expiracao;
    }

    public function validarEmailPorToken(string $tokenHash, DateTimeImmutable $agora): bool
    {
        if ($this->id === null || $this->emailValidadoEm !== null
            || !in_array($this->status, [self::STATUS_ATIVO, self::STATUS_PENDENTE], true)) {
            return false;
        }

        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET status = CASE WHEN status = :pendente_case THEN :ativo ELSE status END,
                 email_validado_em = :validado_em,
                 email_token_hash = NULL,
                 email_token_expiracao = NULL
             WHERE id = :id
               AND status IN (:ativo_atual, :pendente_filtro)
               AND email_validado_em IS NULL
               AND email_token_hash = :token_hash
               AND email_token_expiracao > :agora_limite'
        );
        $stmt->execute([
            ':ativo' => self::STATUS_ATIVO,
            ':ativo_atual' => self::STATUS_ATIVO,
            ':id' => $this->id,
            ':pendente_case' => self::STATUS_PENDENTE,
            ':pendente_filtro' => self::STATUS_PENDENTE,
            ':token_hash' => $tokenHash,
            ':validado_em' => $agora->format('Y-m-d H:i:s'),
            ':agora_limite' => $agora->format('Y-m-d H:i:s'),
        ]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->status = self::STATUS_ATIVO;
        $this->emailValidadoEm = $agora;
        $this->emailTokenHash = null;
        $this->emailTokenExpiracao = null;

        return true;
    }

    public function registrarLogin(DateTimeImmutable $agora): bool
    {
        if ($this->id === null || $this->status !== self::STATUS_ATIVO || !$this->emailEstaValidado()) {
            return false;
        }
        $stmt = Db::con()->prepare(
            'UPDATE usuarios SET last_login = :agora
             WHERE id = :id AND status = :status AND email_validado_em IS NOT NULL'
        );
        $ok = $stmt->execute([
            ':agora' => $agora->format('Y-m-d H:i:s'),
            ':id' => $this->id,
            ':status' => self::STATUS_ATIVO,
        ]);
        if ($ok) {
            $this->lastLogin = $agora;
        }
        return $ok;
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
        $emailAlteracaoExpiracao = ($data['email_alteracao_expiracao'] ?? null) !== null
            ? new DateTimeImmutable($data['email_alteracao_expiracao'])
            : null;
        $lastLogin = ($data['last_login'] ?? null) !== null
            ? new DateTimeImmutable($data['last_login'])
            : null;
        $emailValidadoEm = ($data['email_validado_em'] ?? null) !== null
            ? new DateTimeImmutable($data['email_validado_em'])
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
            (int) $data['auth_version'],
            $data['email_pendente'] ?? null,
            $emailAlteracaoExpiracao,
            $lastLogin,
            $emailValidadoEm,
            false
        );
    }

    private static function normalizarEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Email inválido');
        }
        return $email;
    }

    private static function validarHashToken(string $tokenHash): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new \InvalidArgumentException('Hash de token inválido.');
        }
    }

    private function exigirUsuarioSalvoEAtivo(): void
    {
        if ($this->id === null || $this->status !== self::STATUS_ATIVO) {
            throw new \DomainException('A operação exige um usuário ativo e salvo.');
        }
    }

    private static function limparAlteracaoEmailNoBanco(int $usuarioId): void
    {
        $stmt = Db::con()->prepare(
            'UPDATE usuarios
             SET email_pendente = NULL,
                 email_alteracao_token_atual_hash = NULL,
                 email_alteracao_token_novo_hash = NULL,
                  email_alteracao_chave_conclusao_hash = NULL,
                 email_alteracao_atual_confirmado_em = NULL,
                 email_alteracao_novo_confirmado_em = NULL,
                 email_alteracao_expiracao = NULL
             WHERE id = :id'
        );
        $stmt->execute([':id' => $usuarioId]);
    }
}
