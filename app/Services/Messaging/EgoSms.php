<?php

namespace App\Services\Messaging;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * EgoSMS (Pahappa) JSON API: https://developers.pahappa.com/docs/sending-sms/api-specs-and-usage/
 * One POST sends up to 1000 messages. The API answers HTTP 200 even on failure, so the
 * "Status" field decides. Credentials come from the super admin's platform settings.
 */
class EgoSms
{
    public const URL = 'https://comms.egosms.co/api/v1/json/';

    public const BATCH = 1000;

    public function configured(): bool
    {
        return PlatformSetting::read('egosms_username', '') !== '' && PlatformSetting::readSecret('egosms_password') !== '';
    }

    /**
     * @param  list<array{number: string, message: string}>  $messages  numbers already in 2567XXXXXXXX form
     * @return array{ok: bool, cost: ?float, ref: ?string, error: ?string}
     */
    public function send(array $messages): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'cost' => null, 'ref' => null, 'error' => 'EgoSMS is not set up in Platform settings.'];
        }
        $sender = PlatformSetting::read('egosms_sender_id', '') ?: 'EgoSMS';
        $data = array_map(fn ($m) => ['number' => $m['number'], 'message' => $m['message'], 'senderid' => $sender, 'priority' => 1], $messages);
        $res = $this->call(['method' => 'SendSms', 'msgdata' => $data]);

        return ($res['Status'] ?? '') === 'OK'
            ? ['ok' => true, 'cost' => isset($res['Cost']) ? (float) $res['Cost'] : null, 'ref' => $res['MsgFollowUpUniqueCode'] ?? null, 'error' => null]
            : ['ok' => false, 'cost' => null, 'ref' => null, 'error' => (string) ($res['Message'] ?? 'EgoSMS did not accept the request.')];
    }

    /** Account balance, or throws with EgoSMS's own message. */
    public function balance(): float
    {
        $res = $this->call(['method' => 'Balance']);
        if (($res['Status'] ?? '') !== 'OK') {
            throw new RuntimeException((string) ($res['Message'] ?? 'EgoSMS did not answer.'));
        }

        return (float) $res['Balance'];
    }

    /**
     * International number without + or 00, using the restaurant's country for local numbers
     * (0772 123456 in Uganda becomes 256772123456). Null when it cannot be a phone number.
     */
    public static function normalise(?string $phone, ?string $country = 'Uganda'): ?string
    {
        $codes = ['Uganda' => '256', 'Kenya' => '254', 'Tanzania' => '255', 'Rwanda' => '250', 'South Sudan' => '211', 'DR Congo' => '243', 'Burundi' => '257'];
        $raw = trim((string) $phone);
        $d = preg_replace('/\D/', '', $raw);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($raw, '+')) {
            $n = $d;
        } elseif (str_starts_with($d, '00')) {
            $n = substr($d, 2);
        } elseif (str_starts_with($d, '0')) {
            $n = ($codes[$country] ?? '256').substr($d, 1);
        } elseif (strlen($d) === 9) {
            $n = ($codes[$country] ?? '256').$d;
        } else {
            $n = $d;
        }

        return strlen($n) >= 10 && strlen($n) <= 15 ? $n : null;
    }

    private function call(array $body): array
    {
        $body['userdata'] = ['username' => PlatformSetting::read('egosms_username', ''), 'password' => PlatformSetting::readSecret('egosms_password')];
        try {
            return (array) Http::acceptJson()->asJson()->timeout(30)->retry(2, 500, throw: false)->post(self::URL, $body)->json();
        } catch (\Throwable $e) {
            return ['Status' => 'Failed', 'Message' => 'Could not reach EgoSMS: '.$e->getMessage()];
        }
    }
}
