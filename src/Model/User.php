<?php

declare(strict_types=1);

namespace Yawasla\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;

final class User
{
    private const FIELDS = ['id', 'organization_id', 'email', 'first_name', 'last_name', 'roles', 'preferences', 'password'];

    /** @return array<string, mixed>|null */
    public function findActive(int $id): ?array
    {
        return $this->find(['id' => $id, 'is_activated' => 1]);
    }

    /** @return array<string, mixed>|null */
    public function findActiveByEmail(string $email): ?array
    {
        return $this->find(['email' => $email, 'is_activated' => 1]);
    }

    public function passwordHash(string $email): ?string
    {
        $hash = $this->db()->get('user', 'password', ['email' => $email, 'is_activated' => 1]);

        return is_string($hash) ? $hash : null;
    }

    public function connected(int $id): void
    {
        $this->db()->update('user', ['connected_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    public function changePassword(int $id, string $hash): void
    {
        $this->db()->update('user', ['password' => $hash], ['id' => $id]);
    }

    public function savePreference(int $id, string $name, mixed $value): void
    {
        $preferences = $this->decode($this->db()->get('user', 'preferences', ['id' => $id]));
        $preferences[$name] = $value;
        $this->db()->update('user', ['preferences' => json_encode($preferences, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)], ['id' => $id]);
    }

    /**
     * @param array<string, mixed> $where
     * @return array<string, mixed>|null
     */
    private function find(array $where): ?array
    {
        $user = $this->db()->get('user', self::FIELDS, $where);

        if (!is_array($user)) {
            return null;
        }

        $user['id'] = (int) $user['id'];
        $user['roles'] = $this->decode($user['roles']);
        $user['preferences'] = $this->decode($user['preferences']);
        $user['fingerprint'] = hash('sha256', (string) $user['password']);
        unset($user['password']);

        return $user;
    }

    /** @return array<mixed> */
    private function decode(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true) : null;

        return is_array($value) ? $value : [];
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
