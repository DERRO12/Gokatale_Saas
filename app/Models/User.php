<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person who signs in: restaurant staff, a restaurant owner, or (is_super_admin on company 1)
 * a platform administrator. Passwords are MD5 because the Restora back office in legacy/ still
 * checks them that way; move to bcrypt when the login screen is ported (see LegacyUserProvider).
 */
class User extends Authenticatable
{
    protected $table = 'tbl_users';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'login_pin'];

    public function getRememberTokenName()
    {
        return null;   // tbl_users has no remember_token column
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function tokens()
    {
        return $this->hasMany(ApiToken::class);
    }

    public function isActive(): bool
    {
        return $this->del_status === 'Live' && $this->active_status === 'Active';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'Admin';
    }

    public function isSuperAdmin(): bool
    {
        return (int) $this->company_id === Company::PLATFORM_ID && (int) $this->is_super_admin === 1 && $this->isActive();
    }

    /** Outlet ids this user may work in. */
    public function outletIds(): array
    {
        $q = Outlet::where('company_id', $this->company_id)->where('del_status', 'Live');
        if (! $this->isAdmin()) {
            $ids = array_filter(array_map('intval', explode(',', (string) $this->outlets)));
            if (! $ids) {
                return [];
            }
            $q->whereIn('id', $ids);
        }

        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Permission strings "function-parentId" (e.g. "view-291"), the same list the back office
     * checks. Admins get ["*"].
     */
    public function permissions(): array
    {
        if ($this->isAdmin()) {
            return ['*'];
        }

        return \DB::table('tbl_role_access as ra')
            ->join('tbl_access as a', 'a.id', '=', 'ra.access_child_id')
            ->join('tbl_roles as r', 'r.id', '=', 'ra.role_id')
            ->where('ra.role_id', (int) $this->role_id)
            ->where('r.company_id', (int) $this->company_id)
            ->get(['a.function_name', 'a.parent_id'])
            ->map(fn ($r) => $r->function_name.'-'.$r->parent_id)
            ->all();
    }

    /** Admins, or roles that include any report (Restora main module 8). */
    public function canSeeReports(): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return \DB::table('tbl_role_access as ra')
            ->join('tbl_access as a', 'a.id', '=', 'ra.access_parent_id')
            ->join('tbl_roles as r', 'r.id', '=', 'ra.role_id')
            ->where('ra.role_id', (int) $this->role_id)
            ->where('r.company_id', (int) $this->company_id)
            ->where('a.main_module_id', 8)
            ->exists();
    }
}
