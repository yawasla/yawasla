<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Communication\Model;

use Medoo\Medoo;
use Yawasla\Database\Connection;

final class Subscription
{
    /** @return array{push: int, email: int, news: int, janaza: int, digest: int} */
    public function counts(): array
    {
        $db = $this->db();
        $active = ['is_activated' => 1];

        return [
            'push' => (int) $db->count('push_subscription', $active),
            'email' => (int) $db->count('email_subscription', $active),
            'news' => (int) $db->count('email_subscription', $active + ['news_subscribed' => 1]),
            'janaza' => (int) $db->count('email_subscription', $active + ['janaza_subscribed' => 1]),
            'digest' => (int) $db->count('email_subscription', $active + ['digest_subscribed' => 1]),
        ];
    }

    private function db(): Medoo
    {
        return Connection::getInstance()->medoo();
    }
}
