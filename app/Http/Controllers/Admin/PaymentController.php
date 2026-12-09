<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Payment;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __invoke(): View
    {
        $rows = Payment::with(['company:id,business_name', 'plan:id,plan_name'])
            ->where('del_status', 'Live')->where('company_id', '>', Company::PLATFORM_ID)
            ->orderByDesc('id')->paginate(30);

        return view('admin.payments', compact('rows'));
    }
}
