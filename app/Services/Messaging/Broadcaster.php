<?php

namespace App\Services\Messaging;

use App\Models\Company;
use App\Models\PlatformSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends a message to a group of restaurants by email, SMS or both, fills in each restaurant's
 * details, and logs every recipient in gk_messages. SMS goes to EgoSMS in batches of 1000.
 */
class Broadcaster
{
    public const AUDIENCES = [
        'all' => 'All restaurants',
        'active' => 'Paying restaurants',
        'trial' => 'Restaurants on trial',
        'free' => 'Restaurants on the free plan',
        'expiring' => 'Renewal due in the next 7 days',
        'expired' => 'Expired restaurants',
        'suspended' => 'Suspended restaurants',
        'one' => 'One restaurant',
    ];

    public const PLACEHOLDERS = ['{owner}', '{business}', '{code}', '{ends}', '{days_left}', '{plan}', '{support_phone}'];

    public function __construct(private PlatformMailer $mailer, private EgoSms $sms) {}

    public function audience(string $audience, ?int $companyId = null): Builder
    {
        $q = Company::tenants()->with('plan:id,plan_name');

        return match ($audience) {
            'active', 'trial', 'free', 'expired', 'suspended' => $q->where('subscription_status', $audience),
            'expiring' => $q->whereIn('subscription_status', ['active', 'trial'])
                ->whereBetween('subscription_ends_at', [today()->toDateString(), today()->addDays(7)->toDateString()]),
            'one' => $q->whereKey($companyId ?? 0),
            default => $q,
        };
    }

    /**
     * @param  iterable<Company>  $companies
     * @return array{email_sent: int, email_failed: int, sms_sent: int, sms_failed: int, skipped: int, cost: float, errors: list<string>}
     */
    public function send(iterable $companies, array $channels, string $subject, string $body, string $kind = 'broadcast', ?int $sentBy = null): array
    {
        $batch = (string) Str::ulid();
        $r = ['email_sent' => 0, 'email_failed' => 0, 'sms_sent' => 0, 'sms_failed' => 0, 'wa_sent' => 0, 'wa_failed' => 0, 'skipped' => 0, 'cost' => 0.0, 'errors' => []];
        $smsQueue = [];

        foreach ($companies as $c) {
            $text = $this->fill($body, $c);
            if (in_array('email', $channels, true)) {
                if (! filter_var($c->owner_email, FILTER_VALIDATE_EMAIL)) {
                    $r['skipped']++;
                } else {
                    $error = $this->mailer->send($c->owner_email, $this->fill($subject, $c), nl2br(e($text)));
                    $this->log($batch, $c->id, 'email', $c->owner_email, $this->fill($subject, $c), $text, $kind, $error, null, null, $sentBy);
                    $error ? $r['email_failed']++ : $r['email_sent']++;
                    if ($error) {
                        $r['errors'][] = $error;
                    }
                }
            }
            if (in_array('whatsapp', $channels, true)) {
                $number = EgoSms::normalise($c->owner_phone, $c->country);
                if (! $number) {
                    $r['skipped']++;
                } else {
                    $res = app(TwilioWhatsApp::class)->send($number, $text);
                    $this->log($batch, $c->id, 'whatsapp', $number, null, $text, $kind, $res['error'], null, $res['ref'], $sentBy);
                    $res['ok'] ? $r['wa_sent']++ : $r['wa_failed']++;
                    if (! $res['ok']) {
                        $r['errors'][] = $res['error'];
                    }
                }
            }
            if (in_array('sms', $channels, true)) {
                $number = EgoSms::normalise($c->owner_phone, $c->country);
                $number ? $smsQueue[] = ['company' => $c->id, 'number' => $number, 'message' => $text] : $r['skipped']++;
            }
        }

        foreach (array_chunk($smsQueue, EgoSms::BATCH) as $chunk) {
            $res = $this->sms->send(array_map(fn ($m) => ['number' => $m['number'], 'message' => $m['message']], $chunk));
            foreach ($chunk as $i => $m) {
                // EgoSMS reports one cost for the batch; it is kept on the first row.
                $this->log($batch, $m['company'], 'sms', $m['number'], null, $m['message'], $kind, $res['error'], $i === 0 ? $res['cost'] : null, $res['ref'], $sentBy);
            }
            $res['ok'] ? $r['sms_sent'] += count($chunk) : $r['sms_failed'] += count($chunk);
            $r['cost'] += (float) $res['cost'];
            if (! $res['ok']) {
                $r['errors'][] = $res['error'];
            }
        }
        $r['errors'] = array_values(array_unique($r['errors']));

        return $r;
    }

    public function fill(string $text, Company $c): string
    {
        $ends = $c->subscription_ends_at;

        return strtr($text, [
            '{owner}' => (string) Str::of((string) $c->owner_name)->before(' ') ?: 'there',
            '{business}' => (string) $c->business_name,
            '{code}' => (string) $c->slug,
            '{ends}' => $ends ? $ends->format('j M Y') : '',
            '{days_left}' => $ends ? (string) max(0, today()->diffInDays($ends, false)) : '',
            '{plan}' => (string) $c->plan?->plan_name,
            '{support_phone}' => (string) (PlatformSetting::read('support_phone', '') ?: PlatformSetting::read('support_whatsapp', '')),
        ]);
    }

    private function log(string $batch, ?int $companyId, string $channel, string $to, ?string $subject, string $body, string $kind, ?string $error, ?float $cost, ?string $ref, ?int $by): void
    {
        DB::table('gk_messages')->insert([
            'batch_id' => $batch, 'company_id' => $companyId, 'channel' => $channel, 'recipient' => mb_substr($to, 0, 150),
            'subject' => $subject ? mb_substr($subject, 0, 200) : null, 'body' => $body, 'kind' => $kind,
            'status' => $error ? 'failed' : 'sent', 'error' => $error ? mb_substr($error, 0, 255) : null,
            'cost' => $cost, 'provider_ref' => $ref, 'sent_by' => $by, 'created_at' => now(),
        ]);
    }
}
