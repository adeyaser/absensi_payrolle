<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Memastikan request punya sesi login aktif, memuat CurrentUser dari DB setiap request,
 * dan memaksa ganti password jika must_change_password = true.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = $session->get('user_id');

        if (! is_string($userId) || $userId === '') {
            return $this->unauthenticated($request);
        }

        $user = service('acl')->loadUser($userId);

        if ($user === null) {
            $session->destroy();

            return $this->unauthenticated($request);
        }

        service('authContext')->set($user);

        // Paksa ganti password sebelum mengakses fitur lain (kecuali route ganti password & logout).
        $path = trim(uri_string(), '/');
        if ($user->mustChangePassword && ! in_array($path, ['password/change', 'logout'], true)) {
            if ($this->wantsJson($request)) {
                return service('response')->setStatusCode(403)->setJSON([
                    'ok'      => false,
                    'code'    => 'MUST_CHANGE_PASSWORD',
                    'message' => 'Anda wajib mengganti password sementara sebelum melanjutkan.',
                ]);
            }

            return redirect()->to('/password/change')->with('warning', 'Silakan ganti password sementara Anda terlebih dahulu.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function unauthenticated(RequestInterface $request): ResponseInterface
    {
        if ($this->wantsJson($request)) {
            return service('response')->setStatusCode(401)->setJSON([
                'ok'      => false,
                'code'    => 'UNAUTHENTICATED',
                'message' => 'Sesi berakhir. Silakan login kembali.',
            ]);
        }

        return redirect()->to('/login');
    }

    private function wantsJson(RequestInterface $request): bool
    {
        $path = trim(uri_string(), '/');

        return str_starts_with($path, 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json');
    }
}
