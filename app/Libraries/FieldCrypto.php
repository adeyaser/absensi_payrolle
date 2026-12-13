<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Encryption\EncrypterInterface;
use CodeIgniter\Encryption\Exceptions\EncryptionException;

/**
 * Enkripsi kolom sensitif di level aplikasi (NIK, rekening, embedding wajah) — database.md §6.
 * Memakai Encryption CI4 (OpenSSL AES-256-CTR + HMAC-SHA512) lalu di-encode base64 agar selalu
 * aman UTF-8 (mencegah error json_encode pada Debug Toolbar / log query).
 */
class FieldCrypto
{
    public function __construct(private readonly EncrypterInterface $encrypter)
    {
    }

    public function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return null;
        }

        return base64_encode($this->encrypter->encrypt($plain));
    }

    public function decrypt(?string $cipher): ?string
    {
        if ($cipher === null || $cipher === '') {
            return null;
        }

        $decoded = base64_decode($cipher, true);
        $raw     = ($decoded !== false && base64_encode($decoded) === $cipher) ? $decoded : $cipher;

        try {
            return $this->encrypter->decrypt($raw);
        } catch (EncryptionException) {
            return null;
        }
    }

    /** Tampilkan 4 digit terakhir saja (mis. rekening/NIK) */
    public static function mask(?string $plain): string
    {
        if ($plain === null || $plain === '') {
            return '-';
        }

        $visible = mb_substr($plain, -4);

        return str_repeat('•', max(0, mb_strlen($plain) - 4)) . $visible;
    }
}
