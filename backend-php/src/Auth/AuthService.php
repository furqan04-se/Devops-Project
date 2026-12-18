<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\HttpException;
use PDO;
use PDOException;

/** Registration, login and opaque bearer tokens (only a SHA-256 hash of each token is stored). */
final class AuthService
{
    public function __construct(private readonly PDO $db, private readonly int $tokenTtlSeconds = 86400)
    {
    }

    /** @return array{id: int, name: string, email: string} */
    public function register(string $name, string $email, string $password): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Name is required (max 100 characters).';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'Validation failed', ['fields' => $errors]);
        }

        try {
            $stmt = $this->db->prepare('INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), gmdate('c')]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'UNIQUE')) {
                throw new HttpException(409, 'An account with this email already exists');
            }
            throw $e;
        }

        return ['id' => (int) $this->db->lastInsertId(), 'name' => $name, 'email' => $email];
    }

    /** @return array{id: int, name: string, email: string} */
    public function verifyCredentials(string $email, string $password): array
    {
        $stmt = $this->db->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ?');
        $stmt->execute([strtolower(trim($email))]);
        /** @var array{id: int|string, name: string, email: string, password_hash: string}|false $row */
        $row = $stmt->fetch();
        if ($row === false || !password_verify($password, $row['password_hash'])) {
            throw new HttpException(401, 'Invalid email or password');
        }

        return ['id' => (int) $row['id'], 'name' => $row['name'], 'email' => $row['email']];
    }

    public function issueToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->prepare('DELETE FROM tokens WHERE expires_at < ?')->execute([time()]);
        $this->db->prepare('INSERT INTO tokens (token_hash, user_id, expires_at) VALUES (?, ?, ?)')
            ->execute([hash('sha256', $token), $userId, time() + $this->tokenTtlSeconds]);

        return $token;
    }

    /** @return array{id: int, name: string, email: string}|null */
    public function userForToken(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email FROM tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at >= ?'
        );
        $stmt->execute([hash('sha256', $token), time()]);
        /** @var array{id: int|string, name: string, email: string}|false $row */
        $row = $stmt->fetch();

        return $row === false ? null : ['id' => (int) $row['id'], 'name' => $row['name'], 'email' => $row['email']];
    }

    public function revoke(string $token): void
    {
        $this->db->prepare('DELETE FROM tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
}
