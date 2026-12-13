<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth\CurrentUser;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

abstract class BaseController extends Controller
{
    /** @var list<string> */
    protected $helpers = ['form', 'url', 'format'];

    /**
     * @param CLIRequest|IncomingRequest $request
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
    }

    protected function currentUser(): CurrentUser
    {
        return service('authContext')->require();
    }

    protected function displayTimezone(): string
    {
        return config('App')->displayTimezone;
    }

    protected function branding(): array
    {
        return (new \App\Services\BrandingService(db_connect(), service('settings'), service('audit')))->get();
    }

    /**
     * Render halaman dengan layout utama dan menyuntikkan CurrentUser + activeMenu + branding.
     *
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = []): string
    {
        $user     = service('authContext')->user();
        $unread   = $user !== null ? (new \App\Services\NotificationService(db_connect()))->unreadCount($user->id) : 0;
        $branding = $this->branding();

        return view($view, array_merge([
            'currentUser'         => $user,
            'unreadNotifications' => $unread,
            'branding'            => $branding,
            'activeMenu'          => '',
            'pageTitle'           => $branding['app_name'],
        ], $data));
    }
}
