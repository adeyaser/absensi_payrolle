<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NotificationService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class NotificationController extends BaseController
{
    public function index(): string
    {
        $svc = new NotificationService(db_connect());

        return $this->render('notifications/index', [
            'pageTitle'     => 'Notifikasi',
            'activeMenu'    => 'notifications',
            'notifications' => $svc->listForUser($this->currentUser()->id),
        ]);
    }

    public function markAllRead(): RedirectResponse
    {
        (new NotificationService(db_connect()))->markRead($this->currentUser()->id);

        return redirect()->to('/notifications')->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function poll(): ResponseInterface
    {
        $svc    = new NotificationService(db_connect());
        $userId = $this->currentUser()->id;

        return $this->response->setJSON([
            'ok'     => true,
            'unread' => $svc->unreadCount($userId),
            'items'  => $svc->listUnread($userId, 5),
        ]);
    }
}
