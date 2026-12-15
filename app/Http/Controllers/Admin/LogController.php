<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Super admin > Logs: who visited the website and back office, what was changed and by whom, and platform events. */
class LogController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['visits', 'actions', 'events'], true) ? $request->query('tab') : 'overview';
        $from = $this->day($request->query('from'), now()->subDays(6));
        $to = $this->day($request->query('to'), now());
        if ($to < $from) [$from, $to] = [$to, $from];
        $range = [$from.' 00:00:00', $to.' 23:59:59'];
        $bots = $request->boolean('bots');
        $area = in_array($request->query('area'), ['site', 'office', 'superadmin'], true) ? $request->query('area') : '';
        $q = trim((string) $request->query('q', ''));
        $company = $request->integer('company') ?: null;
        $names = DB::table('tbl_companies')->pluck('business_name', 'id');
        $data = compact('tab', 'from', 'to', 'bots', 'area', 'q', 'company', 'names');

        $base = DB::table('gk_activity')->whereBetween('created_at', $range);
        if (! $bots) $base->where('is_bot', 0);
        if ($area) $base->where('area', $area);
        if ($company) $base->where('company_id', $company);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $base->where(fn ($w) => $w->where('path', 'like', $like)->orWhere('ip', 'like', $like)->orWhere('user_name', 'like', $like)->orWhere('referrer', 'like', $like)->orWhere('what', 'like', $like)->orWhere('detail', 'like', $like));
        }

        if ($tab === 'overview') {
            $visits = (clone $base)->where('kind', 'visit');
            $data['stats'] = [
                'Page views' => (clone $visits)->count(),
                'Visitors (different devices)' => (clone $visits)->distinct()->count(DB::raw("CONCAT(ip, '|', agent)")),
                'Website visitors' => (clone $visits)->where('area', 'site')->distinct()->count(DB::raw("CONCAT(ip, '|', agent)")),
                'People signed in' => (clone $base)->whereNotNull('user_id')->where('area', 'office')->distinct()->count('user_id'),
                'Businesses active' => (clone $base)->whereNotNull('company_id')->where('area', 'office')->distinct()->count('company_id'),
                'Changes saved' => (clone $base)->where('kind', 'action')->count(),
            ];
            $data['days'] = (clone $visits)->selectRaw('DATE(created_at) d, COUNT(*) views, COUNT(DISTINCT CONCAT(ip, "|", agent)) people')->groupBy('d')->orderBy('d')->get();
            $data['topPages'] = (clone $visits)->where('area', 'site')->selectRaw('path, COUNT(*) n')->groupBy('path')->orderByDesc('n')->limit(12)->get();
            $data['topOffice'] = (clone $visits)->where('area', 'office')->selectRaw('path, COUNT(*) n')->groupBy('path')->orderByDesc('n')->limit(12)->get();
            $data['referrers'] = (clone $visits)->whereNotNull('referrer')->selectRaw('referrer, COUNT(*) n')->groupBy('referrer')->orderByDesc('n')->limit(10)->get();
            $data['countries'] = (clone $visits)->whereNotNull('country')->selectRaw('country, COUNT(DISTINCT CONCAT(ip, "|", agent)) n')->groupBy('country')->orderByDesc('n')->limit(10)->get();
            $data['busy'] = (clone $base)->whereNotNull('company_id')->where('area', 'office')->selectRaw('company_id, COUNT(*) n, COUNT(DISTINCT user_id) users, MAX(created_at) last')->groupBy('company_id')->orderByDesc('n')->limit(10)->get();
            $data['botViews'] = DB::table('gk_activity')->whereBetween('created_at', $range)->where('is_bot', 1)->count();
        } elseif ($tab === 'visits' || $tab === 'actions') {
            $data['rows'] = (clone $base)->where('kind', $tab === 'visits' ? 'visit' : 'action')->orderByDesc('id')->paginate(50)->withQueryString();
        } else {
            $events = collect();
            foreach (DB::table('gk_account_events')->whereBetween('created_at', $range)->orderByDesc('id')->limit(300)->get() as $e) {
                $events->push(['at' => $e->created_at, 'what' => ucfirst(str_replace('_', ' ', $e->action)), 'company' => $e->company_id, 'by' => $e->admin_user_id ? 'Super admin #'.$e->admin_user_id : 'System', 'note' => $e->reason]);
            }
            foreach (DB::table('gk_impersonations')->whereBetween('created_at', $range)->orderByDesc('id')->limit(300)->get() as $e) {
                $events->push(['at' => $e->created_at, 'what' => 'Support login'.($e->used_at ? '' : ' (link not used)'), 'company' => $e->company_id, 'by' => 'Super admin #'.$e->admin_user_id, 'note' => trim(($e->reason ?? '').' · IP '.$e->ip, ' ·')]);
            }
            foreach (DB::table('tbl_companies')->where('id', '>', 1)->whereBetween('created_date', $range)->get(['id', 'created_date', 'owner_name', 'owner_phone']) as $c) {
                $events->push(['at' => $c->created_date, 'what' => 'New business signed up', 'company' => $c->id, 'by' => $c->owner_name, 'note' => $c->owner_phone]);
            }
            $data['events'] = $events->sortByDesc('at')->values()->take(500);
        }
        $data['companies'] = DB::table('tbl_companies')->where('id', '>', 1)->where('del_status', 'Live')->orderBy('business_name')->get(['id', 'business_name']);

        return view('admin.logs', $data);
    }

    private function day(?string $v, \Illuminate\Support\Carbon $default): string
    {
        return $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $default->toDateString();
    }
}
