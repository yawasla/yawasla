<?php

declare(strict_types=1);

namespace Yawasla\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;

final class Publication
{
    /** @return list<array{id: int, name: string, created_at: string, published_at: ?string, is_published: bool}> */
    public function latest(string $type, int $limit): array
    {
        $rows = $this->db()->select('publication', ['id', 'name', 'created_at', 'published_at', 'is_published'], [
            'type' => $type,
            'ORDER' => ['created_at' => 'DESC', 'id' => 'DESC'],
            'LIMIT' => $limit,
        ]);

        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'created_at' => (string) $row['created_at'],
            'published_at' => $row['published_at'] === null ? null : (string) $row['published_at'],
            'is_published' => (bool) $row['is_published'],
        ], $rows ?? []);
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
