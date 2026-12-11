<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\Media\Controller;

use Yawasla\Controller\AbstractController;
use Yawasla\Http\NotFoundException;
use Yawasla\Http\Route;
use Yawasla\Module\Core\Media\FileResponse;
use Yawasla\Module\Core\Media\Model\Media;
use Yawasla\Module\Core\Media\Storage;

final class MediaController extends AbstractController
{
    private const CACHE = 'public, max-age=3600';

    #[Route('/media/{slug}', name: 'media', auth: 'guest')]
    public function show(string $slug): string
    {
        $media = (new Media())->findPublished($slug) ?? throw new NotFoundException();

        return FileResponse::send(Storage::absolute($media['path']), $media['mime'], self::CACHE);
    }

    #[Route('/media/{slug}/{preset}', name: 'media_preset', auth: 'guest')]
    public function preset(string $slug, string $preset): string
    {
        if (!isset(Storage::PRESETS[$preset])) {
            throw new NotFoundException();
        }

        $media = (new Media())->findPublished($slug) ?? throw new NotFoundException();

        if ($media['kind'] !== 'image') {
            throw new NotFoundException();
        }

        $format = Storage::PRESETS[$preset]['format'];

        return FileResponse::send(Storage::absolute($media['path'], $preset), $format === 'jpeg' ? 'image/jpeg' : $media['mime'], self::CACHE);
    }
}
