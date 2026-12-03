<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\LoginUsers;

use CMS\Application\Interface\CrudHandlerInterface;

final class LoginUsersHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string) (
            $postData['id']
            ?? $postData['login_users__id']
            ?? $postData['login_users_load_id']
            ?? ''
        ));

        $data = [
            'email' => $postData['login_users__email'] ?? '',
            'password' => $postData['login_users__password'] ?? '',
            'username' => $postData['login_users__username'] ?? '',
            'role_id' => $postData['login_users__role_id'] ?? '',
            'is_verified' => $postData['login_users__is_verified'] ?? '',
            'verify_token' => $postData['login_users__verify_token'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'LoginUsers gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'LoginUsers aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'LoginUsers gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM login_users WHERE id = ?"
        );

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $username = $data['username'] ?? '';
        $role_id = $data['role_id'] ?? '';
        $is_verified = $data['is_verified'] ?? '';
        $verify_token = $data['verify_token'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO login_users (
        id,
        email,
        password,
        username,
        role_id,
        is_verified,
        verify_token
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $id,
            $email,
            $password,
            $username,
            $role_id,
            $is_verified,
            $verify_token
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $username = $data['username'] ?? '';
        $role_id = $data['role_id'] ?? '';
        $is_verified = $data['is_verified'] ?? '';
        $verify_token = $data['verify_token'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE login_users
    SET
        email = ?,
        password = ?,
        username = ?,
        role_id = ?,
        is_verified = ?,
        verify_token = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $email,
            $password,
            $username,
            $role_id,
            $is_verified,
            $verify_token,
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM login_users
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "s",
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
