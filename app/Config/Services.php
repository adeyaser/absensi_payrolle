<?php

namespace Config;

use App\Libraries\Auth\Acl;
use App\Libraries\Auth\AuthContext;
use App\Libraries\AuditLogger;
use App\Libraries\FieldCrypto;
use App\Libraries\Settings;
use CodeIgniter\Config\BaseService;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * Registrasi layanan aplikasi (shared instance per request).
 */
class Services extends BaseService
{
    public static function acl(bool $getShared = true): Acl
    {
        if ($getShared) {
            return static::getSharedInstance('acl');
        }

        return new Acl(db_connect());
    }

    public static function authContext(bool $getShared = true): AuthContext
    {
        if ($getShared) {
            return static::getSharedInstance('authContext');
        }

        return new AuthContext();
    }

    public static function settings(bool $getShared = true): Settings
    {
        if ($getShared) {
            return static::getSharedInstance('settings');
        }

        return new Settings(db_connect());
    }

    public static function audit(bool $getShared = true): AuditLogger
    {
        if ($getShared) {
            return static::getSharedInstance('audit');
        }

        $request = is_cli() ? null : service('request');

        return new AuditLogger(db_connect(), $request instanceof IncomingRequest ? $request : null);
    }

    public static function fieldCrypto(bool $getShared = true): FieldCrypto
    {
        if ($getShared) {
            return static::getSharedInstance('fieldCrypto');
        }

        return new FieldCrypto(service('encrypter'));
    }
}
