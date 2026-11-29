<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Article\Dashboard;

use Yawasla\Model\Publication;

final class Latest
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return ['articles' => (new Publication())->latest('article', 5)];
    }
}
