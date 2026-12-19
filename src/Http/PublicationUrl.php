<?php

declare(strict_types=1);

namespace Yawasla\Http;

use Yawasla\Model\Setting;

final class PublicationUrl
{
    public const SETTING = 'url_format';

    public const FORMATS = ['id', 'year', 'month'];

    private const TITLE_MAX = 100;

    private static ?string $format = null;

    public static function format(): string
    {
        if (self::$format === null) {
            $format = (new Setting())->get(self::SETTING);
            self::$format = in_array($format, self::FORMATS, true) ? $format : self::FORMATS[0];
        }

        return self::$format;
    }

    public static function slug(int $publicationId, string $name): string
    {
        $title = self::ascii($name);

        if (strlen($title) > self::TITLE_MAX) {
            $title = substr($title, 0, self::TITLE_MAX + 1);
            $title = substr($title, 0, strrpos($title, '-') ?: self::TITLE_MAX);
        }

        return $publicationId . ($title === '' ? '' : '-' . $title);
    }

    public static function id(string $slug): ?int
    {
        return preg_match('/^([1-9]\d{0,8})(?:-|$)/D', $slug, $m) ? (int) $m[1] : null;
    }

    public static function path(string $route, string $slug, string $createdAt): string
    {
        $router = Router::getInstance();

        return match (self::format()) {
            'year' => $router->path($route . '_dated', ['date' => substr($createdAt, 0, 4), 'slug' => $slug]),
            'month' => $router->path($route . '_dated', ['date' => substr($createdAt, 0, 7), 'slug' => $slug]),
            default => $router->path($route, ['slug' => $slug]),
        };
    }

    public static function absolute(string $path): string
    {
        return rtrim((new Setting())->get('site_url'), '/') . substr($path, strlen(Router::getInstance()->basePath()));
    }

    private static function ascii(string $name): string
    {
        $name = str_replace(['’', '‘', "'", '`', '"'], ' ', $name);
        $ascii = function_exists('transliterator_transliterate') ? transliterator_transliterate('Latin-ASCII', $name) : false;

        if ($ascii === false) {
            $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
            $ascii = str_replace(["'", '`', '"', '^', '~'], '', $ascii);
        }

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
    }
}
