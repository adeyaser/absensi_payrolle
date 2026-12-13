<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

/**
 * Identitas pengguna yang sedang login untuk satu request.
 * Dibangun dari database setiap request (bukan dari body/session mentah) — antislop.md §3.
 */
final class CurrentUser
{
    /**
     * @param array<string, string> $permissions code => scope (SELF|TEAM|ALL)
     */
    public function __construct(
        public readonly string $id,
        public readonly string $username,
        public readonly string $roleCode,
        public readonly string $roleName,
        public readonly ?string $employeeId,
        public readonly string $displayName,
        public readonly bool $mustChangePassword,
        private readonly array $permissions,
    ) {
    }

    public function scope(string $permission): ?string
    {
        return $this->permissions[$permission] ?? null;
    }

    public function can(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    public function canAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    public function permissions(): array
    {
        return $this->permissions;
    }
}
