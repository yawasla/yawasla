<?php

declare(strict_types=1);

namespace Yawasla\Model;

use Medoo\Medoo;
use Yawasla\Auth\Password;
use Yawasla\Database\Connection;

final class User
{
    public const PROFILE = [
        'first_name' => ['required' => true, 'max' => 100],
        'last_name' => ['required' => true, 'max' => 100],
        'phone' => ['max' => 30],
    ];

    public const ROLES = ['user', 'admin'];

    private const FIELDS = ['id', 'organization_id', 'email', 'first_name', 'last_name', 'roles', 'preferences', 'password'];

    private const DETAILS = ['id', 'organization_id', 'email', 'first_name', 'last_name', 'phone', 'roles', 'created_at', 'connected_at', 'is_activated'];

    private const ACTIVE = ['user.is_activated' => 1, 'organization.is_activated' => 1];

    /** @return array<string, mixed>|null */
    public function findActive(int $id): ?array
    {
        return $this->find(['user.id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findActiveByEmail(string $email): ?array
    {
        return $this->find(['user.email' => $email]);
    }

    /** @return array<string, mixed>|null */
    public function details(int $id): ?array
    {
        return $this->normalize($this->db()->get('user', self::DETAILS, ['id' => $id]));
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $rows = $this->db()->select('user', self::DETAILS, ['ORDER' => ['is_activated' => 'DESC', 'last_name' => 'ASC', 'first_name' => 'ASC']]);

        return array_values(array_filter(array_map($this->normalize(...), $rows)));
    }

    /** @return list<int> */
    public function activeAdminIds(): array
    {
        $ids = [];

        foreach ($this->db()->select('user', ['id', 'roles'], ['is_activated' => 1]) as $row) {
            if (in_array('admin', $this->decode($row['roles']), true)) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $where = ['email' => $email, 'is_activated' => 1];

        if ($exceptId !== null) {
            $where['id[!]'] = $exceptId;
        }

        return $this->db()->has('user', $where);
    }

    public function passwordHash(string $email): ?string
    {
        $hash = $this->active('user.password', ['user.email' => $email]);

        return is_string($hash) ? $hash : null;
    }

    public function checkPassword(int $id, #[\SensitiveParameter] string $password): bool
    {
        $hash = $this->active('user.password', ['user.id' => $id]);

        return is_string($hash) && Password::verify($password, $hash);
    }

    /**
     * @param array<string, string> $values
     * @param list<string> $roles
     */
    public function create(array $values, int $organizationId, array $roles): int
    {
        $this->db()->insert('user', $this->row($values) + [
            'organization_id' => $organizationId,
            'email' => $values['email'],
            'roles' => json_encode($roles, JSON_THROW_ON_ERROR),
            'password' => Password::hash(bin2hex(random_bytes(32))),
            'created_at' => date('Y-m-d H:i:s'),
            'is_activated' => 1,
        ]);

        return (int) $this->db()->id();
    }

    /**
     * @param array<string, string> $values
     * @param list<string> $roles
     */
    public function update(int $id, array $values, array $roles): void
    {
        $this->db()->update('user', $this->row($values) + [
            'email' => $values['email'],
            'roles' => json_encode($roles, JSON_THROW_ON_ERROR),
        ], ['id' => $id]);
    }

    /** @param array<string, string> $values */
    public function updateProfile(int $id, array $values): void
    {
        $this->db()->update('user', $this->row($values), ['id' => $id]);
    }

    public function setActivated(int $id, bool $activated): void
    {
        $this->db()->update('user', [
            'is_activated' => $activated ? 1 : null,
            'deactivated_at' => $activated ? null : date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    public function requestEmail(int $id, string $email): void
    {
        $this->db()->update('user', ['email_verification' => $email], ['id' => $id]);
    }

    /** @return array{old: string, new: string}|null */
    public function confirmEmail(int $id): ?array
    {
        $row = $this->active(['user.email', 'user.email_verification'], ['user.id' => $id]);
        $email = is_array($row) ? $row['email_verification'] : null;

        if (!is_string($email) || $email === '' || $this->emailTaken($email, $id)) {
            return null;
        }

        $this->db()->update('user', ['email' => $email, 'email_verification' => null], ['id' => $id]);

        return ['old' => (string) $row['email'], 'new' => $email];
    }

    public function connected(int $id): void
    {
        $this->db()->update('user', ['connected_at' => date('Y-m-d H:i:s'), 'email_verification' => null], ['id' => $id]);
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
        $user = $this->active(array_map(fn (string $field): string => 'user.' . $field, self::FIELDS), $where);

        if (!is_array($user)) {
            return null;
        }

        $user['id'] = (int) $user['id'];
        $user['organization_id'] = (int) $user['organization_id'];
        $user['roles'] = $this->decode($user['roles']);
        $user['preferences'] = $this->decode($user['preferences']);
        $user['fingerprint'] = hash('sha256', (string) $user['password']);
        unset($user['password']);

        return $user;
    }

    /**
     * @param string|list<string> $columns
     * @param array<string, mixed> $where
     */
    private function active(string|array $columns, array $where): mixed
    {
        return $this->db()->get('user', ['[><]organization' => ['organization_id' => 'id']], $columns, $where + self::ACTIVE);
    }

    /** @return array<string, mixed>|null */
    private function normalize(mixed $row): ?array
    {
        if (!is_array($row)) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['organization_id'] = (int) $row['organization_id'];
        $row['roles'] = $this->decode($row['roles']);
        $row['is_activated'] = (bool) $row['is_activated'];

        return $row;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string|null>
     */
    private function row(array $values): array
    {
        $row = [];

        foreach (array_keys(self::PROFILE) as $name) {
            $value = $values[$name] ?? '';
            $row[$name] = $value === '' ? null : $value;
        }

        return $row;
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
