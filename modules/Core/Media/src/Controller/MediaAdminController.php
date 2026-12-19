<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media\Controller;

use Yawasla\Auth\Auth;
use Yawasla\Controller\AbstractAdminController;
use Yawasla\Form\Form;
use Yawasla\Http\ForbiddenException;
use Yawasla\Http\NotFoundException;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\Http\Router;
use Yawasla\Http\Session;
use Yawasla\I18n\Translator;
use Yawasla\Model\Setting;
use Yawasla\Module\Core\Media\FileResponse;
use Yawasla\Module\Core\Media\Model\Media;
use Yawasla\Module\Core\Media\Storage;
use Yawasla\Module\Core\Media\Upload;

#[Route('/admin/media', auth: 'user')]
final class MediaAdminController extends AbstractAdminController
{
    private const PER_PAGE = 50;

    private const PICKER_PER_PAGE = 24;

    private const SEARCH_MAX = 100;

    private const ALT = ['alt' => ['max' => 255]];

    #[Route('', name: 'admin_media', methods: ['GET', 'POST'])]
    public function index(): string
    {
        $model = new Media();
        $request = Request::getInstance();
        $form = new Form([]);

        if ($request->isPost()) {
            $upload = $this->upload($form);

            if ($upload !== null) {
                $name = $this->add($model, $upload)['name'];

                return $this->done('%name% added.', ['%name%' => $name], Router::getInstance()->path('admin_media'));
            }
        }

        $search = $this->search($request->param('q') ?? '');
        $page = $request->param('page') ?? '1';
        $page = preg_match('/^[1-9]\d{0,8}$/D', $page) ? (int) $page : 0;
        $total = $model->count($search);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        if ($page < 1 || $page > $pages) {
            throw new NotFoundException();
        }

        return $this->render('media/admin/index.twig', [
            'form' => $form,
            'medias' => $model->page($page, self::PER_PAGE, $search),
            'search' => $search,
            'total' => $total,
            'searchMax' => self::SEARCH_MAX,
            'page' => $page,
            'pages' => $pages,
            'limit' => Upload::size(Upload::limit()),
        ]);
    }

