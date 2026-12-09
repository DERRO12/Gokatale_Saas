<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Signs users in against tbl_users, which stores MD5 passwords because the Restora back office
 * (legacy/) still reads them. Accepts bcrypt too, so passwords can move to bcrypt once every
 * login screen is in Laravel.
 */
class LegacyUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials)
    {
        if (empty($credentials['email'])) {
            return null;
        }

        return $this->newModelQuery()
            ->where('email_address', $credentials['email'])
            ->where('del_status', 'Live')
            ->first();
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $plain = (string) ($credentials['password'] ?? '');
        $hash = (string) $user->getAuthPassword();
        if ($plain === '' || $hash === '') {
            return false;
        }
        if (str_starts_with($hash, '$2y$')) {
            return password_verify($plain, $hash);
        }

        return hash_equals($hash, md5($plain));
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // Keep MD5 while legacy/ still checks it.
    }
}
