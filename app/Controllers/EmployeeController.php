<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\EmployeeService;
use CodeIgniter\HTTP\RedirectResponse;

class EmployeeController extends BaseController
{
    private function employeeService(): EmployeeService
    {
        return new EmployeeService(
            db_connect(),
            service('acl'),
            service('fieldCrypto'),
            service('audit'),
        );
    }

    public function index(): string
    {
        $filters = [
            'q'             => (string) $this->request->getGet('q'),
            'department_id' => (string) $this->request->getGet('department_id'),
        ];

        $departments = db_connect()->table('departments')
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('name', 'ASC')
            ->get()->getResultArray();

        return $this->render('employees/index', [
            'pageTitle'   => 'Karyawan',
            'activeMenu'  => 'employees',
            'employees'   => $this->employeeService()->listFor($this->currentUser(), $filters),
            'departments' => $departments,
            'filters'     => $filters,
        ]);
    }

    public function show(string $id): string|RedirectResponse
    {
        $employee = $this->employeeService()->findFor($this->currentUser(), $id);

        if ($employee === null) {
            return redirect()->to('/employees')->with('error', 'Data karyawan tidak ditemukan atau di luar hak akses Anda.');
        }

        return $this->render('employees/show', [
            'pageTitle'  => $employee['full_name'],
            'activeMenu' => 'employees',
            'employee'   => $employee,
        ]);
    }

    public function createForm(): string
    {
        return $this->render('employees/form', array_merge($this->formOptions(), [
            'pageTitle'  => 'Tambah Karyawan',
            'activeMenu' => 'employees',
            'employee'   => null,
        ]));
    }

    public function store(): RedirectResponse
    {
        $rules = [
            'employee_no'       => 'required|max_length[30]',
            'full_name'         => 'required|max_length[150]',
            'join_date'         => 'required|valid_date[Y-m-d]',
            'employment_status' => 'required|in_list[PERMANENT,CONTRACT,DAILY,INTERN]',
            'ptkp_status'       => 'required|in_list[TK/0,TK/1,TK/2,TK/3,K/0,K/1,K/2,K/3]',
            'tax_method'        => 'required|in_list[GROSS,NET,GROSS_UP]',
            'email'             => 'permit_empty|valid_email|max_length[190]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $result = $this->employeeService()->create($this->currentUser(), $this->request->getPost());

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('error', $result['error']);
        }

        return redirect()->to('/employees/' . $result['id'])->with('success', 'Karyawan berhasil ditambahkan.');
    }

    public function editForm(string $id): string|RedirectResponse
    {
        $employee = $this->employeeService()->findFor($this->currentUser(), $id);

        if ($employee === null) {
            return redirect()->to('/employees')->with('error', 'Data karyawan tidak ditemukan.');
        }

        return $this->render('employees/form', array_merge($this->formOptions($id), [
            'pageTitle'  => 'Ubah Karyawan',
            'activeMenu' => 'employees',
            'employee'   => $employee,
        ]));
    }

    public function update(string $id): RedirectResponse
    {
        $rules = [
            'employee_no'       => 'required|max_length[30]',
            'full_name'         => 'required|max_length[150]',
            'join_date'         => 'required|valid_date[Y-m-d]',
            'employment_status' => 'required|in_list[PERMANENT,CONTRACT,DAILY,INTERN]',
            'ptkp_status'       => 'required|in_list[TK/0,TK/1,TK/2,TK/3,K/0,K/1,K/2,K/3]',
            'tax_method'        => 'required|in_list[GROSS,NET,GROSS_UP]',
            'email'             => 'permit_empty|valid_email|max_length[190]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $result = $this->employeeService()->update($this->currentUser(), $id, $this->request->getPost());

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('error', $result['error']);
        }

        return redirect()->to('/employees/' . $id)->with('success', 'Data karyawan berhasil diperbarui.');
    }

    public function delete(string $id): RedirectResponse
    {
        $result = $this->employeeService()->delete($this->currentUser(), $id);

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error']);
        }

        return redirect()->to('/employees')->with('success', 'Karyawan dinonaktifkan dan diarsipkan.');
    }

    public function importForm(): string
    {
        return $this->render('employees/import', [
            'pageTitle'  => 'Import Karyawan (CSV)',
            'activeMenu' => 'employees',
            'report'     => session()->getFlashdata('import_report'),
        ]);
    }

    public function importStore(): RedirectResponse
    {
        $file = $this->request->getFile('csv_file');

        if ($file === null || ! $file->isValid() || $file->getSizeByUnit('mb') > 2) {
            return redirect()->back()->with('error', 'Unggah file CSV yang valid (maks. 2 MB).');
        }

        $ext = strtolower($file->getClientExtension());
        if ($ext !== 'csv') {
            return redirect()->back()->with('error', 'Format file harus .csv.');
        }

        $report = $this->employeeService()->importCsv($this->currentUser(), $file->getTempName());

        return redirect()->to('/employees/import')->with('import_report', $report);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?string $excludeEmployeeId = null): array
    {
        $db       = db_connect();
        $managers = $db->table('employees')
            ->select('id, employee_no, full_name')
            ->where('deleted_at IS NULL', null, false)
            ->where('is_active', 1)
            ->orderBy('full_name', 'ASC');

        if ($excludeEmployeeId !== null) {
            $managers->where('id !=', $excludeEmployeeId);
        }

        $roles = $db->table('roles')->orderBy('code', 'ASC')->get()->getResultArray();
        if ($this->currentUser()->roleCode !== 'OWNER') {
            $roles = array_values(array_filter($roles, static fn ($r) => $r['code'] !== 'OWNER'));
        }

        return [
            'departments' => $db->table('departments')->where('deleted_at IS NULL', null, false)->orderBy('name', 'ASC')->get()->getResultArray(),
            'positions'   => $db->table('positions')->orderBy('level', 'DESC')->orderBy('name', 'ASC')->get()->getResultArray(),
            'managers'    => $managers->get()->getResultArray(),
            'roles'       => $roles,
            'ptkpOptions' => EmployeeService::PTKP_OPTIONS,
            'statuses'    => EmployeeService::EMPLOYMENT_STATUSES,
            'taxMethods'  => EmployeeService::TAX_METHODS,
        ];
    }
}
