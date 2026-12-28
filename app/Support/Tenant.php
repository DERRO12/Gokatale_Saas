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
        /** @var list<int> modules the plan leaves out */
        public readonly array $blocked = [],
        public readonly bool $noApps = false,
    ) {}

    public function can(string $function, int|string $module): bool
    {
        if (in_array((int) $module, $this->blocked, true)) {
            return false;   // not in the restaurant's plan, for the owner too
        }

        return $this->user->isAdmin() || in_array("$function-$module", $this->access, true);
    }

    /** Shop or supermarket: the current outlet's type, else the type the company signed up with. */
    public function isRetail(): bool
    {
        $t = $this->outletId ? \Illuminate\Support\Facades\DB::table('tbl_outlets')->where('id', $this->outletId)->value('gk_business_type') : null;

        return ($t ?: $this->company->gk_business_type) === 'retail';
    }

    /** Hotels, lodges and guest houses: rooms and bookings beside the restaurant. */
    public function isHotel(): bool
    {
        return $this->company->gk_business_type === 'hotel';
    }

    /** What the sidebar shows for this business (resources/gk/sidenav.php, gk_sidenav_groups). */
    public function navFlags(): array
    {
        require_once resource_path('gk/sidenav.php');

        return ['retail' => $this->isRetail(), 'hotel' => $this->isHotel(), 'goal' => (string) $this->company->gk_goal,
            'no_tables' => gk_counter_service($this->company->gk_business_type)
                && ! \Illuminate\Support\Facades\DB::table('tbl_tables')->where('company_id', $this->company->id)->where('del_status', 'Live')->exists()];
    }

    public function outletIds(): array
    {
        return $this->user->outletIds();
    }
}
