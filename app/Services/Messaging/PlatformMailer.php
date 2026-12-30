<?php

namespace App\Services\Messaging;

use App\Models\PlatformSetting;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Email from the platform to restaurants, through the Gmail account (or any SMTP server) set in
 * Platform settings. Gmail needs 2-step verification and an app password, not the normal one.
 */
class PlatformMailer
{
    public function configured(): bool
    {
        return PlatformSetting::read('smtp_username', '') !== '' && PlatformSetting::readSecret('smtp_password') !== '';
    }

    /** Emails can go out now: details are saved and the mail server answers. */
    public function working(): bool
    {
        return $this->configured() && $this->reachable();
    }

    /**
     * Whether the mail server's port is open from here, remembered for 10 minutes. Hosting companies block these ports;
     * without this check every email would keep a page or the evening job waiting until it times out.
     */
    public function reachable(bool $again = false): bool
    {
        if (app()->runningUnitTests()) {
            return Cache::get('gk.mail.reachable', true);
        }
        $host = (string) PlatformSetting::read('smtp_host', 'smtp.gmail.com');
        $port = (int) PlatformSetting::read('smtp_port', '587');
        $key = 'gk.mail.reachable.'.md5("$host:$port");
        if ($again) {
            Cache::forget($key);
        }

        return (bool) Cache::remember($key, 600, function () use ($host, $port) {
            $s = @fsockopen($host, $port, $no, $why, 5);
            if ($s) {
                fclose($s);
            }

            return $s ? 1 : 0;
        });
    }

    /**
     * Sends one email; returns null when sent, or the reason it failed.
     * $files: [[bytes, file name], ...] attached (PDF receipts, invoices...). $replyTo / $fromName: a business sending its own paperwork.
     */
    public function send(string $to, string $subject, string $body, array $files = [], ?string $replyTo = null, ?string $fromName = null): ?string
    {
        if (! $this->configured()) {
            return 'Email is not set up in Platform settings.';
        }
        if (! $this->reachable()) {
            return 'The mail server cannot be reached from this server, so the email was not sent.';
        }
        try {
            $this->mailer()->send([], [], function (Message $m) use ($to, $subject, $body, $files, $replyTo, $fromName) {
                $m->to($to)->subject($subject)
                    ->html(view('emails.platform', ['body' => $body, 'subject' => $subject])->render())
                    ->text(strip_tags($body));
                if ($fromName) {
                    $m->from(config('mail.from.address'), $fromName);
                }
                foreach ($files as [$bytes, $name]) {
                    $m->attachData($bytes, $name, ['mime' => 'application/pdf']);
                }
                if ($reply = $replyTo ?: PlatformSetting::read('support_email', '')) {
                    $m->replyTo($reply);
                }
            });

            return null;
        } catch (\Throwable $e) {
            return mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 250);
        }
    }

    private function mailer()
    {
        $username = PlatformSetting::read('smtp_username');
        $port = (int) PlatformSetting::read('smtp_port', '587');
        config([
            'mail.mailers.platform' => [
                'transport' => 'smtp',
                'scheme' => $port === 465 ? 'smtps' : 'smtp',
                'host' => PlatformSetting::read('smtp_host', 'smtp.gmail.com'),
                'port' => $port,
                'username' => $username,
                'password' => PlatformSetting::readSecret('smtp_password'),
                'timeout' => 30,
            ],
            'mail.from' => ['address' => $username, 'name' => PlatformSetting::read('smtp_from_name', '') ?: PlatformSetting::read('platform_name')],
        ]);
        Mail::purge('platform');

        return Mail::mailer('platform');
    }
}