    #[Route('/picker', name: 'admin_media_picker', methods: ['GET'])]
    public function picker(): string
    {
        $model = new Media();
        $request = Request::getInstance();
        $search = $this->search($request->param('q') ?? '');
        $total = $model->count($search, 'image');
        $pages = max(1, (int) ceil($total / self::PICKER_PER_PAGE));
        $page = $request->param('page') ?? '1';
        $page = preg_match('/^[1-9]\d{0,8}$/D', $page) ? min((int) $page, $pages) : 1;

        return $this->json([
            'items' => array_map($this->pickerItem(...), $model->page($page, self::PICKER_PER_PAGE, $search, 'image')),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/picker', name: 'admin_media_picker_upload', methods: ['POST'])]
    public function pickerUpload(): string
    {
        $form = new Form([]);
        $upload = $this->upload($form, true);

        if ($upload === null) {
            http_response_code(422);

            return $this->json(['error' => $form->error('file') ?: $form->error(Form::GLOBAL_ERROR)]);
        }

        return $this->json(['item' => $this->pickerItem($this->add(new Media(), $upload))]);
    }

    #[Route('/{id}', name: 'admin_media_show', methods: ['GET'])]
    public function show(int $id): string
    {
        return $this->showPage($id, new Form([]));
    }

    #[Route('/{id}/alt', name: 'admin_media_alt', methods: ['POST'])]
    public function alt(int $id): string
    {
        $model = new Media();
        $media = $this->editable($model, $id);

        if ($media['kind'] !== 'image') {
            throw new NotFoundException();
        }

        $altForm = new Form(self::ALT);

        if (!$altForm->validate(Request::getInstance()->post())) {
            return $this->showPage($id, new Form([]), $altForm);
        }

        $model->updateAlt($id, $altForm->value('alt'));

        return $this->done('Alternative text saved.', [], Router::getInstance()->path('admin_media_show', ['id' => $id]));
    }

    #[Route('/{id}/replace', name: 'admin_media_replace', methods: ['POST'])]
    public function replace(int $id): string
    {
        $model = new Media();
        $media = $this->editable($model, $id);
        $form = new Form([]);
        $upload = $this->upload($form);

        if ($upload === null) {
            return $this->showPage($id, $form);
        }

        $file = Request::getInstance()->file('file') ?? throw new \LogicException('Missing file');
        $stored = $upload->store();

        try {
            $model->replaceFile($id, $this->filename($file['name']), $stored);
        } catch (\Throwable $e) {
            Storage::remove($stored['path']);

            throw $e;
        }

        Storage::remove($media['path']);

        return $this->done('File replaced.', [], Router::getInstance()->path('admin_media_show', ['id' => $id]));
    }

    #[Route('/{id}/status', name: 'admin_media_status', methods: ['POST'])]
    public function status(int $id): string
    {
        $model = new Media();
        $media = $this->editable($model, $id);
        $back = Router::getInstance()->path('admin_media_show', ['id' => $id]);

        if (!Form::validToken(Request::getInstance()->post())) {
            return $this->redirect($back, 303);
        }

        if (!$media['is_published']) {
            $model->setPublished($media['publication_id'], true);

            return $this->done('%name% published.', ['%name%' => $media['name']], $back);
        }

        $model->setPublished($media['publication_id'], false);
        $model->movePath($id, Storage::rename($media['path']));

        return $this->done('%name% unpublished.', ['%name%' => $media['name']], $back);
    }

    #[Route('/{id}/delete', name: 'admin_media_delete', methods: ['POST'])]
    public function delete(int $id): string
    {
        $model = new Media();
        $media = $this->editable($model, $id);

        if (!Form::validToken(Request::getInstance()->post())) {
            return $this->redirect(Router::getInstance()->path('admin_media_show', ['id' => $id]), 303);
        }

        $model->delete($id, $media['publication_id']);
        Storage::remove($media['path']);

        return $this->done('%name% deleted.', ['%name%' => $media['name']], Router::getInstance()->path('admin_media'));
    }

    #[Route('/{id}/file', name: 'admin_media_file', methods: ['GET'])]
    public function file(int $id): string
    {
        Session::close();
        $media = (new Media())->find($id) ?? throw new NotFoundException();

        return FileResponse::send(Storage::absolute($media['path']), $media['mime'], null);
    }

    #[Route('/{id}/preset/{preset}', name: 'admin_media_preset', methods: ['GET'])]
    public function preset(int $id, string $preset): string
    {
        Session::close();

        if (!isset(Storage::PRESETS[$preset])) {
            throw new NotFoundException();
        }

        $media = (new Media())->find($id) ?? throw new NotFoundException();

        if ($media['kind'] !== 'image') {
            throw new NotFoundException();
        }

        return FileResponse::send(Storage::absolute($media['path'], $preset), Storage::PRESETS[$preset]['format'] === 'jpeg' ? 'image/jpeg' : $media['mime'], null);
    }

    private function showPage(int $id, Form $form, ?Form $altForm = null): string
    {
        $model = new Media();
        $media = $model->find($id) ?? throw new NotFoundException();

        return $this->render('media/admin/show.twig', [
            'media' => $media,
            'editable' => $this->canEdit($media),
            'form' => $form,
            'altForm' => $altForm ?? new Form(self::ALT, $media),
            'usage' => $model->usage($id),
            'url' => rtrim((new Setting())->get('site_url'), '/') . '/media/' . rawurlencode($media['slug']),
            'size' => Upload::size($media['size']),
            'limit' => Upload::size(Upload::limit()),
        ]);
    }

    /** @param array<string, mixed> $media */
    private function canEdit(array $media): bool
    {
        $auth = Auth::getInstance();

        return $auth->allows('admin') || $media['user_id'] === (int) ($auth->user()['id'] ?? 0);
    }

    /** @return array<string, mixed> */
    private function editable(Media $model, int $id): array
    {
        $media = $model->find($id) ?? throw new NotFoundException();

        if (!$this->canEdit($media)) {
            throw new ForbiddenException();
        }

        return $media;
    }

    private function search(string $search): string
    {
        $search = trim($search);

        return mb_check_encoding($search, 'UTF-8') ? mb_substr($search, 0, self::SEARCH_MAX) : '';
    }

    /** @return array{id: int, name: string} */
    private function add(Media $model, Upload $upload): array
    {
        $file = Request::getInstance()->file('file') ?? throw new \LogicException('Missing file');
        $filename = $this->filename($file['name']);
        $name = $this->defaultName($filename);
        $stored = $upload->store();

        try {
            $id = $model->create((int) Auth::getInstance()->user()['id'], $name, $this->slug($model, $name), $filename, $stored);
        } catch (\Throwable $e) {
            Storage::remove($stored['path']);

            throw $e;
        }

        return ['id' => $id, 'name' => $name];
    }

    /**
     * @param array<string, mixed> $media
     * @return array{id: int, name: string, thumb: string}
     */
    private function pickerItem(array $media): array
    {
        return [
            'id' => $media['id'],
            'name' => $media['name'],
            'thumb' => Router::getInstance()->path('admin_media_preset', ['id' => $media['id'], 'preset' => 'thumb']),
        ];
    }

    /** @param array<string, mixed> $data */
    private function json(array $data): string
    {
        header('Content-Type: application/json');

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    private function upload(Form $form, bool $imageOnly = false): ?Upload
    {
        $request = Request::getInstance();

        if ($request->postTooLarge()) {
            $form->addError('file', Upload::tooLarge());

            return null;
        }

        $valid = $form->validate($request->post());

        if ($form->error(Form::GLOBAL_ERROR) !== '') {
            return null;
        }

        $file = $request->file('file');
        $upload = $file === null ? null : new Upload($file);
        $error = $upload === null ? Translator::getInstance()->trans('Choose a file.') : $upload->check();

        if ($error === null && $imageOnly && !$upload?->isImage()) {
            $error = Translator::getInstance()->trans('Choose an image: JPEG, PNG or WebP.');
        }

        if ($error !== null) {
            $form->addError('file', $error);

            return null;
        }

        return $valid ? $upload : null;
    }

    private function filename(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = substr($name, (int) strrpos('/' . $name, '/'));
        $name = mb_check_encoding($name, 'UTF-8') ? (string) preg_replace('/[\x00-\x1f\x7f]/u', '', $name) : '';
        $name = trim(mb_substr($name, 0, 255));

        return $name === '' ? 'file' : $name;
    }

    private function defaultName(string $filename): string
    {
        $name = trim(pathinfo($filename, PATHINFO_FILENAME));

        return $name === '' ? $filename : $name;
    }

    private function slug(Media $model, string $name): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : '';
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        $base = substr($base, 0, 200);
        $base = rtrim($base, '-') ?: 'media';
        $slug = $base;

        for ($i = 2; $model->slugTaken($slug); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    /** @param array<string, string> $params */
    private function done(string $message, array $params, string $path): string
    {
        Session::getInstance()->flash('success', Translator::getInstance()->trans($message, $params));

        return $this->redirect($path, 303);
    }
}
