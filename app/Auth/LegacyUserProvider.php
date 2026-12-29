<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/** Signs users in against tbl_users. How passwords are stored: resources/gk/security.php. */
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
        return gk_password_verify((string) ($credentials['password'] ?? ''), (string) $user->getAuthPassword());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        if ($force || gk_password_is_old((string) $user->getAuthPassword())) {
            $user->forceFill(['password' => gk_password_hash((string) $credentials['password'])])->saveQuietly();
        }
    }
}
