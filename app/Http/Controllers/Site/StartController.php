<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Plan;
use App\Services\WhatsAppOrders;
use App\Support\BusinessKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "What do you need?": what the visitor wants, their business and their biggest problem, then a page that answers that problem
 * for their business, and the sign-up made for them.
 */
class StartController extends Controller
{
    public function show(Request $request): View
    {
        $need = (string) $request->string('need');
        $type = (string) $request->string('type');
        $problem = (string) $request->string('problem');

        return view('site.start', [
            'goals' => config('gokatale.goals'),
            'problems' => config('gokatale.problems'),
            'groups' => BusinessKind::groups(),
            'need' => array_key_exists($need, config('gokatale.goals')) ? $need : null,
            'type' => BusinessKind::exists($type) ? $type : null,
            'problem' => array_key_exists($problem, config('gokatale.problems')) ? $problem : null,
            'plan' => $request->integer('plan') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'need' => ['required', Rule::in(array_keys(config('gokatale.goals')))],
            'type' => ['required', Rule::in(array_merge(array_keys(BusinessKind::all()), ['other']))],
            'problem' => ['nullable', Rule::in(array_keys(config('gokatale.problems')))],
            'plan' => ['nullable', 'integer'],
        ], ['need.*' => 'Pick what you need.', 'type.*' => 'Pick your kind of business.']);
        // "Something else" sells things over a counter, so it gets the general shop.
        $kind = $d['type'] === 'other' ? 'retail' : $d['type'];
        Lead::answer($request, ['goal' => $d['need'], 'business_kind' => $d['type'], 'problem' => $d['problem'] ?? null]);

        return redirect()->route('start.answer', array_filter(['need' => $d['need'], 'type' => $kind, 'problem' => $d['problem'] ?? null, 'plan' => $d['plan'] ?? null]));
    }

    /** What Gokatale does about their problem, in their kind of business. */
    public function answer(Request $request): View|RedirectResponse
    {
        $need = (string) $request->string('need');
        $type = (string) $request->string('type');
        if (! array_key_exists($need, config('gokatale.goals')) || ! BusinessKind::exists($type)) {
            return redirect()->route('start');
        }
        $plans = Plan::live()->orderBy('monthly_cost')->get();

        return view('site.start-answer', [
            'need' => $need,
            'type' => $type,
            'retail' => BusinessKind::isRetail($type),
            'dineIn' => (bool) config("gokatale.business_types.$type.dine_in"),
            'problemKey' => $key = (string) $request->string('problem'),
            'problem' => config('gokatale.problems')[$key] ?? null,
            'free' => $plans->first(fn ($p) => $p->isFree()),
            'paid' => $plans->firstWhere('is_recommended', 'Yes') ?? $plans->first(fn ($p) => ! $p->isFree()),
            'query' => array_filter($request->only(['need', 'type', 'problem', 'plan'])),
        ]);
    }

    /** "Write to me on WhatsApp": keeps the number for the super admin's follow-up list. */
    public function contact(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[\d\s\-()]{9,}$/'],
            'need' => ['required', Rule::in(array_keys(config('gokatale.goals')))],
            'type' => ['required', Rule::in(array_keys(BusinessKind::all()))],
            'problem' => ['nullable', Rule::in(array_keys(config('gokatale.problems')))],
            'website' => ['prohibited'],   // honeypot
        ], ['name.*' => 'Please enter your name.', 'phone.*' => 'Please enter a full phone number, for example 0772 123456.']);
        Lead::contact($request, trim($d['name']), WhatsAppOrders::phone($d['phone']), ['goal' => $d['need'], 'business_kind' => $d['type'], 'problem' => $d['problem'] ?? null]);

        return back()->with('contact_ok', true);
    }
}
