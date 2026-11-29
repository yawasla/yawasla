<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Communication\Dashboard;

use Yawasla\Module\Core\Communication\Model\Subscription;

final class Subscribers
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return ['counts' => (new Subscription())->counts()];
    }
}
