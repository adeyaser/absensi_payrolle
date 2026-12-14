<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Clock;
use App\Libraries\Uuid;
use CodeIgniter\Database\BaseConnection;

/**
 * Notifikasi in-app (tabel `notifications` — database.md §2.7).
 */
class NotificationService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function notifyUser(string $userId, string $title, ?string $body = null, ?string $link = null): void
    {
        $this->db->table('notifications')->insert([
            'id'         => Uuid::v4(),
            'user_id'    => $userId,
            'title'      => mb_substr($title, 0, 150),
            'body'       => $body === null ? null : mb_substr($body, 0, 500),
            'link'       => $link === null ? null : mb_substr($link, 0, 300),
            'created_at' => Clock::nowDb(),
        ]);
    }

    public function notifyEmployee(string $employeeId, string $title, ?string $body = null, ?string $link = null): void
    {
        $user = $this->db->table('users')
            ->select('id')
            ->where('employee_id', $employeeId)
            ->where('is_active', 1)
            ->get()->getRowArray();

        if ($user !== null) {
            $this->notifyUser($user['id'], $title, $body, $link);
        }
    }

    public function unreadCount(string $userId): int
    {
        return $this->db->table('notifications')
            ->where('user_id', $userId)
            ->where('read_at IS NULL', null, false)
            ->countAllResults();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(string $userId, int $limit = 50): array
    {
        return $this->db->table('notifications')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get()->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUnread(string $userId, int $limit = 5): array
    {
        return $this->db->table('notifications')
            ->select('id, title, body, link, created_at')
            ->where('user_id', $userId)
            ->where('read_at IS NULL', null, false)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get()->getResultArray();
    }

    public function markRead(string $userId, ?string $notificationId = null): void
    {
        $b = $this->db->table('notifications')
            ->where('user_id', $userId)
            ->where('read_at IS NULL', null, false);

        if ($notificationId !== null) {
            $b->where('id', $notificationId);
        }

        $b->update(['read_at' => Clock::nowDb()]);
    }
}
