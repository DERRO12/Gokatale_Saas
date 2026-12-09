<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;

/**
 * The restaurant, user and outlet of the current back-office request, with the user's rights.
 * Bound by the "restaurant" middleware; rights use Restora's keys ("<function>-<module id>").
 */
class Tenant
{
    /** @param  list<string>  $access */
    public function __construct(
        public readonly Company $company,
        public readonly User $user,
        public readonly ?int $outletId,
        private readonly array $access,
        public readonly bool $supportSession = false,
    ) {}

    public function can(string $function, int|string $module): bool
    {
        return $this->user->isAdmin() || in_array("$function-$module", $this->access, true);
    }

    public function outletIds(): array
    {
        return $this->user->outletIds();
    }
}
