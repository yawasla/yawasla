<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Admin\Dashboard;

use Yawasla\Auth\Auth;
use Yawasla\Model\Organization;

final class Organizations
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $model = new Organization();
        $main = $model->main();
        $secondaries = $main === null ? [] : array_values(array_filter(
            $model->secondaries((int) $main['id']),
            static fn (array $organization): bool => (bool) $organization['is_activated'],
        ));

        return [
            'main' => $main,
            'secondaries' => array_slice($secondaries, 0, 5),
            'count' => count($secondaries),
            'manage' => Auth::getInstance()->allows('admin'),
        ];
    }
}
