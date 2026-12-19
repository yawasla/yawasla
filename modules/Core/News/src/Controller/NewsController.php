<?php

declare(strict_types=1);

namespace Yawasla\Module\Core\News\Controller;

use Yawasla\Controller\AbstractController;
use Yawasla\Http\NotFoundException;
use Yawasla\Http\PublicationUrl;
use Yawasla\Http\Request;
use Yawasla\Http\Route;
use Yawasla\Http\Router;
use Yawasla\Model\Setting;
use Yawasla\Module\Core\News\Model\News;

final class NewsController extends AbstractController
{
    private const PER_PAGE = 20;

    #[Route('/news', name: 'news_list', auth: 'guest')]
    public function index(): string
    {
        $model = new News();
        $page = Request::getInstance()->param('page') ?? '1';
        $page = preg_match('/^[1-9]\d{0,8}$/D', $page) ? (int) $page : 0;
        $pages = max(1, (int) ceil($model->publishedCount() / self::PER_PAGE));

        if ($page < 1 || $page > $pages) {
            throw new NotFoundException();
        }

        return $this->render('news/index.twig', [
            'newsList' => $model->publishedPage($page, self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
            'siteName' => (new Setting())->get('site_name'),
        ]);
    }

    #[Route('/news/{slug}', name: 'news', auth: 'guest')]
    public function show(string $slug): string
    {
        $id = PublicationUrl::id($slug) ?? throw new NotFoundException();
        $news = (new News())->findPublished($id) ?? throw new NotFoundException();

        if (Router::getInstance()->canonical() !== $news['url']) {
            return $this->redirect($news['url']);
        }

        $image = $news['image'] === null ? null : Router::getInstance()->path('media_preset', ['slug' => $news['image']['slug'], 'preset' => 'og']);

        return $this->render('news/show.twig', [
            'news' => $news,
            'siteName' => (new Setting())->get('site_name'),
            'url' => PublicationUrl::absolute($news['url']),
            'ogImage' => $image === null ? null : PublicationUrl::absolute($image),
        ]);
    }

    #[Route('/news/{date}/{slug}', name: 'news_dated', auth: 'guest')]
    public function showDated(string $date, string $slug): string
    {
        return $this->show($slug);
    }
}
