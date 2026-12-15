<?php

namespace App\Http\Controllers\Site;

use App\Exceptions\SignupException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SignupRequest;
use App\Models\AppRelease;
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
        $plans = $this->plans();
        $name = PlatformSetting::read('platform_name');

        return view('site.home', ['plans' => $plans, 'slides' => \App\Models\SiteSlide::where('is_active', 1)->orderBy('sort_order')->orderBy('id')->get(), 'schema' => [
            SeoController::softwareSchema($plans, $name, PlatformSetting::read('currency'), 'Restaurant POS software for Uganda: orders, kitchen, stock, mobile money and reports.'),
            SeoController::faqSchema(config('gokatale_seo.home_faq')),
        ]]);
    }

    /** Download page for the Windows till and the Android app; buttons show once a release is uploaded in Super admin, App versions. */
    public function download(): View
    {
        $all = AppRelease::where('is_published', 1)->whereNotNull('download_url')->where('download_url', '!=', '')
            ->orderByDesc('version_code')->orderByDesc('id')->get()->groupBy('platform');

        return view('site.download', ['apps' => self::apps(), 'versions' => $all]);
    }

    /** One chosen version, for people who need an older or a beta build. */
    public function downloadVersion(string $platform, int $id): RedirectResponse
    {
        $r = AppRelease::where('platform', $platform)->where('is_published', 1)->findOrFail($id);
        abort_unless($r->download_url, 404);

        return redirect()->away($r->download_url);
    }

    public function downloadFile(string $platform): RedirectResponse
    {
        $r = AppRelease::latestFor($platform);
        abort_unless($r && $r->download_url, 404);

        return redirect()->away($r->download_url);
    }

    /** @return array<string, ?AppRelease> */
    public static function apps(): array
    {
        return ['windows' => AppRelease::latestFor('windows'), 'android' => AppRelease::latestFor('android')];
    }

    public function pricing(): RedirectResponse
    {
        return redirect()->to(route('home').'#pricing', 301);   // permanent, so Google gives the home page the credit
    }

    public function signup(Request $request): View
    {
        if (! $this->signupOpen()) {
            return view('site.signup-closed');
        }
        if ($request->filled('ref')) {   // invite link: gokatale.tech/signup?ref=<business>
            session(['gk_ref' => substr(preg_replace('/[^a-z0-9-]/', '', strtolower((string) $request->query('ref'))), 0, 120)]);
        }
        $plans = $this->plans();
        $default = ($plans->firstWhere("is_recommended", "Yes") ?? $plans->first(fn ($p) => ! $p->isFree()) ?? $plans->first())?->id;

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
        $ref = session()->pull('gk_ref');
        if ($ref) {
            $by = \Illuminate\Support\Facades\DB::table('tbl_companies')->where('slug', $ref)->where('id', '!=', 1)->where('id', '!=', $company->id)->value('id');
            if ($by) $company->forceFill(['gk_referred_by' => $by])->save();
        }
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
