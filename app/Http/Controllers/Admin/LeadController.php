<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\BusinessKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Super admin > What visitors need: the answers from /start, where visitors came from and how many signed up. */
class LeadController extends Controller
{
    public const PERIODS = [7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '1 year'];

    public function __invoke(Request $request): View
    {
        $days = array_key_exists($request->integer('days'), self::PERIODS) ? $request->integer('days') : 30;
        $base = fn () => Lead::where('created_at', '>=', now()->subDays($days));
        $by = fn (string $col, callable $label) => $base()->selectRaw("$col k, COUNT(*) n, COUNT(company_id) s")->groupBy($col)->orderByDesc('n')->limit(20)->get()
            ->map(fn ($r) => ['label' => $label($r->k), 'n' => (int) $r->n, 's' => (int) $r->s]);
        $kind = fn ($k) => $k === 'other' ? 'Something else' : ($k ? BusinessKind::label($k) : 'Not said');

        return view('admin.leads', [
            'days' => $days,
            'periods' => self::PERIODS,
            'total' => $base()->count(),
            'signed' => $base()->whereNotNull('company_id')->count(),
            'tables' => [
                'What they need' => $by('goal', fn ($k) => config("gokatale.goals.$k.label") ?? 'Not said'),
                'Biggest problem' => $by('problem', fn ($k) => config("gokatale.problems.$k.label") ?? 'Not said'),
                'Kind of business' => $by('business_kind', $kind),
                'Where they came from' => $by('source', fn ($k) => $k ?: 'Typed the address, or not known'),
            ],
            'follow' => Lead::whereNotNull('contact_phone')->whereNull('contacted_at')->whereNull('company_id')->orderByDesc('id')->limit(100)->get(),
            'rows' => $base()->orderByDesc('id')->limit(100)->get(),
            'names' => DB::table('tbl_companies')->whereIn('id', $base()->whereNotNull('company_id')->orderByDesc('id')->limit(100)->pluck('company_id'))->pluck('business_name', 'id'),
            'kind' => $kind,
        ]);
    }

    public function contacted(Lead $lead): RedirectResponse
    {
        $lead->update(['contacted_at' => now()]);

        return back()->with('ok', 'Marked as contacted.');
    }
}
