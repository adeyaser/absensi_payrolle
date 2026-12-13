<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Guard ACL di level route: `permission:menu.action` (karena CI4 memakai `:` sebagai pemisah argumen filter,
 * gunakan titik pada route alias, mis. `permission:location.create` → dicek sebagai `location:create`).
 * Beberapa permission dipisah koma = salah satu cukup (OR).
 */
class PermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('authContext')->user();

        if ($user === null) {
            return $this->deny($request, 401, 'Sesi berakhir. Silakan login kembali.');
        }

        if (empty($arguments)) {
            return $this->deny($request, 403, 'Akses ditolak.');
        }

        foreach ($arguments as $arg) {
            $code = str_replace('.', ':', trim((string) $arg));
            if ($user->can($code)) {
                return null;
            }
        }

        return $this->deny($request, 403, 'Anda tidak memiliki izin untuk mengakses halaman atau aksi ini.');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function deny(RequestInterface $request, int $status, string $message): ResponseInterface
    {
        $path = trim(uri_string(), '/');
        if (str_starts_with($path, 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
            return service('response')->setStatusCode($status)->setJSON([
                'ok'      => false,
                'code'    => $status === 401 ? 'UNAUTHENTICATED' : 'FORBIDDEN',
                'message' => $message,
            ]);
        }

        if ($status === 401) {
            return redirect()->to('/login');
        }

        return service('response')
            ->setStatusCode(403)
            ->setBody(view('errors/forbidden', ['message' => $message]));
    }
}
