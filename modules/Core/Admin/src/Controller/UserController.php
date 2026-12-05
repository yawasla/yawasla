<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Admin\Controller;

use Yawasla\Auth\Auth;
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

#[Route('/admin/users', auth: 'admin')]
final class UserController extends AbstractAdminController
{
    private const FIELDS = User::PROFILE + [
        'email' => ['required' => true, 'max' => 255, 'type' => 'email'],
        'role' => ['required' => true],
        'organization_id' => [],
    ];

    #[Route('', name: 'admin_users')]
    public function index(): string
    {
        return $this->render('admin/users/index.twig', [
            'users' => (new User())->all(),
            'organizations' => array_column($this->organizations(), 'name', 'id'),
        ]);
    }

    #[Route('/new', name: 'admin_users_new', methods: ['GET', 'POST'])]
    public function create(): string
    {
        $main = (new Organization())->main() ?? throw new NotFoundException();
        $form = new Form(self::FIELDS, ['role' => 'user', 'organization_id' => (string) $main['id']]);

        if (Request::getInstance()->isPost()) {
            $saved = $this->validate($form, null);

            if ($saved !== null) {
                $users = new User();
                $id = $users->create($saved['values'], $saved['organization_id'], $saved['roles']);
                $this->sendInvite((array) $users->details($id));

                return $this->done('Account created: an invitation has been sent to %email%.', ['%email%' => $saved['values']['email']]);
            }
        }

        return $this->render('admin/users/edit.twig', ['form' => $form, 'user' => null, 'organizations' => $this->organizations()]);
    }

    #[Route('/{id}', name: 'admin_users_edit', methods: ['GET', 'POST'])]
    public function edit(int $id): string
    {
        $users = new User();
        $user = $users->details($id) ?? throw new NotFoundException();
        $form = new Form(self::FIELDS, $user + ['role' => $this->role($user), 'organization_id' => (string) $user['organization_id']]);

        if (Request::getInstance()->isPost()) {
            $saved = $this->validate($form, $user);

            if ($saved !== null) {
                $users->update($id, $saved['values'], $saved['roles']);

                if ($saved['values']['email'] !== $user['email']) {
                    (new AccountMail())->emailChanged($user, (string) $user['email'], $saved['values']['email']);
                }

                return $this->done('Account saved.');
            }
        }

        return $this->render('admin/users/edit.twig', ['form' => $form, 'user' => $user, 'organizations' => $this->organizations()]);
    }

    #[Route('/{id}/status', name: 'admin_users_status', methods: ['POST'])]
    public function status(int $id): string
    {
        $users = new User();
        $user = $users->details($id) ?? throw new NotFoundException();

        if (Form::validToken(Request::getInstance()->post())) {
            $params = ['%name%' => $user['first_name'] . ' ' . $user['last_name']];

            if ($user['is_activated']) {
                $refused = $this->deactivationRefusal($user);

                if ($refused !== null) {
                    return $this->done($refused, [], 'danger');
                }

                $users->setActivated($id, false);
                (new Token())->cancel($id);

                return $this->done('%name% deactivated.', $params);
            }

            if ($users->emailTaken((string) $user['email'], $id)) {
                return $this->done('%email% is already used by another active account.', ['%email%' => $user['email']], 'danger');
            }

            $users->setActivated($id, true);

            return $this->done('%name% reactivated.', $params);
        }

        return $this->redirect(Router::getInstance()->path('admin_users'), 303);
    }

    #[Route('/{id}/invite', name: 'admin_users_invite', methods: ['POST'])]
    public function invite(int $id): string
    {
        $user = (new User())->details($id) ?? throw new NotFoundException();

        if (Form::validToken(Request::getInstance()->post()) && $user['is_activated'] && $user['connected_at'] === null) {
            $this->sendInvite($user);

            return $this->done('Invitation sent to %email%.', ['%email%' => $user['email']]);
        }

        return $this->redirect(Router::getInstance()->path('admin_users'), 303);
    }

