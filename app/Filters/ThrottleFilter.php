<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Rate limiter untuk endpoint sensitif (login, absen, ganti password) — antislop.md §3.
 * Pemakaian di route: `throttle:10,60` (maks 10 request per 60 detik per IP + path).
 */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (ENVIRONMENT === 'testing') {
            return null;
        }

        $capacity = isset($arguments[0]) ? max(1, (int) $arguments[0]) : 20;
        $seconds  = isset($arguments[1]) ? max(1, (int) $arguments[1]) : 60;

        $throttler = service('throttler');
        $key       = 'rl_' . md5($request->getIPAddress() . '|' . trim(uri_string(), '/'));

        if ($throttler->check($key, $capacity, $seconds) === false) {
            $retryAfter = $throttler->getTokenTime();
            $message    = "Terlalu banyak permintaan. Coba lagi dalam {$retryAfter} detik.";
            $path       = trim(uri_string(), '/');

            if (str_starts_with($path, 'api/') || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return service('response')
                    ->setStatusCode(429)
                    ->setHeader('Retry-After', (string) $retryAfter)
                    ->setJSON(['ok' => false, 'code' => 'RATE_LIMITED', 'message' => $message]);
            }

            return redirect()->back()->withInput()->with('error', $message);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
