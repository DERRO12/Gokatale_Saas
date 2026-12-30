<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\Messaging\EgoSms;
use App\Services\Messaging\PlatformMailer;
use App\Services\Messaging\TwilioWhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * "Forgot password?" for back-office users (restaurant owners and admins): a 6-digit code goes to the
 * account's email and phone (SMS, or WhatsApp when set up); with it they choose a new password.
 * Codes last 15 minutes, allow 5 tries, and only the newest code works. The page never says whether an
 * account exists, so it cannot be used to find out who has an account.
 */
class PasswordResetController extends Controller
{
    private const MINUTES = 15;

    private const TRIES = 5;

    public function form(): View
    {
        return view('site.reset.ask', ['canSend' => $this->canSend()]);
    }

    public function send(Request $request, PlatformMailer $mailer, EgoSms $sms, TwilioWhatsApp $wa): RedirectResponse
    {
        if (! $this->canSend()) {
            return redirect()->route('password.request')->withInput();   // the page says how to get help instead
        }
        $login = trim((string) $request->validate(['login' => ['required', 'string', 'max:120']])['login']);
        $sentTo = [];
        foreach ($this->users($login) as $u) {
            if (DB::table('gk_password_resets')->where('user_id', $u->id)->where('created_at', '>', now()->subMinute())->exists()) {
                $sentTo = ['a moment ago'];   // one code a minute for each account
                continue;
            }
            $code = (string) random_int(100000, 999999);
            $name = PlatformSetting::read('platform_name') ?: 'Gokatale POS';
            $text = "Your {$name} password reset code is {$code}. It works for ".self::MINUTES.' minutes. If you did not ask for it, ignore this message.';
            $to = [];
            if (filter_var($u->email_address, FILTER_VALIDATE_EMAIL) && $mailer->working()
                && $mailer->send($u->email_address, "{$name}: your password reset code", '<p>Hello '.e($u->full_name).',</p><p>Your password reset code is:</p><p style="font-size:28px;font-weight:800;letter-spacing:6px">'.$code.'</p><p>Type it on the reset page within '.self::MINUTES.' minutes. If you did not ask to reset your password, ignore this email: your password stays the same.</p>') === null) {
                $to[] = $this->mask($u->email_address);
            }
            if ($phone = EgoSms::normalise($u->phone, $u->country ?: 'Uganda')) {
                if ($sms->configured() && $sms->send([['number' => $phone, 'message' => $text]])['ok']) {
                    $to[] = 'SMS to '.$this->mask($phone);
                } elseif ($wa->configured() && ($wa->send('+'.$phone, $text)['ok'] ?? false)) {
                    $to[] = 'WhatsApp to '.$this->mask($phone);
                }
            }
            if ($to) {
                DB::table('gk_password_resets')->where('user_id', $u->id)->whereNull('used_at')->update(['used_at' => now()]);   // older codes stop working
                DB::table('gk_password_resets')->insert(['user_id' => $u->id, 'code_hash' => password_hash($code, PASSWORD_DEFAULT), 'sent_to' => implode(', ', $to),
                    'ip' => $request->ip(), 'created_at' => now(), 'expires_at' => now()->addMinutes(self::MINUTES)]);
                $sentTo = array_merge($sentTo, $to);
            }
        }
        session(['gk_reset_login' => $login]);

        return redirect()->route('password.code');
    }

    public function codeForm(): View|RedirectResponse
    {
        if (! session('gk_reset_login')) return redirect()->route('password.request');

        return view('site.reset.code', ['login' => session('gk_reset_login'), 'minutes' => self::MINUTES]);
    }

    public function reset(Request $request, PlatformMailer $mailer): View|RedirectResponse
    {
        $login = (string) session('gk_reset_login');
        if ($login === '') return redirect()->route('password.request');
        $in = $request->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:25', 'confirmed', 'regex:/[A-Za-z]/', 'regex:/\d/'],
        ], ['password.regex' => 'Use letters and numbers in the new password.', 'password.max' => 'The password can be at most 25 characters.']);

        $ids = $this->users($login)->pluck('id');
        $rows = DB::table('gk_password_resets')->whereIn('user_id', $ids)->whereNull('used_at')->where('expires_at', '>', now())->where('attempts', '<', self::TRIES)->get();
        $hit = null;
        foreach ($rows as $r) {
            if (password_verify($in['code'], $r->code_hash)) { $hit = $r; break; }
        }
        if (! $hit) {
            foreach ($rows as $r) DB::table('gk_password_resets')->where('id', $r->id)->increment('attempts');

            return back()->withErrors(['code' => $rows->isEmpty()
                ? 'This code has expired or was used too many times. Ask for a new code.'
                : 'That code is not right. Check the newest message and try again.']);
        }
        DB::table('gk_password_resets')->where('user_id', $hit->user_id)->whereNull('used_at')->update(['used_at' => now()]);
        DB::table('tbl_users')->where('id', $hit->user_id)->update(['password' => gk_password_hash($in['password'])]);
        DB::table('gk_api_tokens')->where('user_id', $hit->user_id)->whereNull('revoked_at')->update(['revoked_at' => now()]);   // the apps ask for the new password; unsent sales stay on the till
        $k = 'user_id|s:'.strlen((string) $hit->user_id).':"'.$hit->user_id.'";';
        DB::table('tbl_sessions')->where(fn ($w) => $w->where('data', 'like', $k.'%')->orWhere('data', 'like', '%;'.$k.'%'))->delete();   // signs the account out on other devices
        $u = DB::table('tbl_users')->where('id', $hit->user_id)->first(['full_name', 'email_address']);
        if ($u && filter_var($u->email_address, FILTER_VALIDATE_EMAIL) && $mailer->working()) {
            $mailer->send($u->email_address, 'Your password was changed', '<p>Hello '.e($u->full_name).',</p><p>The password of your account was just changed with a reset code. If this was not you, contact support right away.</p>');
        }
        session()->forget('gk_reset_login');

        return view('site.reset.done');
    }

    /** Live back-office users whose email or phone matches (a phone can belong to more than one business). */
    private function users(string $login)
    {
        $q = DB::table('tbl_users as u')->join('tbl_companies as c', 'c.id', '=', 'u.company_id')
            ->where('u.del_status', 'Live')->where('c.del_status', 'Live')->where('u.company_id', '>', 1)
            ->select('u.id', 'u.full_name', 'u.email_address', 'u.phone', 'c.country');
        if (str_contains($login, '@')) {
            return $q->where('u.email_address', $login)->limit(5)->get();
        }
        $d = preg_replace('/\D/', '', $login);
        if (strlen($d) < 9) return collect();

        return $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(u.phone, ' ', ''), '+', ''), '-', ''), '(', '') LIKE ?", ['%'.substr($d, -9)])->limit(5)->get();
    }

    private function mask(string $v): string
    {
        if (str_contains($v, '@')) {
            [$a, $b] = explode('@', $v, 2);

            return mb_substr($a, 0, 2).str_repeat('•', max(2, mb_strlen($a) - 2)).'@'.$b;
        }

        return substr($v, 0, 3).str_repeat('•', max(2, strlen($v) - 6)).substr($v, -3);
    }

    private function canSend(): bool
    {
        return app(PlatformMailer::class)->working() || app(EgoSms::class)->configured() || app(TwilioWhatsApp::class)->configured();
    }
}
