<?php

namespace App\Services\Messaging;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp messages through Twilio's Messages API, sent from the platform's WhatsApp sender
 * (the Sandbox number while testing, or an approved sender). Credentials are the super admin's.
 *
 * WhatsApp rule: a free-form message reaches a person only within 24 hours of their last message
 * to this sender (the Sandbox also needs them to have sent "join <code>"). Otherwise Twilio returns
 * error 63016 and an approved template is needed; the error is passed back as it is.
 */
class TwilioWhatsApp
{
    public function configured(): bool
    {
        return PlatformSetting::read('twilio_sid', '') !== '' && PlatformSetting::readSecret('twilio_token') !== ''
            && PlatformSetting::read('twilio_whatsapp_from', '') !== '';
    }

    /** @return array{ok: bool, ref: ?string, error: ?string} */
    public function send(string $to, string $body): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'ref' => null, 'error' => 'WhatsApp (Twilio) is not set up in Platform settings.'];
        }
        $sid = trim((string) PlatformSetting::read('twilio_sid'));
        $from = '+'.preg_replace('/\D/', '', (string) PlatformSetting::read('twilio_whatsapp_from'));
        $to = '+'.preg_replace('/\D/', '', $to);
        try {
            $r = Http::asForm()->timeout(20)->withBasicAuth($sid, PlatformSetting::readSecret('twilio_token'))
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'From' => 'whatsapp:'.$from, 'To' => 'whatsapp:'.$to, 'Body' => mb_substr($body, 0, 1600),
                ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'ref' => null, 'error' => 'Could not reach Twilio: '.$e->getMessage()];
        }
        if ($r->successful()) {
            return ['ok' => true, 'ref' => $r->json('sid'), 'error' => null];
        }

        return ['ok' => false, 'ref' => null, 'error' => 'Twilio '.($r->json('code') ?: $r->status()).': '.($r->json('message') ?: 'request refused')];
    }

    /** Account name, to check the SID and token; throws with Twilio's message. */
    public function check(): string
    {
        $sid = trim((string) PlatformSetting::read('twilio_sid'));
        $r = Http::timeout(20)->withBasicAuth($sid, PlatformSetting::readSecret('twilio_token'))->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}.json");
        if (! $r->successful()) {
            throw new \RuntimeException((string) ($r->json('message') ?: 'Twilio refused the SID or token.'));
        }

        return (string) $r->json('friendly_name');
    }
}
