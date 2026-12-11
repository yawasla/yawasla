<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media;

use Yawasla\Http\Request;

final class Storage
{
    public const PRESETS = [
        'thumb' => ['width' => 400, 'height' => 400, 'fit' => 'cover', 'format' => null],
        'og' => ['width' => 1200, 'height' => 630, 'fit' => 'contain', 'format' => 'jpeg'],
    ];

    private const PATH = '#^\d{4}/\d{2}/[0-9a-f]{32}\.(webp|jpg|png|pdf|mp3|m4a|mp4|mov)$#D';

    public static function dir(): string
    {
        return Request::getInstance()->publicDir() . '/uploads';
    }

    public static function newPath(string $extension): string
    {
        return date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
    }

    public static function absolute(string $path, ?string $preset = null): string
    {
        if (!preg_match(self::PATH, $path)) {
            throw new \InvalidArgumentException('Invalid media path');
        }

        return self::dir() . '/' . ($preset === null ? $path : self::variant($path, $preset));
    }

    public static function variant(string $path, string $preset): string
    {
        if (!isset(self::PRESETS[$preset])) {
            throw new \InvalidArgumentException('Unknown preset: ' . $preset);
        }

        $format = self::PRESETS[$preset]['format'];
        $info = pathinfo($path);

        return $info['dirname'] . '/' . $info['filename'] . '-' . $preset . '.' . ($format === 'jpeg' ? 'jpg' : $info['extension']);
    }

    /** @return list<string> */
    public static function files(string $path): array
    {
        $files = [self::absolute($path)];

        if (!in_array(pathinfo($path, PATHINFO_EXTENSION), ['webp', 'jpg', 'png'], true)) {
            return $files;
        }

        foreach (array_keys(self::PRESETS) as $preset) {
            $files[] = self::absolute($path, $preset);
        }

        return $files;
    }

    public static function rename(string $path): string
    {
        $new = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . pathinfo($path, PATHINFO_EXTENSION);
        self::ensureDir($new);
        $targets = self::files($new);

        foreach (self::files($path) as $i => $file) {
            if (is_file($file) && !rename($file, $targets[$i])) {
                throw new \RuntimeException('Cannot rename media file');
            }
        }

        return $new;
    }

    public static function remove(string $path): void
    {
        foreach (self::files($path) as $file) {
            if (is_file($file) && !unlink($file)) {
                trigger_error('Cannot delete media file: ' . $file, E_USER_WARNING);
            }
        }
    }

    public static function ensureDir(string $path): void
    {
        $dir = dirname(self::dir() . '/' . $path);

        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create upload directory');
        }
    }
}
