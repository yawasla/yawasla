<?php

declare(strict_types=1);

namespace Yawasla\Auth;

use Yawasla\Http\Request;

final class Throttle
{
    private const MAX = 5;

    private const WINDOW = 3600;

    private const GC_DIVISOR = 100;

    private string $file;

    public function __construct()
    {
        $this->file = dirname(__DIR__, 2) . '/data/cache/throttle/' . hash('sha256', self::client(Request::getInstance()->ip()));
    }

    public function blocked(): bool
    {
        $handle = $this->open(LOCK_SH);

        if ($handle === null) {
            return true;
        }

        $attempts = $this->attempts($handle);
        $this->close($handle);

        return count($attempts) >= self::MAX;
    }

    public function hit(): bool
    {
        $handle = $this->open(LOCK_EX);

        if ($handle === null) {
            return false;
        }

        $attempts = $this->attempts($handle);
        $allowed = count($attempts) < self::MAX;

        if ($allowed) {
            $attempts[] = time();

            if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, implode("\n", $attempts)) === false || !fflush($handle)) {
                trigger_error('Throttle cannot write to data/cache/throttle', E_USER_WARNING);
                $allowed = false;
            }
        }

        $this->close($handle);

        if (random_int(1, self::GC_DIVISOR) === 1) {
            $this->collect();
        }

        return $allowed;
    }

    public function clear(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    private static function client(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }

        $binary = (string) inet_pton($ip);

        if (str_starts_with($binary, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($binary, 12));
        }

        return bin2hex(substr($binary, 0, 8));
    }

    /** @return resource|null */
    private function open(int $lock)
    {
        $dir = dirname($this->file);
        $handle = (is_dir($dir) || @mkdir($dir, 0700, true) || is_dir($dir)) ? @fopen($this->file, 'c+') : false;

        if ($handle === false || !flock($handle, $lock)) {
            if ($handle !== false) {
                fclose($handle);
            }

            trigger_error('Throttle cannot write to data/cache/throttle: sign-in and reset are blocked until it is writable', E_USER_WARNING);

            return null;
        }

        return $handle;
    }

    /** @param resource $handle */
    private function close($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    private function collect(): void
    {
        $since = time() - self::WINDOW;

        foreach (glob(dirname($this->file) . '/*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $since) {
                @unlink($file);
            }
        }
    }

    /**
     * @param resource $handle
     * @return list<int>
     */
    private function attempts($handle): array
    {
        $content = (string) stream_get_contents($handle, -1, 0);
        $since = time() - self::WINDOW;

        return array_values(array_filter(array_map('intval', explode("\n", $content)), fn (int $time): bool => $time > $since));
    }
}
