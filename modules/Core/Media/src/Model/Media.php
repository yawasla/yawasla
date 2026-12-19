<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;

final class Media
{
    public const TYPE = 'media';

    private const COLUMNS = [
        'media.id',
        'media.publication_id',
        'media.path',
        'media.filename',
        'media.mime',
        'media.size',
        'media.alt',
        'publication.slug',
        'publication.name',
        'publication.created_at',
        'publication.published_at',
        'publication.is_published',
        'publication.user_id',
        'user.first_name',
        'user.last_name',
    ];

    private const JOIN = [
        '[>]publication' => ['publication_id' => 'id'],
        '[>]user' => ['publication.user_id' => 'id'],
    ];

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->get('media', self::JOIN, self::COLUMNS, ['media.id' => $id]);

        return is_array($row) ? $this->row($row) : null;
    }

    /** @return array<string, mixed>|null */
    public function findPublished(string $slug): ?array
    {
        $row = $this->db()->get('media', self::JOIN, self::COLUMNS, [
            'publication.slug' => $slug,
            'publication.type' => self::TYPE,
            'publication.is_published' => 1,
            'publication.published_at[<=]' => date('Y-m-d H:i:s'),
        ]);

        return is_array($row) ? $this->row($row) : null;
    }

    /** @return list<array<string, mixed>> */
    public function page(int $page, int $perPage, string $search = '', string $publishedKind = ''): array
    {
        [$where, $map] = $this->search($search, $publishedKind);
        $rows = $this->db()->select('media', self::JOIN, self::COLUMNS, Medoo::raw(
            $where . ' ORDER BY <publication.created_at> DESC, <media.id> DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $map,
        ));

        return array_map($this->row(...), $rows ?? []);
    }

    public function count(string $search = '', string $publishedKind = ''): int
    {
        [$where, $map] = $this->search($search, $publishedKind);

        return (int) $this->db()->count('media', self::JOIN, 'media.id', Medoo::raw($where, $map));
    }

    public function slugTaken(string $slug): bool
    {
        return $this->db()->has('publication', ['slug' => $slug]);
    }

    /** @param array{path: string, mime: string, size: int} $file */
    public function create(int $userId, string $name, string $slug, string $filename, array $file): int
    {
        $db = $this->db();
        $id = 0;
        $now = date('Y-m-d H:i:s');

        $db->action(function (Medoo $db) use ($userId, $name, $slug, $filename, $file, $now, &$id): void {
            $db->insert('publication', [
                'user_id' => $userId,
                'slug' => $slug,
                'name' => $name,
                'type' => self::TYPE,
                'created_at' => $now,
                'published_at' => $now,
                'is_published' => 1,
            ]);
            $db->insert('media', [
                'publication_id' => (int) $db->id(),
                'path' => $file['path'],
                'filename' => $filename,
                'mime' => $file['mime'],
                'size' => $file['size'],
            ]);
            $id = (int) $db->id();
        });

        return $id;
    }

    /** @param array{path: string, mime: string, size: int} $file */
    public function replaceFile(int $id, string $filename, array $file): void
    {
        $this->db()->update('media', [
            'path' => $file['path'],
            'filename' => $filename,
            'mime' => $file['mime'],
            'size' => $file['size'],
        ], ['id' => $id]);
    }

    public function updateAlt(int $id, string $alt): void
    {
        $this->db()->update('media', ['alt' => $alt === '' ? null : $alt], ['id' => $id]);
    }

    public function movePath(int $id, string $path): void
    {
        $this->db()->update('media', ['path' => $path], ['id' => $id]);
    }

    public function setPublished(int $publicationId, bool $published): void
    {
        $this->db()->update('publication', [
            'is_published' => $published ? 1 : 0,
            'published_at' => $published ? date('Y-m-d H:i:s') : null,
        ], ['id' => $publicationId]);
    }

    public function usage(int $id): int
    {
        $db = $this->db();

        return (int) $db->count('article', [
            'OR' => ['media_id' => $id, 'content[~]' => '%[media:' . $id . ']%'],
        ]) + (int) $db->count('news', ['media_id' => $id]);
    }

    public function delete(int $id, int $publicationId): void
    {
        $this->db()->action(function (Medoo $db) use ($id, $publicationId): void {
            $db->update('news', ['media_id' => null], ['media_id' => $id]);
            $db->update('article', ['media_id' => null], ['media_id' => $id]);
            $db->delete('media', ['id' => $id]);
            $db->delete('publication', ['id' => $publicationId]);
        });
    }

    /** @return array{string, array<string, string>} */
    private function search(string $search, string $publishedKind): array
    {
        $conditions = [];
        $map = [];

        if ($search !== '') {
            $search = mb_strtolower($search);
            $conditions[] = '(INSTR(LOWER(<publication.name>), :search_name) > 0 OR INSTR(LOWER(<media.filename>), :search_filename) > 0)';
            $map += [':search_name' => $search, ':search_filename' => $search];
        }

        if ($publishedKind !== '') {
            $conditions[] = '<publication.is_published> = 1 AND <media.mime> LIKE :kind';
            $map[':kind'] = $publishedKind . '/%';
        }

        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $map];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'publication_id' => (int) $row['publication_id'],
            'path' => (string) $row['path'],
            'filename' => (string) $row['filename'],
            'mime' => (string) $row['mime'],
            'size' => (int) $row['size'],
            'alt' => (string) ($row['alt'] ?? ''),
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'created_at' => (string) $row['created_at'],
            'published_at' => $row['published_at'] === null ? null : (string) $row['published_at'],
            'is_published' => (bool) $row['is_published'],
            'user_id' => (int) $row['user_id'],
            'author' => trim($row['first_name'] . ' ' . $row['last_name']),
            'kind' => match (true) {
                str_starts_with((string) $row['mime'], 'image/') => 'image',
                str_starts_with((string) $row['mime'], 'audio/') => 'audio',
                str_starts_with((string) $row['mime'], 'video/') => 'video',
                default => 'pdf',
            },
        ];
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
