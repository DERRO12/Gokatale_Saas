<?php

namespace App\Http\Controllers\Site;

use App\Exceptions\SignupException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SignupRequest;
use App\Models\AppRelease;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Services\Messaging\AutoMessages;
use App\Services\RestaurantProvisioner;
use App\Support\BusinessKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Public website: landing page, pricing and restaurant self-signup. */
class SiteController extends Controller
{
    public function home(): View
    {
        $plans = $this->plans();
        $name = PlatformSetting::read('platform_name');

        return view('site.home', ['plans' => $plans, 'slides' => \App\Models\SiteSlide::where('is_active', 1)->orderBy('sort_order')->orderBy('id')->get(), 'schema' => [
            SeoController::softwareSchema($plans, $name, PlatformSetting::read('currency'), 'POS and business management software for Uganda, for restaurants, bars and shops: sales, stock, mobile money, online orders and reports.'),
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
        // What the visitor told us on /start (or a page for their kind of business): kind, goal and problem.
        $kind = BusinessKind::exists($request->string('type')->toString()) ? $request->string('type')->toString() : null;
        $goal = array_key_exists($request->string('need')->toString(), config('gokatale.goals')) ? $request->string('need')->toString() : null;
        $problem = config('gokatale.problems')[$request->string('problem')->toString()] ?? null;
        $paid = $plans->firstWhere('is_recommended', 'Yes') ?? $plans->first(fn ($p) => ! $p->isFree());
        $free = $plans->first(fn ($p) => $p->isFree());
        // Their problem needs a paid plan's features: start on its free trial. Otherwise the free plan does the job.
        $default = (($goal || $kind) && empty($problem['paid']) ? ($free ?? $paid) : ($paid ?? $free))?->id;

        return view('site.signup', [
            'plans' => $plans,
            'selectedPlan' => (int) $request->query('plan', $default),
            'countries' => SignupRequest::COUNTRIES,
            'groups' => BusinessKind::groups(),
            'kind' => $kind,
            'goal' => $goal,
            'problem' => $problem,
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
            $by = DB::table('tbl_companies')->where('slug', $ref)->where('id', '!=', 1)->where('id', '!=', $company->id)->value('id');
            if ($by) $company->forceFill(['gk_referred_by' => $by])->save();
        }
        Lead::signedUp($request, $company);
        dispatch(fn () => app(AutoMessages::class)->welcome($company->fresh()))->afterResponse();

        // Lets this browser open the new account once, without typing the password again (open()).
        $request->session()->put('gk_first_login', ['user' => $r['user']->id, 'company' => $company->id, 'until' => now()->addMinutes(30)->timestamp]);

        return redirect()->route('welcome')->with('welcome', [
            'slug' => $r['company']->slug,
            'email' => $r['user']->email_address,
            'business' => $r['company']->business_name,
            'type' => BusinessKind::label($r['type']),
            'retail' => BusinessKind::isRetail($r['type']),
            'goal' => $company->gk_goal,
            'free' => $company->subscription_status === 'free',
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

    /** "Open my account" on the welcome page: signs the new owner in through a one-time link, or shows the login page. */
    public function open(Request $request): RedirectResponse
    {
        $new = $request->session()->pull('gk_first_login');
        $outlet = $new && $new['until'] >= now()->timestamp
            ? DB::table('tbl_outlets')->where('company_id', $new['company'])->where('del_status', 'Live')->orderBy('id')->value('id') : null;
        if (! $outlet) {
            return redirect('Authentication/index');
        }
        $token = bin2hex(random_bytes(32));
        DB::table('gk_impersonations')->insert(['token_hash' => hash('sha256', $token), 'admin_user_id' => $outlet, 'company_id' => $new['company'],
            'target_user_id' => $new['user'], 'reason' => 'signup', 'ip' => $request->ip(),
            'created_at' => DB::raw('NOW()'), 'expires_at' => DB::raw('NOW() + INTERVAL 2 MINUTE')]);

        return redirect('Authentication/first_login/'.$token.'?next=setup');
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
