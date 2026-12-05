<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Admin\Controller;

use Yawasla\Auth\Auth;
use Yawasla\Controller\AbstractAdminController;
use Yawasla\Core\Modules;
use Yawasla\Form\Form;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\I18n\Translator;
use Yawasla\Model\User;

#[Route('/admin', auth: 'user')]
final class DashboardController extends AbstractAdminController
{
    private const DEFAULT_ORDER = ['Janaza/latest', 'Communication/subscribers', 'Article/latest', 'Admin/organizations'];

    #[Route('', name: 'admin')]
    public function index(): string
    {
        return $this->render('admin/index.twig', ['cards' => $this->cards()]);
    }

    #[Route('/dashboard', name: 'admin_dashboard_order', methods: ['POST'])]
    public function order(): string
    {
        $request = Request::getInstance();
        $user = Auth::getInstance()->user();

        header('Content-Type: application/json');

        if ($user === null || !Form::validToken($request->post())) {
            http_response_code(403);

            return json_encode(['saved' => false], JSON_THROW_ON_ERROR);
        }

        $known = array_column($this->cards(), 'id');
        $order = array_values(array_unique(array_filter(explode(',', $request->input('order') ?? ''), fn (string $name): bool => in_array($name, $known, true))));
        (new User())->savePreference($user['id'], 'dashboard', $order);

        return json_encode(['saved' => true], JSON_THROW_ON_ERROR);
    }

    /** @return list<array{id: string, module: string, name: string, title: string, core: bool, wide: bool}> */
    private function cards(): array
    {
        $locale = Translator::getInstance()->locale();
        $cards = [];

        foreach (Modules::getInstance()->enabled() as $module) {
            foreach (glob($module['dir'] . '/templates/' . $module['id'] . '/dashboard/*.twig') ?: [] as $file) {
                $name = basename($file, '.twig');

                if (preg_match(Modules::CARD, $name) !== 1 || is_link($file)) {
                    continue;
                }

                $id = $module['name'] . '/' . $name;
                $cards[$id] = [
                    'id' => $id,
                    'module' => $module['name'],
                    'name' => $name,
                    'title' => $module['title'][$locale] ?? $module['title']['en'] ?? $module['name'],
                    'core' => $module['core'],
                    'wide' => ($module['dashboard'][$name] ?? '') === 'wide',
                ];
            }
        }

        uasort($cards, fn (array $a, array $b): int => [$this->rank($a['id']), !$a['core'], mb_strtolower($a['title']), $a['name']] <=> [$this->rank($b['id']), !$b['core'], mb_strtolower($b['title']), $b['name']]);

        $saved = Auth::getInstance()->user()['preferences']['dashboard'] ?? [];
        $ordered = [];

        foreach (is_array($saved) ? $saved : [] as $id) {
            if (is_string($id) && isset($cards[$id])) {
                $ordered[$id] = $cards[$id];
            }
        }

        return array_values($ordered + $cards);
    }

    private function rank(string $id): int
    {
        $rank = array_search($id, self::DEFAULT_ORDER, true);

        return $rank === false ? count(self::DEFAULT_ORDER) : $rank;
    }
}
