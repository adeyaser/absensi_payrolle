<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Captcha;
use App\Services\AuthService;
use App\Services\DeviceService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class AuthController extends BaseController
{
    public function loginForm(): string|RedirectResponse
    {
        if (session()->get('user_id')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login', [
            'pageTitle' => 'Masuk',
            'branding'  => $this->branding(),
        ]);
    }

    public function captcha(): ResponseInterface
    {
        $code = Captcha::generate(5);
        $png  = Captcha::renderPng($code);

        return $this->response
            ->setHeader('Content-Type', 'image/png')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setBody($png);
    }

    public function login(): RedirectResponse
    {
        $rules = [
            'identity' => 'required|max_length[190]',
            'password' => 'required|max_length[200]',
            'captcha'  => 'required|max_length[10]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', 'Masukkan username/email, password, dan kode keamanan (CAPTCHA).');
        }

        if (! Captcha::verify((string) $this->request->getPost('captcha'))) {
            return redirect()->back()->withInput()->with('error', 'Kode keamanan (CAPTCHA) tidak sesuai atau sudah kedaluwarsa. Silakan coba lagi.');
        }

        $auth = new AuthService(
            db_connect(),
            service('settings'),
            service('audit'),
            $this->displayTimezone(),
        );

        $result = $auth->attempt(
            (string) $this->request->getPost('identity'),
            (string) $this->request->getPost('password'),
        );

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('error', $result['message']);
        }

        $user = $result['user'];
        session()->regenerate(true);
        session()->set('user_id', $user['id']);

        $fingerprint = (string) $this->request->getPost('device_fingerprint');
        $deviceLabel = (string) $this->request->getPost('device_label');

        if ($fingerprint !== '') {
            $deviceService = new DeviceService(db_connect(), service('audit'));
            $device        = $deviceService->touch($user['id'], $fingerprint, $deviceLabel !== '' ? $deviceLabel : null);
            if ($device !== null) {
                session()->set('device_id', $device['id']);
            }
        }

        if ((bool) $user['must_change_password']) {
            return redirect()->to('/password/change')->with('warning', 'Untuk keamanan, ganti password sementara Anda sekarang.');
        }

        return redirect()->to('/dashboard');
    }

    public function logout(): RedirectResponse
    {
        $userId = session()->get('user_id');

        if (is_string($userId) && $userId !== '') {
            service('audit')->log($userId, 'auth.logout', 'users', $userId);
        }

        session()->destroy();

        return redirect()->to('/login')->with('success', 'Anda sudah keluar.');
    }

    public function changePasswordForm(): string
    {
        return $this->render('auth/change_password', [
            'pageTitle'  => 'Ganti Password',
            'activeMenu' => 'account',
        ]);
    }

    public function changePassword(): RedirectResponse
    {
        $current = (string) $this->request->getPost('current_password');
        $new     = (string) $this->request->getPost('new_password');
        $confirm = (string) $this->request->getPost('confirm_password');

        if ($new !== $confirm) {
            return redirect()->back()->with('error', 'Konfirmasi password baru tidak cocok.');
        }

        $auth = new AuthService(
            db_connect(),
            service('settings'),
            service('audit'),
            $this->displayTimezone(),
        );

        $error = $auth->changePassword($this->currentUser()->id, $current, $new);

        if ($error !== null) {
            return redirect()->back()->with('error', $error);
        }

        return redirect()->to('/dashboard')->with('success', 'Password berhasil diperbarui.');
    }
}
