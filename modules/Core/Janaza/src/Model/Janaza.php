<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Janaza\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;

final class Janaza
{
    /** @return list<array{id: int, name: string, organization: string, salat_date: string, cancelled: bool, is_published: bool}> */
    public function latest(int $limit): array
    {
        $rows = $this->db()->select('janaza', [
            '[>]publication' => ['publication_id' => 'id'],
            '[>]organization' => ['organization_id' => 'id'],
        ], [
            'janaza.id',
            'publication.name',
            'organization.name(organization)',
            'janaza.salat_date',
            'janaza.cancelled_at',
            'publication.is_published',
        ], [
            'ORDER' => ['janaza.salat_date' => 'DESC', 'janaza.id' => 'DESC'],
            'LIMIT' => $limit,
        ]);

        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'organization' => (string) $row['organization'],
            'salat_date' => (string) $row['salat_date'],
            'cancelled' => $row['cancelled_at'] !== null,
            'is_published' => (bool) $row['is_published'],
        ], $rows ?? []);
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
