<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use App\Web\Frame\Controllers\NoticeController;
use App\Web\Frame\Enums\Notice;
use App\Web\Frame\Middleware\ServeReactPages;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * An error in the app opens a page of the app. The website has a page of its own for an address it does not know.
 */
final readonly class ErrorPages
{
    /** What only a route of the app asks for: a member, a guest who signs in, or a link we sent. */
    private const array MIDDLEWARE_OF_THE_APP = ['auth', 'guest', 'signed', 'filament.actions'];

    public function __construct(private ServeReactPages $pages) {}

    public function __invoke(ExceptionResponse $error): Response
    {
        $request = $error->request;
        $notice = Notice::forStatus($error->statusCode());

        if (! $notice instanceof Notice || ! $this->isPage($error->response) || ! $this->isOpened($request) || ! $this->isInTheApp($request)) {
            return $error->response;
        }

        // The page that failed may have shared its frame already.
        Inertia::flushShared();

        $wait = $error->response->headers->get('Retry-After', '60');
        $page = $this->pages->handle($request, static fn (): Response => $error->response, NoticeController::class, 'show', given: [
            'notice' => $notice,
            'status' => $error->statusCode(),
            'seconds' => (int) $wait,
        ]);

        if ($notice === Notice::Throttled) {
            $page->headers->set('Retry-After', $wait);
        }

        return $page;
    }

    private function isPage(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
    }

    /**
     * A form, a poll or a picture that fails leaves the open page where it is, and a click on a link asks again as a document.
     */
    private function isOpened(Request $request): bool
    {
        return ! $request->inertia() && $request->headers->get('Sec-Fetch-Dest', 'document') === 'document';
    }

    private function isInTheApp(Request $request): bool
    {
        $path = config()->string('app.app_panel_path');

        if ($request->is($path, "{$path}/*", 'auth/*') || $request->getHost() === config('app.app_panel_domain')) {
            return true;
        }

        $route = $request->route();
        $middleware = $route instanceof Route ? array_filter($route->gatherMiddleware(), is_string(...)) : [];

        return array_intersect(self::MIDDLEWARE_OF_THE_APP, array_map(static fn (string $name): string => Str::before($name, ':'), $middleware)) !== [];
    }
}
