<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\LocationService;
use CodeIgniter\HTTP\RedirectResponse;

class LocationController extends BaseController
{
    private function locationService(): LocationService
    {
        return new LocationService(db_connect(), service('audit'));
    }

    public function index(): string
    {
        return $this->render('locations/index', [
            'pageTitle'  => 'Titik Absensi',
            'activeMenu' => 'locations',
            'locations'  => $this->locationService()->listAll(),
        ]);
    }

    public function createForm(): string
    {
        return $this->render('locations/form', array_merge($this->formOptions(), [
            'pageTitle'  => 'Tambah Titik Absensi',
            'activeMenu' => 'locations',
            'location'   => null,
        ]));
    }

    public function store(): RedirectResponse
    {
        $res = $this->locationService()->create($this->currentUser(), $this->request->getPost());

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/locations')->with('success', 'Titik Absensi ditambahkan dan langsung berlaku.');
    }

    public function editForm(string $id): string|RedirectResponse
    {
        $location = $this->locationService()->find($id);
        if ($location === null) {
            return redirect()->to('/locations')->with('error', 'Titik Absensi tidak ditemukan.');
        }

        return $this->render('locations/form', array_merge($this->formOptions(), [
            'pageTitle'  => 'Ubah Titik Absensi',
            'activeMenu' => 'locations',
            'location'   => $location,
        ]));
    }

    public function update(string $id): RedirectResponse
    {
        $res = $this->locationService()->update($this->currentUser(), $id, $this->request->getPost());

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        return redirect()->to('/locations')->with('success', 'Titik Absensi diperbarui.');
    }

    public function delete(string $id): RedirectResponse
    {
        $res = $this->locationService()->delete($this->currentUser(), $id);

        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to('/locations')->with('success', 'Titik Absensi diarsipkan. Riwayat absensi sebelumnya tetap valid.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $db = db_connect();

        return [
            'departments' => $db->table('departments')->where('deleted_at IS NULL', null, false)->orderBy('name', 'ASC')->get()->getResultArray(),
            'employees'   => $db->table('employees')->select('id, employee_no, full_name')->where('deleted_at IS NULL', null, false)->where('is_active', 1)->orderBy('full_name', 'ASC')->get()->getResultArray(),
        ];
    }
}
