<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media;

use GdImage;
use Yawasla\I18n\Translator;

final class Upload
{
    private const MAX_SIDE = 2000;

    private const MAX_PIXELS = 100_000_000;

    private const BYTES_PER_PIXEL = 5;

    private const MEMORY_MARGIN = 16 * 1024 * 1024;

    private const IMAGES = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    private const FILES = [
        'application/pdf' => ['pdf', 'application/pdf'],
        'audio/mpeg' => ['mp3', 'audio/mpeg'],
        'audio/mp4' => ['m4a', 'audio/mp4'],
        'audio/x-m4a' => ['m4a', 'audio/mp4'],
        'video/mp4' => ['mp4', 'video/mp4'],
        'video/quicktime' => ['mov', 'video/quicktime'],
    ];

    private string $mime = '';

    private ?GdImage $image = null;

    /** @param array{name: string, tmp_name: string, error: int, size: int} $file */
    public function __construct(private readonly array $file)
    {
    }

    public static function limit(): int
    {
        $limits = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))], fn (int $limit): bool => $limit > 0);

        return $limits === [] ? 0 : min($limits);
    }

    public static function size(int $bytes): string
    {
        [$size, $unit] = match (true) {
            $bytes >= 1024 ** 3 => [round($bytes / 1024 ** 3, 1), '%size% GB'],
            $bytes >= 1024 ** 2 => [round($bytes / 1024 ** 2, 1), '%size% MB'],
            default => [max(1, (int) round($bytes / 1024)), '%size% KB'],
        };

        return Translator::getInstance()->trans($unit, ['%size%' => (string) $size]);
    }

    public static function tooLarge(): string
    {
        return Translator::getInstance()->trans('This file is too large (maximum %max%).', ['%max%' => self::size(self::limit())]);
    }

    public function check(): ?string
    {
        $translator = Translator::getInstance();

        switch ($this->file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return self::tooLarge();
            case UPLOAD_ERR_NO_FILE:
                return $translator->trans('Choose a file.');
            case UPLOAD_ERR_PARTIAL:
                return $translator->trans('The upload was interrupted. Please try again.');
            default:
                return $translator->trans('The file could not be uploaded.');
        }

        $tmp = $this->file['tmp_name'];

        if (!is_uploaded_file($tmp)) {
            return $translator->trans('The file could not be uploaded.');
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);

        if (isset(self::FILES[$mime])) {
            if ($mime === 'application/pdf' && file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
                return $translator->trans('This file is not a valid PDF.');
            }

            $this->mime = $mime;

            return null;
        }

        if (!isset(self::IMAGES[$mime]) || ($mime === 'image/webp' && !(imagetypes() & IMG_WEBP))) {
            return $translator->trans('This file type is not allowed: JPEG, PNG, WebP, PDF, MP3, M4A, MP4 or MOV only.');
        }

        $info = @getimagesize($tmp);

        if ($info === false || $info[2] !== self::IMAGES[$mime] || $info[0] < 1 || $info[1] < 1) {
            return $translator->trans('This image is invalid.');
        }

        if (!$this->fits($info[0], $info[1])) {
            return $translator->trans('This image is too large for this server.');
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png' => @imagecreatefrompng($tmp),
            default => @imagecreatefromwebp($tmp),
        };

        if ($image === false) {
            return $translator->trans('This image is invalid.');
        }

        $this->mime = $mime;
        $this->image = $mime === 'image/jpeg' ? $this->orient($image, $tmp) : $image;

        return null;
    }

    public function isImage(): bool
    {
        return $this->image !== null;
    }

    /** @return array{path: string, mime: string, size: int} */
    public function store(): array
    {
        if ($this->mime === '') {
            throw new \LogicException('Upload not checked');
        }

        return $this->image === null ? $this->storeFile() : $this->storeImage($this->image);
    }

    /** @return array{path: string, mime: string, size: int} */
    private function storeFile(): array
    {
        [$extension, $mime] = self::FILES[$this->mime];
        $path = Storage::newPath($extension);
        Storage::ensureDir($path);
        $target = Storage::absolute($path);

        if (!move_uploaded_file($this->file['tmp_name'], $target)) {
            throw new \RuntimeException('Cannot move uploaded file');
        }

        chmod($target, 0644);

        return ['path' => $path, 'mime' => $mime, 'size' => (int) filesize($target)];
    }

    /** @return array{path: string, mime: string, size: int} */
    private function storeImage(GdImage $source): array
    {
        $webp = (bool) (imagetypes() & IMG_WEBP);
        $path = Storage::newPath($webp ? 'webp' : 'jpg');
        Storage::ensureDir($path);
        $written = [];

        try {
            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1, self::MAX_SIDE / max($width, $height));
            $image = $this->copy($source, 0, 0, $width, $height, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), $webp);
            $written[] = $this->save($image, Storage::absolute($path), $webp);

            foreach (Storage::PRESETS as $preset => $size) {
                $presetWebp = $webp && $size['format'] === null;
                $variant = $size['fit'] === 'contain'
                    ? $this->contain($image, $size['width'], $size['height'], $presetWebp)
                    : $this->cover($image, $size['width'], $size['height'], $presetWebp);
                $written[] = $this->save($variant, Storage::absolute($path, $preset), $presetWebp);
            }
        } catch (\Throwable $e) {
            foreach ($written as $file) {
                unlink($file);
            }

            throw $e;
        }

        return ['path' => $path, 'mime' => $webp ? 'image/webp' : 'image/jpeg', 'size' => (int) filesize($written[0])];
    }

    private function fits(int $width, int $height): bool
    {
        $pixels = $width * $height;

        if ($pixels > self::MAX_PIXELS) {
            return false;
        }

        $limit = self::bytes((string) ini_get('memory_limit'));

        if ($limit <= 0) {
            return true;
        }

        $needed = ($pixels + self::MAX_SIDE ** 2 + 1200 * 630) * self::BYTES_PER_PIXEL + self::MEMORY_MARGIN;

        return $needed <= $limit - memory_get_usage(true);
    }

    private function orient(GdImage $image, string $file): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotate = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($rotate !== 0) {
            $rotated = imagerotate($image, $rotate, 0);
            $image = $rotated === false ? $image : $rotated;
        }

        match ($orientation) {
            2, 5, 7 => imageflip($image, IMG_FLIP_HORIZONTAL),
            4 => imageflip($image, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $image;
    }

    private function cover(GdImage $source, int $width, int $height, bool $alpha): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $ratio = $width / $height;

        if ($sourceWidth / $sourceHeight > $ratio) {
            $cropWidth = (int) round($sourceHeight * $ratio);
            $cropHeight = $sourceHeight;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $ratio);
        }

        return $this->copy($source, intdiv($sourceWidth - $cropWidth, 2), intdiv($sourceHeight - $cropHeight, 2), $cropWidth, $cropHeight, $width, $height, $alpha);
    }

    private function contain(GdImage $source, int $width, int $height, bool $alpha): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min($width / $sourceWidth, $height / $sourceHeight);
        $fitWidth = max(1, (int) round($sourceWidth * $scale));
        $fitHeight = max(1, (int) round($sourceHeight * $scale));

        [$red, $green, $blue] = $this->corners($source);
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, $green, $blue));

        if ($alpha) {
            imagesavealpha($image, true);
        }

        imagecopyresampled($image, $source, intdiv($width - $fitWidth, 2), intdiv($height - $fitHeight, 2), 0, 0, $fitWidth, $fitHeight, $sourceWidth, $sourceHeight);

        return $image;
    }

    /** @return array{int, int, int} */
    private function corners(GdImage $image): array
    {
        $right = imagesx($image) - 1;
        $bottom = imagesy($image) - 1;
        $sum = [0, 0, 0];

        foreach ([[0, 0], [$right, 0], [0, $bottom], [$right, $bottom]] as [$x, $y]) {
            $color = imagecolorat($image, $x, $y);
            $opacity = 1 - (($color >> 24) & 0x7F) / 127;

            foreach ([16, 8, 0] as $i => $shift) {
                $sum[$i] += (($color >> $shift) & 0xFF) * $opacity + 255 * (1 - $opacity);
            }
        }

        return array_map(fn (float $value): int => (int) round($value / 4), $sum);
    }

    private function copy(GdImage $source, int $x, int $y, int $sourceWidth, int $sourceHeight, int $width, int $height, bool $alpha): GdImage
    {
        $image = imagecreatetruecolor($width, $height);

        if ($alpha) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 255, 255, 127));
        } else {
            imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        }

        imagecopyresampled($image, $source, 0, 0, $x, $y, $width, $height, $sourceWidth, $sourceHeight);

        return $image;
    }

    private function save(GdImage $image, string $file, bool $webp): string
    {
        if (!($webp ? imagewebp($image, $file, 80) : imagejpeg($image, $file, 82))) {
            throw new \RuntimeException('Cannot write image');
        }

        chmod($file, 0644);

        return $file;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
