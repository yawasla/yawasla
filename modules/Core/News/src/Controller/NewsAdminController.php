<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\News\Controller;

use Yawasla\Auth\Auth;
use Yawasla\Controller\AbstractAdminController;
use Yawasla\Form\Form;
use Yawasla\Http\ForbiddenException;
use Yawasla\Http\NotFoundException;
use Yawasla\Http\PublicationUrl;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\Http\Router;
use Yawasla\Http\Session;
use Yawasla\I18n\Translator;
use Yawasla\Model\Organization;
use Yawasla\Model\Setting;
use Yawasla\Module\Core\Media\Model\Media;
use Yawasla\Module\Core\Media\Upload;
use Yawasla\Module\Core\News\Model\News;

#[Route('/admin/news', auth: 'user')]
final class NewsAdminController extends AbstractAdminController
{
    private const PER_PAGE = 50;

    #[Route('', name: 'admin_news', methods: ['GET'])]
    public function index(): string
    {
        $model = new News();
        $organizationIds = Auth::getInstance()->organizationIds();
        $page = Request::getInstance()->param('page') ?? '1';
        $page = preg_match('/^[1-9]\d{0,8}$/D', $page) ? (int) $page : 0;
        $pages = max(1, (int) ceil($model->count($organizationIds) / self::PER_PAGE));

        if ($page < 1 || $page > $pages) {
            throw new NotFoundException();
        }

        return $this->render('news/admin/index.twig', [
            'newsList' => array_map(
                fn (array $news): array => $news + ['editable' => $this->canEdit($news)],
                $model->page($page, self::PER_PAGE, $organizationIds),
            ),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/new', name: 'admin_news_new', methods: ['GET', 'POST'])]
    public function new(): string
    {
        $organizations = $this->organizations(null);
        $form = new Form(News::FIELDS, ['organization_id' => (string) ($organizations[0]['id'] ?? '')]);

        if (Request::getInstance()->isPost() && $this->validate($form, $organizations, null)) {
            $published = Request::getInstance()->input('intent') === 'publish';
            $id = (new News())->create(
                (int) Auth::getInstance()->user()['id'],
                $form->value('name'),
                $form->value('content'),
                $this->organizationId($form),
                $this->mediaId($form),
                $published,
            );

            return $published ? $this->done('News published.') : $this->done('Draft saved.', $id);
        }

        return $this->formPage($form, $organizations, null);
    }

    #[Route('/preview', name: 'admin_news_preview_new', methods: ['POST'])]
    public function previewNew(): string
    {
        return $this->previewForm(null);
    }

    #[Route('/{id}/preview', name: 'admin_news_preview', methods: ['GET', 'POST'])]
    public function preview(int $id): string
    {
        $model = new News();

        return Request::getInstance()->isPost()
            ? $this->previewForm($this->editable($model, $id))
            : $this->previewPage($this->visible($model, $id));
    }

    #[Route('/{id}', name: 'admin_news_edit', methods: ['GET', 'POST'])]
    public function edit(int $id): string
    {
        $model = new News();
        $news = $this->editable($model, $id);
        $organizations = $this->organizations($news);
        $form = $this->form($news);

        if (Request::getInstance()->isPost() && $this->validate($form, $organizations, $news)) {
            $published = match (Request::getInstance()->input('intent')) {
                'publish' => true,
                'unpublish' => false,
                default => $news['is_published'],
            };
            $model->update($news, $form->value('name'), $form->value('content'), $this->organizationId($form), $this->mediaId($form), $published);

            return $this->done(match (true) {
                $published === $news['is_published'] => $published ? 'News saved.' : 'Draft saved.',
                $published => 'News published.',
                default => 'News unpublished.',
            }, $published || $news['is_published'] ? null : $id);
        }

        return $this->formPage($form, $organizations, $news);
    }

    #[Route('/{id}/delete', name: 'admin_news_delete', methods: ['POST'])]
    public function delete(int $id): string
    {
        $model = new News();
        $news = $this->editable($model, $id);

        if (!Form::validToken(Request::getInstance()->post())) {
            return $this->redirect(Router::getInstance()->path('admin_news_edit', ['id' => $id]), 303);
        }

        $model->delete($id, $news['publication_id']);

        return $this->done('News deleted.');
    }

    /** @param array<string, mixed> $news */
    private function form(array $news): Form
    {
        return new Form(News::FIELDS, [
            'name' => $news['name'],
            'content' => $news['content'],
            'organization_id' => (string) $news['organization_id'],
            'media_id' => (string) $news['media_id'],
        ]);
    }

    /** @param array<string, mixed>|null $news */
    private function previewForm(?array $news): string
    {
        $organizations = $this->organizations($news);
        $form = $news === null ? new Form(News::FIELDS) : $this->form($news);

        if (!$this->validate($form, $organizations, $news)) {
            return $this->formPage($form, $organizations, $news);
        }

        $mediaId = $this->mediaId($form);
        $media = $mediaId === null ? null : (new Media())->find($mediaId);

        return $this->previewPage([
            'name' => $form->value('name'),
            'content' => $form->value('content'),
            'organization' => (new Organization())->find($this->organizationId($form))['name'] ?? '',
            'published_at' => $news['published_at'] ?? null,
            'image' => $media !== null && $media['is_published'] ? ['slug' => $media['slug'], 'alt' => $media['alt']] : null,
        ]);
    }

    /** @param array<string, mixed> $news */
    private function previewPage(array $news): string
    {
        $news['published_at'] ??= date('Y-m-d H:i:s');

        return $this->render('news/admin/preview.twig', ['news' => $news, 'siteName' => (new Setting())->get('site_name')]);
    }

    /**
     * @param list<array<string, mixed>> $organizations
     * @param array<string, mixed>|null $news
     */
    private function formPage(Form $form, array $organizations, ?array $news): string
    {
        $mediaId = $this->mediaId($form);

        return $this->render('news/admin/edit.twig', [
            'form' => $form,
            'news' => $news,
            'organizations' => $organizations,
            'media' => $mediaId === null || $form->error('media_id') !== '' ? null : (new Media())->find($mediaId),
            'url' => $news === null ? '' : PublicationUrl::absolute($news['url']),
            'limit' => Upload::size(Upload::limit()),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $organizations
     * @param array<string, mixed>|null $news
     */
    private function validate(Form $form, array $organizations, ?array $news): bool
    {
        $post = Request::getInstance()->post();

        if (is_string($post['content'] ?? null)) {
            $post['content'] = str_replace(["\r\n", "\r"], "\n", $post['content']);
        }

        $form->validate($post);
        $translator = Translator::getInstance();

        if (Auth::getInstance()->allows('admin') && !in_array($form->value('organization_id'), array_map(fn (array $organization): string => (string) $organization['id'], $organizations), true)) {
            $form->addError('organization_id', $translator->trans('Choose an organization.'));
        }

        if ($form->value('media_id') !== '') {
            $mediaId = $this->mediaId($form);
            $media = $mediaId === null ? null : (new Media())->find($mediaId);

            if ($media === null || $media['kind'] !== 'image' || (!$media['is_published'] && $mediaId !== ($news['media_id'] ?? null))) {
                $form->addError('media_id', $translator->trans('This image is no longer available. Choose another one.'));
            }
        }

        return !$form->hasErrors();
    }

    private function organizationId(Form $form): int
    {
        $auth = Auth::getInstance();

        return $auth->allows('admin') ? (int) $form->value('organization_id') : $auth->user()['organization_id'];
    }

    private function mediaId(Form $form): ?int
    {
        return preg_match('/^[1-9]\d{0,8}$/D', $form->value('media_id')) ? (int) $form->value('media_id') : null;
    }

    /**
     * @param array<string, mixed>|null $news
     * @return list<array<string, mixed>>
     */
    private function organizations(?array $news): array
    {
        if (!Auth::getInstance()->allows('admin')) {
            return [];
        }

        $model = new Organization();
        $main = $model->main() ?? throw new \LogicException('Missing main organization');

        return array_values(array_filter(
            [$main, ...$model->secondaries($main['id'])],
            fn (array $organization): bool => $organization['is_activated'] || $organization['id'] === ($news['organization_id'] ?? null),
        ));
    }

    /** @param array<string, mixed> $news */
    private function canEdit(array $news): bool
    {
        $auth = Auth::getInstance();

        return $auth->allows('admin') || $news['user_id'] === (int) ($auth->user()['id'] ?? 0);
    }

    /** @return array<string, mixed> */
    private function visible(News $model, int $id): array
    {
        $news = $model->find($id);

        if ($news === null || !in_array($news['organization_id'], Auth::getInstance()->organizationIds(), true)) {
            throw new NotFoundException();
        }

        return $news;
    }

    /** @return array<string, mixed> */
    private function editable(News $model, int $id): array
    {
        $news = $this->visible($model, $id);

        if (!$this->canEdit($news)) {
            throw new ForbiddenException();
        }

        return $news;
    }

    private function done(string $message, ?int $editId = null): string
    {
        Session::getInstance()->flash('success', Translator::getInstance()->trans($message));

        $router = Router::getInstance();

        return $this->redirect($editId === null ? $router->path('admin_news') : $router->path('admin_news_edit', ['id' => $editId]), 303);
    }
}
