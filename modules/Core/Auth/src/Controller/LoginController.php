<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Auth\Controller;

use Yawasla\Auth\Auth;
use Yawasla\Auth\Password;
use Yawasla\Auth\Throttle;
use Yawasla\Controller\AbstractController;
use Yawasla\Core\System;
use Yawasla\Form\Form;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\Http\Router;
use Yawasla\Http\Session;
use Yawasla\I18n\Translator;
use Yawasla\Mail\AccountMail;
use Yawasla\Model\Token;
use Yawasla\Model\User;

final class LoginController extends AbstractController
{
    private const LOGIN_MINUTES = 5;

    private const RESET_MINUTES = 30;

    private const RESET_INTERVAL = 5;

    public const INVITE_MINUTES = 2880;

    public const EMAIL_MINUTES = 30;

    private const MIN_RESPONSE = 1.0;

    public function __construct()
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
    }

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(): string
    {
        if (Auth::getInstance()->user() !== null) {
            $router = Router::getInstance();

            return $this->redirect($router->basePath() . $router->localize('/admin'));
        }

        $throttle = new Throttle();

        if ($throttle->blocked()) {
            return $this->blocked('login');
        }

        $form = new Form([
            'email' => ['required' => true, 'max' => 255, 'type' => 'email'],
            'password' => ['required' => true, 'type' => 'password'],
        ]);

        if ($this->posted()) {
            if (!$throttle->hit()) {
                return $this->blocked('login');
            }

            if ($form->validate(Request::getInstance()->post())) {
                $start = microtime(true);
                $this->sendLoginLink($form->value('email'), $form->value('password'));
                $this->pad($start);

                return $this->message('Check your email', 'If the email and password are correct, a sign-in link has been sent. It is valid for %minutes% minutes.', self::LOGIN_MINUTES);
            }
        }

        return $this->render('auth/login.twig', ['form' => $form]);
    }

    #[Route('/login/confirm/{token}', name: 'login_confirm', methods: ['GET', 'POST'])]
    public function confirm(string $token): string
    {
        $tokens = new Token();

        if ($tokens->userId($token, 'login') === null) {
            return $this->invalidLink();
        }

        $form = new Form([]);

        if ($this->posted() && $form->validate(Request::getInstance()->post())) {
            $userId = $tokens->use($token, 'login');

            if ($userId === null || (new User())->findActive($userId) === null) {
                return $this->invalidLink();
            }

            Auth::getInstance()->login($userId);
            (new Throttle())->clear();

            if (Auth::getInstance()->allows('admin')) {
                foreach (System::tasks() as [$type, $message]) {
                    Session::getInstance()->flash($type, Translator::getInstance()->trans($message));
                }
            }

            $router = Router::getInstance();

            return $this->redirect($router->basePath() . $router->localize('/admin'), 303);
        }

        return $this->render('auth/confirm.twig', ['form' => $form, 'token' => $token]);
    }

    #[Route('/login/reset', name: 'login_reset', methods: ['GET', 'POST'])]
    public function reset(): string
    {
        $throttle = new Throttle();

        if ($throttle->blocked()) {
            return $this->blocked('login_reset');
        }

        $form = new Form(['email' => ['required' => true, 'max' => 255, 'type' => 'email']]);

        if ($this->posted()) {
            if (!$throttle->hit()) {
                return $this->blocked('login_reset');
            }

            if ($form->validate(Request::getInstance()->post())) {
                $start = microtime(true);
                $this->sendResetLink($form->value('email'));
                $this->pad($start);

                return $this->message('Check your email', 'If an account exists for this email, a link has been sent. It is valid for %minutes% minutes.', self::RESET_MINUTES);
            }
        }

        return $this->render('auth/reset.twig', ['form' => $form]);
    }

    #[Route('/login/reset/{token}', name: 'login_reset_token', methods: ['GET', 'POST'])]
    public function password(string $token): string
    {
        return $this->choosePassword($token, 'reset', 'login_reset_token', 'Your password has been changed. You can sign in.');
    }

    #[Route('/login/invite/{token}', name: 'login_invite', methods: ['GET', 'POST'])]
    public function invite(string $token): string
    {
        $throttle = new Throttle();

        if ($throttle->blocked() || ($this->posted() && !$throttle->hit())) {
            return $this->blocked('login_invite', ['token' => $token]);
        }

        return $this->choosePassword($token, 'invite', 'login_invite', 'Your password has been saved. You can sign in.');
    }

    #[Route('/login/email/{token}', name: 'login_email', methods: ['GET', 'POST'])]
    public function email(string $token): string
    {
        $tokens = new Token();
        $pending = $tokens->userId($token, 'email');

        if ($pending === null) {
            return $this->invalidLink();
        }

        $throttle = new Throttle();

        if ($throttle->blocked() || ($this->posted() && !$throttle->hit())) {
            return $this->blocked('login_email', ['token' => $token]);
        }

        $form = new Form(['password' => ['required' => true, 'type' => 'password']]);
        $users = new User();

        if ($this->posted() && $form->validate(Request::getInstance()->post())) {
            if (!$users->checkPassword($pending, $form->value('password'))) {
                $form->addError('password', Translator::getInstance()->trans('Incorrect password.'));

                return $this->render('auth/email.twig', ['form' => $form, 'token' => $token]);
            }

            $userId = $tokens->use($token, 'email');
            $user = $userId === null ? null : $users->findActive($userId);
            $emails = $user === null ? null : $users->confirmEmail($user['id']);

            if ($user === null || $emails === null) {
                return $this->invalidLink();
            }

            (new AccountMail())->emailChanged($user, $emails['old'], $emails['new']);
            Session::getInstance()->flash('success', Translator::getInstance()->trans('Your email address has been changed.'));

            return $this->redirect(Router::getInstance()->path('login'), 303);
        }

        return $this->render('auth/email.twig', ['form' => $form, 'token' => $token]);
    }

    #[Route('/logout', name: 'logout', methods: ['POST'], auth: 'user')]
    public function logout(): string
    {
        if (Form::validToken(Request::getInstance()->post())) {
            Auth::getInstance()->logout();
        }

        return $this->redirect(Router::getInstance()->path('login'), 303);
    }

    private function sendLoginLink(string $email, #[\SensitiveParameter] string $password): void
    {
        $users = new User();
        $hash = $users->passwordHash($email);

        if ($hash === null) {
            Password::verifyDummy($password);

            return;
        }

        if (!Password::verify($password, $hash)) {
            return;
        }

        $user = $users->findActiveByEmail($email);

        if ($user === null) {
            return;
        }

        $token = (new Token())->create($user['id'], 'login', self::LOGIN_MINUTES);

        (new AccountMail())->link($user, (string) $user['email'], 'Sign in to %site%', 'Open this link to sign in. It is valid for %minutes% minutes and works only once:', ['%minutes%' => self::LOGIN_MINUTES], 'login_confirm', $token, 'If you did not try to sign in, someone knows your password: change it.');
    }

    private function sendResetLink(string $email): void
    {
        $user = (new User())->findActiveByEmail($email);
        $tokens = new Token();

        if ($user === null || $tokens->recent($user['id'], 'reset', self::RESET_INTERVAL)) {
            return;
        }

        $token = $tokens->create($user['id'], 'reset', self::RESET_MINUTES);

        (new AccountMail())->link($user, (string) $user['email'], 'Reset your password on %site%', 'Open this link to choose a new password. It is valid for %minutes% minutes and works only once:', ['%minutes%' => self::RESET_MINUTES], 'login_reset_token', $token, 'If you did not ask for this email, ignore it.');
    }

    private function choosePassword(string $token, string $type, string $route, string $done): string
    {
        $tokens = new Token();

        if ($tokens->userId($token, $type) === null) {
            return $this->invalidLink();
        }

        $form = new Form([
            'password' => ['required' => true, 'type' => 'password'],
            'password_confirm' => ['required' => true, 'type' => 'password'],
        ]);

        if ($this->posted()) {
            $form->validate(Request::getInstance()->post());
            Password::checkForm($form);
        }

        if ($this->posted() && !$form->hasErrors()) {
            $userId = $tokens->use($token, $type);

            if ($userId === null || (new User())->findActive($userId) === null) {
                return $this->invalidLink();
            }

            (new User())->changePassword($userId, Password::hash($form->value('password')));
            $tokens->cancel($userId);
            Session::getInstance()->flash('success', Translator::getInstance()->trans($done));

            return $this->redirect(Router::getInstance()->path('login'), 303);
        }

        return $this->render('auth/password.twig', ['form' => $form, 'action' => Router::getInstance()->path($route, ['token' => $token]), 'invite' => $type === 'invite']);
    }

    private function pad(float $start): void
    {
        $wait = $start + self::MIN_RESPONSE + random_int(0, 250) / 1000 - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1000000));
        }
    }

    /** @param array<string, string> $params */
    private function blocked(string $route, array $params = []): string
    {
        if ($this->posted()) {
            return $this->redirect(Router::getInstance()->path($route, $params), 303);
        }

        return $this->message('Too many attempts', 'Please try again in an hour.');
    }

    private function invalidLink(): string
    {
        return $this->message('Invalid link', 'This link is invalid, expired or has already been used.');
    }

    private function message(string $title, string $text, int $minutes = 0): string
    {
        return $this->render('auth/message.twig', ['title' => $title, 'text' => $text, 'minutes' => $minutes]);
    }

    private function posted(): bool
    {
        return Request::getInstance()->isPost();
    }
}