    /**
     * @param array<string, mixed>|null $user
     * @return array{values: array<string, string>, roles: list<string>, organization_id: int}|null
     */
    private function validate(Form $form, ?array $user): ?array
    {
        $translator = Translator::getInstance();
        $valid = $form->validate(Request::getInstance()->post());
        $role = $form->value('role');
        $mainId = (int) ((new Organization())->main()['id'] ?? 0);

        if (!in_array($role, User::ROLES, true)) {
            $form->addError('role', $translator->trans('Invalid choice.'));

            return null;
        }

        if ($user !== null) {
            $organizationId = $user['organization_id'];
        } elseif ($role === 'admin') {
            $organizationId = $mainId;
        } else {
            $organizationId = (int) $form->value('organization_id');

            if (!in_array($organizationId, (new Organization())->ids(), true)) {
                $form->addError('organization_id', $translator->trans('Invalid choice.'));

                return null;
            }
        }

        if ($role === 'admin' && $organizationId !== $mainId) {
            $form->addError('role', $translator->trans('Only accounts of the main organization can be admins.'));

            return null;
        }

        if ($user !== null) {
            $refused = $this->roleRefusal($user, $role);

            if ($refused !== null) {
                $form->addError('role', $translator->trans($refused));

                return null;
            }
        }

        if ($form->error('email') === '' && (new User())->emailTaken($form->value('email'), $user['id'] ?? null)) {
            $form->addError('email', $translator->trans('This email address is already used by another active account.'));

            return null;
        }

        if (!$valid) {
            return null;
        }

        $values = ['email' => $form->value('email')];

        foreach (array_keys(User::PROFILE) as $name) {
            $values[$name] = $form->value($name);
        }

        return ['values' => $values, 'roles' => $role === 'admin' ? ['admin'] : [], 'organization_id' => $organizationId];
    }

    /** @param array<string, mixed> $user */
    private function deactivationRefusal(array $user): ?string
    {
        if ($this->isSelf($user)) {
            return 'You cannot deactivate your own account.';
        }

        return $this->lastAdmin($user) ? 'At least one active admin is needed.' : null;
    }

    /** @param array<string, mixed> $user */
    private function roleRefusal(array $user, string $role): ?string
    {
        if ($role === 'admin' || $this->role($user) !== 'admin') {
            return null;
        }

        if ($this->isSelf($user)) {
            return 'You cannot remove your own admin role.';
        }

        return $this->lastAdmin($user) ? 'At least one active admin is needed.' : null;
    }

    /** @param array<string, mixed> $user */
    private function isSelf(array $user): bool
    {
        return $user['id'] === (Auth::getInstance()->user()['id'] ?? null);
    }

    /** @param array<string, mixed> $user */
    private function lastAdmin(array $user): bool
    {
        return $user['is_activated'] && (new User())->activeAdminIds() === [$user['id']];
    }

    /** @param array<string, mixed> $user */
    private function sendInvite(array $user): void
    {
        $tokens = new Token();
        $tokens->cancel($user['id'], 'invite');
        $token = $tokens->create($user['id'], 'invite', LoginController::INVITE_MINUTES);

        $sent = (new AccountMail())->link($user, (string) $user['email'], 'Your account on %site%', 'An account has been created for you on %site%. Open this link to choose your password. It is valid for %hours% hours and works only once:', ['%hours%' => intdiv(LoginController::INVITE_MINUTES, 60)], 'login_invite', $token, 'If you were not expecting this email, ignore it.');

        if (!$sent) {
            Session::getInstance()->flash('warning', Translator::getInstance()->trans('The invitation could not be sent. Details are in data/logs/php.log.'));
        }
    }

    /** @param array<string, mixed> $user */
    private function role(array $user): string
    {
        return in_array('admin', $user['roles'], true) ? 'admin' : 'user';
    }

    /** @return list<array<string, mixed>> */
    private function organizations(): array
    {
        $model = new Organization();
        $main = $model->main();

        return $main === null ? [] : [$main, ...$model->secondaries($main['id'])];
    }

    /** @param array<string, string|int> $params */
    private function done(string $message, array $params = [], string $type = 'success'): string
    {
        Session::getInstance()->flash($type, Translator::getInstance()->trans($message, $params));

        return $this->redirect(Router::getInstance()->path('admin_users'), 303);
    }
}
