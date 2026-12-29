<?php

namespace App\Http\Controllers\Admin;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** The checks before a super admin removes, replaces or takes away a business's data. */
trait ConfirmsBusiness
{
    /** The business code typed by hand and the super admin's own password. */
    private function sure(Request $request, Company $company): void
    {
        $request->validate(['code' => ['required', 'string'], 'password' => ['required', 'string']],
            ['code.required' => 'Type the business code.', 'password.required' => 'Type your password.']);
        if (mb_strtolower(trim($request->input('code'))) !== mb_strtolower((string) $company->slug)) {
            throw ValidationException::withMessages(['code' => "That is not the code of {$company->business_name}. Nothing was changed."]);
        }
        $this->password($request);
    }

    private function password(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']], ['password.required' => 'Type your password.']);
        if (! Auth::getProvider()->validateCredentials($request->user(), ['password' => $request->input('password')])) {
            throw ValidationException::withMessages(['password' => 'Wrong password. Nothing was changed.']);
        }
    }
}
