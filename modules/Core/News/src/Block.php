<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\News;

use Yawasla\Module\Core\News\Model\News;

final class Block
{
    private const LIMIT = 5;

    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return ['newsList' => (new News())->publishedPage(1, self::LIMIT)];
    }
}
