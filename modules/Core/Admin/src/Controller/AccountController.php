<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Admin\Controller;

use Yawasla\Auth\Auth;
use Yawasla\Auth\Password;
use Yawasla\Auth\Throttle;
use Yawasla\Controller\AbstractAdminController;
use Yawasla\Form\Form;
use Yawasla\Http\NotFoundException;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\Http\Router;
use Yawasla\Http\Session;
use Yawasla\I18n\Translator;
use Yawasla\Mail\AccountMail;
use Yawasla\Model\Organization;
use Yawasla\Model\Token;
use Yawasla\Model\User;
use Yawasla\Module\Core\Auth\Controller\LoginController;

#[Route('/admin/account', auth: 'user')]
final class AccountController extends AbstractAdminController
{
    #[Route('', name: 'admin_account', methods: ['GET', 'POST'])]
    public function index(): string
    {
        $request = Request::getInstance();
        $users = new User();
        $user = $users->details((int) (Auth::getInstance()->user()['id'] ?? 0)) ?? throw new NotFoundException();
        $profile = new Form(User::PROFILE, $user);
        $email = new Form([
            'email' => ['required' => true, 'max' => 255, 'type' => 'email'],
        ]);
        $password = new Form([
            'current_password' => ['required' => true, 'type' => 'password'],
            'password' => ['required' => true, 'type' => 'password'],
            'password_confirm' => ['required' => true, 'type' => 'password'],
        ]);
        $section = $request->input('section');

        if ($request->isPost() && in_array($section, ['email', 'password'], true)) {
            $done = $section === 'email' ? $this->requestEmail($email, $user) : $this->changePassword($password, $user);

            if ($done !== null) {
                return $done;
            }
        } elseif ($request->isPost() && $profile->validate($request->post())) {
            $values = [];

            foreach (array_keys(User::PROFILE) as $name) {
                $values[$name] = $profile->value($name);
            }

            $users->updateProfile($user['id'], $values);

            return $this->done('success', Translator::getInstance()->trans('Your account has been saved.'));
        }

        return $this->render('admin/account/index.twig', [
            'user' => $user,
            'profile' => $profile,
            'email' => $email,
            'password' => $password,
            'organization' => (new Organization())->find($user['organization_id']),
        ]);
    }

    /** @param array<string, mixed> $user */
    private function requestEmail(Form $form, array $user): ?string
    {
        $translator = Translator::getInstance();
        $throttle = new Throttle();

        if ($throttle->blocked() || !$throttle->hit()) {
            return $this->done('danger', $translator->trans('Too many attempts. Please try again in an hour.'));
        }

        $users = new User();

        if (!$form->validate(Request::getInstance()->post())) {
            return null;
        }

        $email = $form->value('email');

        if ($email === $user['email']) {
            $form->addError('email', $translator->trans('This is already your email address.'));
        } elseif ($users->emailTaken($email)) {
            $form->addError('email', $translator->trans('This email address is already used by another active account.'));
        }

        if ($form->hasErrors()) {
            return null;
        }

        $users->requestEmail($user['id'], $email);
        $tokens = new Token();
        $tokens->cancel($user['id'], 'email');
        $token = $tokens->create($user['id'], 'email', LoginController::EMAIL_MINUTES);
        $sent = (new AccountMail())->link($user, $email, 'Confirm your new email address on %site%', 'Open this link to confirm your new email address. It is valid for %minutes% minutes and works only once:', ['%minutes%' => LoginController::EMAIL_MINUTES], 'login_email', $token, 'If you did not ask for this change, ignore this email.');

        if (!$sent) {
            return $this->done('danger', $translator->trans('The email could not be sent. Details are in data/logs/php.log.'));
        }

        return $this->done('info', $translator->trans('A confirmation link has been sent to %email%. It is valid for %minutes% minutes.', ['%email%' => $email, '%minutes%' => LoginController::EMAIL_MINUTES]));
    }

    /** @param array<string, mixed> $user */
    private function changePassword(Form $form, array $user): ?string
    {
        $translator = Translator::getInstance();
        $throttle = new Throttle();

        if ($throttle->blocked() || !$throttle->hit()) {
            return $this->done('danger', $translator->trans('Too many attempts. Please try again in an hour.'));
        }

        $form->validate(Request::getInstance()->post());

        if ($form->error(Form::GLOBAL_ERROR) !== '') {
            return null;
        }

        $users = new User();

        if (!$users->checkPassword($user['id'], $form->value('current_password'))) {
            $form->addError('current_password', $translator->trans('Incorrect password.'));
        }

        Password::checkForm($form);

        if ($form->hasErrors()) {
            return null;
        }

        $users->changePassword($user['id'], Password::hash($form->value('password')));
        (new Token())->cancel($user['id']);
        Auth::getInstance()->refresh();

        return $this->done('success', $translator->trans('Your password has been changed.'));
    }

    private function done(string $type, string $message): string
    {
        Session::getInstance()->flash($type, $message);

        return $this->redirect(Router::getInstance()->path('admin_account'), 303);
    }
}
