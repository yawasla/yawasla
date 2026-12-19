<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\News\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;
use Yawasla\Http\PublicationUrl;

final class News
{
    public const TYPE = 'news';

    public const FIELDS = [
        'name' => ['required' => true, 'max' => 255],
        'content' => ['required' => true, 'max' => 255],
        'organization_id' => [],
        'media_id' => [],
    ];

    private const COLUMNS = [
        'news.id',
        'news.publication_id',
        'news.organization_id',
        'news.content',
        'news.media_id',
        'publication.user_id',
        'publication.slug',
        'publication.name',
        'publication.created_at',
        'publication.published_at',
        'publication.is_published',
        'organization.name(organization)',
        'user.first_name',
        'user.last_name',
        'media.alt(media_alt)',
        'media_publication.slug(media_slug)',
        'media_publication.is_published(media_published)',
    ];

    private const JOIN = [
        '[>]publication' => ['publication_id' => 'id'],
        '[>]organization' => ['organization_id' => 'id'],
        '[>]user' => ['publication.user_id' => 'id'],
        '[>]media' => ['media_id' => 'id'],
        '[>]publication(media_publication)' => ['media.publication_id' => 'id'],
    ];

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->get(['news.id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findPublished(int $publicationId): ?array
    {
        return $this->get(['news.publication_id' => $publicationId] + $this->published());
    }

    /**
     * @param list<int> $organizationIds
     * @return list<array<string, mixed>>
     */
    public function page(int $page, int $perPage, array $organizationIds): array
    {
        return $this->select([
            'news.organization_id' => $organizationIds,
            'ORDER' => ['publication.created_at' => 'DESC', 'news.id' => 'DESC'],
            'LIMIT' => [($page - 1) * $perPage, $perPage],
        ]);
    }

    /** @param list<int> $organizationIds */
    public function count(array $organizationIds): int
    {
        return (int) $this->db()->count('news', ['organization_id' => $organizationIds]);
    }

    /** @return list<array<string, mixed>> */
    public function publishedPage(int $page, int $perPage): array
    {
        return $this->select($this->published() + [
            'ORDER' => ['publication.published_at' => 'DESC', 'news.id' => 'DESC'],
            'LIMIT' => [($page - 1) * $perPage, $perPage],
        ]);
    }

    public function publishedCount(): int
    {
        return (int) $this->db()->count('news', self::JOIN, 'news.id', $this->published());
    }

    public function create(int $userId, string $name, string $content, int $organizationId, ?int $mediaId, bool $published): int
    {
        $id = 0;

        $this->db()->action(function (Medoo $db) use ($userId, $name, $content, $organizationId, $mediaId, $published, &$id): void {
            $now = date('Y-m-d H:i:s');
            $db->insert('publication', [
                'user_id' => $userId,
                'slug' => bin2hex(random_bytes(16)),
                'name' => $name,
                'type' => self::TYPE,
                'created_at' => $now,
                'published_at' => $published ? $now : null,
                'is_published' => $published ? 1 : 0,
            ]);
            $publicationId = (int) $db->id();
            $db->update('publication', ['slug' => $this->slug($publicationId, $name)], ['id' => $publicationId]);
            $db->insert('news', [
                'publication_id' => $publicationId,
                'organization_id' => $organizationId,
                'content' => $content,
                'digest_included' => 1,
                'media_id' => $mediaId,
            ]);
            $id = (int) $db->id();
        });

        return $id;
    }

    /** @param array<string, mixed> $news */
    public function update(array $news, string $name, string $content, int $organizationId, ?int $mediaId, bool $published): void
    {
        $this->db()->action(function (Medoo $db) use ($news, $name, $content, $organizationId, $mediaId, $published): void {
            $publication = ['name' => $name, 'slug' => $this->slug($news['publication_id'], $name)];

            if ($published !== $news['is_published']) {
                $publication += ['is_published' => $published ? 1 : 0, 'published_at' => $published ? date('Y-m-d H:i:s') : null];
            }

            $db->update('publication', $publication, ['id' => $news['publication_id']]);
            $db->update('news', [
                'organization_id' => $organizationId,
                'content' => $content,
                'media_id' => $mediaId,
            ], ['id' => $news['id']]);
        });
    }

    public function delete(int $id, int $publicationId): void
    {
        $this->db()->action(function (Medoo $db) use ($id, $publicationId): void {
            $db->delete('notification', ['publication_id' => $publicationId]);
            $db->delete('news', ['id' => $id]);
            $db->delete('publication', ['id' => $publicationId]);
        });
    }

    private function slug(int $publicationId, string $name): string
    {
        $base = PublicationUrl::slug($publicationId, $name);
        $slug = $base;

        for ($i = 2; $this->db()->has('publication', ['slug' => $slug, 'id[!]' => $publicationId]); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    private function published(): array
    {
        return [
            'publication.is_published' => 1,
            'publication.published_at[<=]' => date('Y-m-d H:i:s'),
            'organization.is_activated' => 1,
        ];
    }

    /**
     * @param array<string, mixed> $where
     * @return array<string, mixed>|null
     */
    private function get(array $where): ?array
    {
        $row = $this->db()->get('news', self::JOIN, self::COLUMNS, $where);

        return is_array($row) ? $this->row($row) : null;
    }

    /**
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private function select(array $where): array
    {
        return array_map($this->row(...), $this->db()->select('news', self::JOIN, self::COLUMNS, $where) ?? []);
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
            'organization_id' => (int) $row['organization_id'],
            'organization' => (string) $row['organization'],
            'user_id' => (int) $row['user_id'],
            'author' => trim($row['first_name'] . ' ' . $row['last_name']),
            'name' => (string) $row['name'],
            'content' => (string) $row['content'],
            'created_at' => (string) $row['created_at'],
            'published_at' => $row['published_at'] === null ? null : (string) $row['published_at'],
            'is_published' => (bool) $row['is_published'],
            'url' => PublicationUrl::path('news', (string) $row['slug'], (string) $row['created_at']),
            'media_id' => $row['media_id'] === null ? null : (int) $row['media_id'],
            'image' => $row['media_published'] ? ['slug' => (string) $row['media_slug'], 'alt' => (string) ($row['media_alt'] ?? '')] : null,
        ];
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
