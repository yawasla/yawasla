<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media;

use Yawasla\Http\NotFoundException;
use Yawasla\Http\Request;

final class FileResponse
{
    private const CHUNK = 65536;

    public static function send(string $file, string $mime, ?string $cache): string
    {
        $size = is_file($file) ? filesize($file) : false;

        if ($size === false) {
            throw new NotFoundException();
        }

        $request = Request::getInstance();
        $etag = '"' . substr(hash('sha256', basename($file) . ':' . $size), 0, 32) . '"';

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline');
        header('Accept-Ranges: bytes');
        header('ETag: ' . $etag);

        if ($cache !== null) {
            header('Cache-Control: ' . $cache);
        }

        if (self::matches($request->header('If-None-Match'), $etag)) {
            http_response_code(304);

            return '';
        }

        [$start, $end] = [0, $size - 1];
        $range = $request->header('Range');

        if ($range !== null && $size > 0) {
            $bounds = self::range($range, $size);

            if ($bounds === null) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);

                return '';
            }

            [$start, $end] = $bounds;
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        header('Content-Length: ' . ($end - $start + 1));

        if ($request->method() === 'HEAD' || $size === 0) {
            return '';
        }

        $handle = fopen($file, 'rb');

        if ($handle === false) {
            throw new NotFoundException();
        }

        fseek($handle, $start);
        $left = $end - $start + 1;

        while ($left > 0 && !feof($handle) && !connection_aborted()) {
            $chunk = fread($handle, min(self::CHUNK, $left));

            if ($chunk === false || $chunk === '') {
                break;
            }

            echo $chunk;
            flush();
            $left -= strlen($chunk);
        }

        fclose($handle);

        return '';
    }

    private static function matches(?string $header, string $etag): bool
    {
        if ($header === null) {
            return false;
        }

        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/' . $etag) {
                return true;
            }
        }

        return false;
    }

    /** @return array{int, int}|null */
    private static function range(string $header, int $size): ?array
    {
        if (!preg_match('/^bytes=(\d{0,18})-(\d{0,18})$/D', trim($header), $m) || ($m[1] === '' && $m[2] === '')) {
            return null;
        }

        if ($m[1] === '') {
            $length = (int) $m[2];

            return $length === 0 ? null : [max(0, $size - $length), $size - 1];
        }

        $start = (int) $m[1];
        $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);

        return $start > $end ? null : [$start, $end];
    }
}
