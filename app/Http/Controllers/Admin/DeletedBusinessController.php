<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PlatformSetting;
use App\Services\BusinessEraser;
use App\Services\Messaging\Broadcaster;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Super admin > Businesses: delete one, bring it back within the waiting time, or erase it for good now. */
class DeletedBusinessController extends Controller
{
    public const REASONS = ['Test account', 'Business closed', 'Requested by the owner', 'Not used any more', 'Made twice'];

    public function __construct(private BusinessEraser $eraser) {}

    public function index(): View
    {
        $rows = fn () => DB::table('gk_deleted_businesses as d')->leftJoin('tbl_users as u', 'u.id', '=', 'd.deleted_by')
            ->leftJoin('tbl_companies as c', 'c.id', '=', 'd.company_id');

        return view('admin.restaurants.deleted', [
            'waiting' => $rows()->whereNull('d.erased_at')->orderBy('d.purge_at')->get(['d.*', 'u.full_name as by', 'c.owner_name', 'c.owner_phone']),
            'erased' => $rows()->whereNotNull('d.erased_at')->orderByDesc('d.erased_at')->paginate(25, ['d.*', 'u.full_name as by']),
            'days' => BusinessEraser::WAIT_DAYS,
        ]);
    }

    public function confirm(Company $company, SubscriptionService $subscriptions): View|RedirectResponse
    {
        if ($gone = $this->notLive($company)) {
            return $gone;
        }
        $sales = DB::table('tbl_sales')->where('company_id', $company->id)->where('del_status', 'Live');

        return view('admin.restaurants.delete', [
            'c' => $company,
            'state' => $subscriptions->state($company),
            'size' => $this->eraser->size($company->id),
            'sales' => (clone $sales)->count(),
            'lastSale' => (clone $sales)->max('sale_date'),
            'staff' => $company->users()->count(),
            'paid' => (float) $company->payments()->sum('amount'),
            'devices' => $company->tokens()->whereNull('revoked_at')->orderByDesc('last_used_at')->get(['device_name', 'device_type', 'last_used_at']),
            'days' => BusinessEraser::WAIT_DAYS,
            'reasons' => self::REASONS,
            'currency' => PlatformSetting::read('currency'),
        ]);
    }

    public function destroy(Request $request, Company $company): RedirectResponse
    {
        if ($gone = $this->notLive($company)) {
            return $gone;
        }
        $d = $request->validate(['reason' => ['nullable', Rule::in(self::REASONS)], 'notify' => ['nullable', 'array'], 'notify.*' => [Rule::in(['email', 'sms'])]]);
        $this->sure($request, $company);
        $this->eraser->trash($company, $d['reason'] ?? null, $request->user()->id);
        if (! empty($d['notify'])) {
            try {
                app(Broadcaster::class)->send([$company], $d['notify'], 'Your account is closed',
                    'Hello {owner}, your {business} account on Gokatale POS is closed. Its data will be erased on '.now()->addDays(BusinessEraser::WAIT_DAYS)->format('j M Y')
                    .'. Call {support_phone} before that day if you want it back.', 'account:deleted', $request->user()->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('admin.restaurants.deleted')->with('ok', "{$company->business_name} is deleted. You can restore it for ".BusinessEraser::WAIT_DAYS.' days.');
    }

    public function restore(Request $request, Company $company): RedirectResponse
    {
        return $this->eraser->restore($company, $request->user()->id)
            ? redirect()->route('admin.restaurants.show', $company)->with('ok', "{$company->business_name} is back, with all its data.")
            : back()->with('error', 'This business is not waiting to be erased, so it cannot be restored.');
    }

    public function erase(Request $request, Company $company): RedirectResponse
    {
        abort_if($company->isPlatform() || $company->del_status === 'Live', 404);
        $this->sure($request, $company);
        $this->eraser->eraseSoon($company);

        return redirect()->route('admin.restaurants.deleted')->with('ok', "{$company->business_name} is being erased. This starts within a minute.");
    }

    /** The business code typed by hand and the super admin's own password. */
    private function sure(Request $request, Company $company): void
    {
        $request->validate(['code' => ['required', 'string'], 'password' => ['required', 'string']],
            ['code.required' => 'Type the business code.', 'password.required' => 'Type your password.']);
        if (mb_strtolower(trim($request->input('code'))) !== mb_strtolower((string) $company->slug)) {
            throw ValidationException::withMessages(['code' => "That is not the code of {$company->business_name}. Nothing was changed."]);
        }
        if (! Auth::getProvider()->validateCredentials($request->user(), ['password' => $request->input('password')])) {
            throw ValidationException::withMessages(['password' => 'Wrong password. Nothing was changed.']);
        }
    }

    private function notLive(Company $company): ?RedirectResponse
    {
        abort_if($company->isPlatform(), 404);

        return $company->del_status === 'Live' ? null : redirect()->route('admin.restaurants.deleted');
    }
}
