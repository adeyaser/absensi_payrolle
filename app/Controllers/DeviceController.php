<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\DeviceService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Manajemen persetujuan perangkat (device binding) — permission user:view / user:update.
 */
class DeviceController extends BaseController
{
    public function index(): string
    {
        $status = trim((string) $this->request->getGet('status'));

        $builder = db_connect()->table('devices d')
            ->select('d.*, u.username, e.full_name, e.employee_no')
            ->join('users u', 'u.id = d.user_id')
            ->join('employees e', 'e.id = u.employee_id', 'left')
            ->orderBy("FIELD(d.status, 'PENDING', 'APPROVED', 'REVOKED')", '', false)
            ->orderBy('d.last_seen_at', 'DESC');

        if (in_array($status, ['PENDING', 'APPROVED', 'REVOKED'], true)) {
            $builder->where('d.status', $status);
        }

        return $this->render('devices/index', [
            'pageTitle'  => 'Perangkat Terdaftar',
            'activeMenu' => 'devices',
            'devices'    => $builder->get()->getResultArray(),
            'status'     => $status,
        ]);
    }

    public function updateStatus(string $id): RedirectResponse
    {
        $status = (string) $this->request->getPost('status');
        $ok     = (new DeviceService(db_connect(), service('audit')))->setStatus($id, $status, $this->currentUser()->id);

        if (! $ok) {
            return redirect()->back()->with('error', 'Perangkat tidak ditemukan atau status tidak valid.');
        }

        $label = $status === 'APPROVED' ? 'disetujui' : 'dicabut';

        return redirect()->back()->with('success', "Perangkat berhasil {$label}.");
    }
}
