<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Super admin > Custom software: requests from the website, with a status and a private note. */
class CustomRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status');
        $status = isset(CustomRequest::STATUSES[$status]) ? $status : '';
        $counts = CustomRequest::selectRaw('status s, COUNT(*) n')->groupBy('s')->pluck('n', 's')->all();

        return view('admin.custom', [
            'status' => $status,
            'counts' => $counts + ['' => array_sum($counts)],
            'rows' => CustomRequest::when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByRaw("status = 'closed'")->orderByDesc('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function update(Request $request, CustomRequest $custom): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', Rule::in(array_keys(CustomRequest::STATUSES))], 'note' => ['nullable', 'string', 'max:3000']]);
        $custom->update(['status' => $d['status'], 'note' => $d['note'] ?? null]);

        return back()->with('ok', "Saved the request from {$custom->name}.");
    }
}
