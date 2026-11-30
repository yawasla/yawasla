<?php

declare(strict_types=1);

namespace Yawasla\Database;

final class MySQLAdapter extends AbstractAdapter
{
    public function execute(string $sql): void
    {
        $this->strings = [];
        $this->pdo->exec($this->unmask($this->charset($this->mask($sql, true))));
    }

    protected function literal(string $quoted): string
    {
        if ($quoted[0] === "'") {
            return $quoted;
        }

        return "'" . preg_replace_callback('/\\\\.|""|\'/s', fn (array $m): string => match ($m[0]) {
            '""' => '"',
            "'" => "''",
            default => $m[0],
        }, substr($quoted, 1, -1)) . "'";
    }

    private function charset(string $masked): string
    {
        if (
            !preg_match('/^\s*CREATE\s+(?:TEMPORARY\s+)?TABLE\b/i', $masked)
            || preg_match('/\b(?:CHARSET|CHARACTER\s+SET|COLLATE|SELECT|LIKE)\b/i', $masked)
            || !preg_match('/\)[^()]*$/', $masked)
        ) {
            return $masked;
        }

        return rtrim($masked, "; \t\n\r") . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    }
}
