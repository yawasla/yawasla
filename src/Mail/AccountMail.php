<?php

declare(strict_types=1);

namespace Yawasla\Mail;

use Yawasla\Http\Router;
use Yawasla\I18n\Translator;
use Yawasla\Model\Setting;

final class AccountMail
{
    /**
     * @param array<string, mixed> $user
     * @param array<string, string|int> $params
     */
    public function link(array $user, string $to, string $subject, string $text, array $params, string $route, string $token, string $warning): bool
    {
        $translator = Translator::getInstance();
        $router = Router::getInstance();
        $url = $this->siteUrl() . substr($router->path($route, ['token' => $token]), strlen($router->basePath()));

        return $this->send($user, $to, $subject, $translator->trans($text, $params + ['%site%' => $this->site()]) . "\n" . $url . "\n\n" . $translator->trans($warning));
    }

    /** @param array<string, mixed> $user */
    public function emailChanged(array $user, string $oldEmail, string $newEmail): bool
    {
        $translator = Translator::getInstance();

        return $this->send($user, $oldEmail, 'Your email address has changed on %site%', $translator->trans('The email address of your account is now %email%.', ['%email%' => $newEmail]) . "\n\n" . $translator->trans('If you did not ask for this change, contact the administrator of the site.'));
    }

    /** @param array<string, mixed> $user */
    private function send(array $user, string $to, string $subject, string $text): bool
    {
        $translator = Translator::getInstance();
        $site = $this->site();
        $body = $translator->trans('Hello %name%,', ['%name%' => (string) $user['first_name']]) . "\n\n" . $text . "\n\n" . $site . "\n";

        return (new Mailer())->send($to, $translator->trans($subject, ['%site%' => $site]), $body);
    }

    private function site(): string
    {
        return (new Setting())->get('site_name');
    }

    private function siteUrl(): string
    {
        return rtrim((new Setting())->get('site_url'), '/');
    }
}
