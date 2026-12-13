<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

/**
 * Penampung CurrentUser per request (diisi AuthFilter).
 */
final class AuthContext
{
    private ?CurrentUser $user = null;

    public function set(?CurrentUser $user): void
    {
        $this->user = $user;
    }

    public function user(): ?CurrentUser
    {
        return $this->user;
    }

    public function require(): CurrentUser
    {
        if ($this->user === null) {
            throw new \LogicException('Route ini harus dilindungi filter auth.');
        }

        return $this->user;
    }
}
