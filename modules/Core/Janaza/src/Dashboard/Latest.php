<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Janaza\Dashboard;

use Yawasla\Module\Core\Janaza\Model\Janaza;

final class Latest
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return ['janazas' => (new Janaza())->latest(5)];
    }
}
