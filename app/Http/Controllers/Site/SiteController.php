<?php

namespace App\Http\Controllers\Site;

use App\Exceptions\SignupException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SignupRequest;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Services\Messaging\AutoMessages;
use App\Services\RestaurantProvisioner;
use App\Services\RestaurantSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public website: landing page, pricing and restaurant self-signup. */
class SiteController extends Controller
{
    public function home(): View
    {
        return view('site.home', ['plans' => $this->plans()]);
    }

    public function pricing(): RedirectResponse
    {
        return redirect()->to(route('home').'#pricing');
    }

    public function signup(Request $request): View
    {
        if (! $this->signupOpen()) {
            return view('site.signup-closed');
        }
        $plans = $this->plans();
        $default = $plans->count() > 1 ? $plans[1]->id : $plans->first()?->id;

        return view('site.signup', [
            'plans' => $plans,
            'selectedPlan' => (int) $request->query('plan', $default),
            'countries' => SignupRequest::COUNTRIES,
            'businessTypes' => RestaurantSetup::types(),
        ]);
    }

    public function store(SignupRequest $request, RestaurantProvisioner $provisioner): RedirectResponse
    {
        abort_unless($this->signupOpen(), 403);
        try {
            $r = $provisioner->create(array_merge(['country' => 'Uganda'], array_filter($request->validated()),
                ['starter_menu' => $request->boolean('starter_menu', true)]));
        } catch (SignupException $e) {
            return back()->withInput($request->except('password'))->withErrors(['signup' => $e->getMessage()]);
        }

        // Welcome email and SMS after the page is sent, so signup does not wait on Gmail or EgoSMS.
        $company = $r['company'];
        dispatch(fn () => app(AutoMessages::class)->welcome($company->fresh()))->afterResponse();

        return redirect()->route('welcome')->with('welcome', [
            'slug' => $r['company']->slug,
            'email' => $r['user']->email_address,
            'business' => $r['company']->business_name,
            'type' => config("gokatale.business_types.{$r['type']}.label"),
            'items' => $r['setup']['items'],
            'tables' => $r['setup']['tables'],
        ]);
    }

    public function welcome(Request $request): View|RedirectResponse
    {
        $welcome = $request->session()->get('welcome');
        if (! $welcome) {
            return redirect('Authentication/index');
        }

        return view('site.welcome', compact('welcome'));
    }

    private function plans()
    {
        return Plan::live()->orderBy('monthly_cost')->get();
    }

    private function signupOpen(): bool
    {
        return PlatformSetting::read('signup_enabled') === '1';
    }
}
