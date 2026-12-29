<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __invoke(): View
    {
        $rows = Payment::with(['company:id,business_name', 'plan:id,plan_name'])
            ->where('del_status', 'Live')->where('company_id', '>', Company::PLATFORM_ID)
            ->orderByDesc('id')->paginate(30);

        // Payments stay when a business is erased, so income reports do not change.
        $deleted = DB::table('gk_deleted_businesses')->whereIn('company_id', $rows->pluck('company_id'))->pluck('business_name', 'company_id');

        return view('admin.payments', compact('rows', 'deleted'));
    }
}
