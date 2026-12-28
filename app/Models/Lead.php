<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** What a website visitor said they need on /start, where they came from, the business they became, and a WhatsApp number if they left one to be contacted. */
class Lead extends Model
{
    protected $table = 'gk_leads';

    protected $guarded = ['id'];

    protected $casts = ['contacted_at' => 'datetime'];

    /** One row per visit: answering again changes the same row. */
    public static function answer(Request $request, array $answers): void
    {
        $lead = static::find((int) $request->session()->get('gk_lead')) ?? new static;
        if ($lead->company_id) {
            $lead = new static;   // the earlier answers already became a business
        }
        $lead->fill($answers + ['source' => $request->session()->get('gk_source'), 'country' => self::visitorCountry($request)])->save();
        $request->session()->put('gk_lead', $lead->id);
    }

    /** The visitor asked us to write to them on WhatsApp. */
    public static function contact(Request $request, string $name, string $phone, array $answers): void
    {
        $lead = static::whereNull('company_id')->find((int) $request->session()->get('gk_lead')) ?? new static;
        $lead->fill($answers + ['contact_name' => $name, 'contact_phone' => $phone, 'contacted_at' => null,
            'source' => $lead->source ?? $request->session()->get('gk_source'), 'country' => $lead->country ?? self::visitorCountry($request)])->save();
        $request->session()->put('gk_lead', $lead->id);
    }

    /** Ties the visit's answers to the new business; a sign-up without answers gets a row too, so sources add up. */
    public static function signedUp(Request $request, Company $company): void
    {
        $lead = static::whereNull('company_id')->find((int) $request->session()->pull('gk_lead')) ?? new static;
        $source = $lead->source ?? $request->session()->get('gk_source');
        $lead->fill(['company_id' => $company->id, 'goal' => $company->gk_goal, 'business_kind' => $company->gk_business_kind,
            'source' => $source, 'country' => $lead->country ?? self::visitorCountry($request)])->save();
        $company->forceFill(['gk_source' => $source])->save();
    }

    private static function visitorCountry(Request $request): ?string
    {
        $c = (string) $request->header('CF-IPCountry');

        return preg_match('/^[A-Z]{2}$/', $c) ? $c : null;
    }
}
