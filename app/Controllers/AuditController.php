<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Melihat audit log append-only (Admin & Owner — permission audit:view).
 */
class AuditController extends BaseController
{
    public function index(): string
    {
        $db     = db_connect();
        $action = trim((string) $this->request->getGet('action'));
        $entity = trim((string) $this->request->getGet('entity'));

        $builder = $db->table('audit_logs a')
            ->select('a.*, u.username AS actor_username, e.full_name AS actor_name')
            ->join('users u', 'u.id = a.actor_user_id', 'left')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->orderBy('a.id', 'DESC')
            ->limit(100);

        if ($action !== '') {
            $builder->like('a.action', $action);
        }

        if ($entity !== '') {
            $builder->where('a.entity', $entity);
        }

        $logs = $builder->get()->getResultArray();

        return $this->render('audit/index', [
            'pageTitle'  => 'Audit Log',
            'activeMenu' => 'audit',
            'logs'       => $logs,
            'filters'    => ['action' => $action, 'entity' => $entity],
        ]);
    }
}
