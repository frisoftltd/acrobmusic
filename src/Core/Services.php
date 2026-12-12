<?php

declare(strict_types=1);

namespace App\Core;

/** The shared objects modules may use. */
final class Services
{
    public readonly Csrf $csrf;
    public readonly Auth $auth;
    public readonly View $view;
    /** @var array<int,array{label:string,path:string}> */
    private array $nav = [];

    public function __construct(
        public readonly Config $config,
        public readonly Db $db,
        public readonly Session $session,
        UserStore $users,
        string $templatesDir
    ) {
        $this->csrf = new Csrf($session);
        $this->auth = new Auth($session, $users);
        $this->view = new View($templatesDir);
    }

    /** @param array<int,array{label:string,path:string}> $nav */
    public function setNav(array $nav): void
    {
        $this->nav = $nav;
    }

    /**
     * Renders a template inside the page layout.
     *
     * @param array<string,mixed> $data
     */
    public function page(Request $request, string $template, array $data = [], int $status = 200): Response
    {
        $user = $this->auth->user();
        $html = $this->view->render($template, $data + [
            'title' => 'Guitar Mastery',
            'user' => $user,
            'nav' => $user === null ? [] : $this->nav,
            'currentPath' => $request->path,
            'csrfField' => $this->csrf->field(),
        ], 'layout');
        return Response::html($html, $status, ['Cache-Control' => 'no-store']);
    }
}
