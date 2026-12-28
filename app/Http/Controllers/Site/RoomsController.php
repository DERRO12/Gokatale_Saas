<?php

namespace App\Http\Controllers\Site;

use App\Exceptions\HotelException;
use App\Http\Controllers\Controller;
use App\Services\Hotel;
use App\Services\Messaging\TwilioWhatsApp;
use App\Services\WhatsAppOrders as WA;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Public page where a guest picks dates, sees the free rooms with prices and asks for one: gokatale.tech/rooms/<hotel>. */
class RoomsController extends Controller
{
    /** @return array{0: object, 1: list<array{0: Hotel, 1: object}>} the business and each branch that has rooms */
    private function find(string $slug): array
    {
        $company = DB::table('tbl_companies')->where('slug', $slug)->where('del_status', 'Live')->where('id', '!=', 1)->first();
        abort_unless($company && $company->gk_hotel_online && (int) $company->is_active === 1 && $company->is_block_all_user !== 'Yes' && Hotel::enabled($company), 404);
        $hotels = DB::table('tbl_outlets')->where('company_id', $company->id)->where('del_status', 'Live')->orderBy('id')->get()
            ->map(fn ($o) => [new Hotel($company, (int) $o->id), $o])->filter(fn ($h) => $h[0]->rooms()->isNotEmpty())->values()->all();
        abort_unless($hotels, 404);

        return [$company, $hotels];
    }

    public function show(Request $r, string $slug): View
    {
        [$company, $hotels] = $this->find($slug);
        $error = null;
        try {
            [$arrival, $departure] = Hotel::dates($r->query('arrival', today()->toDateString()), $r->query('departure', today()->addDay()->toDateString()));
            if ($arrival < today()->toDateString()) throw new HotelException('The arrival date has already passed.');
        } catch (HotelException $e) {
            $error = $e->getMessage();
            [$arrival, $departure] = [today()->toDateString(), today()->addDay()->toDateString()];
        }
        $list = [];
        foreach ($hotels as [$h, $outlet]) {
            $free = $h->freeByType($arrival, $departure);
            $used = $h->rooms()->pluck('type_id')->flip();
            foreach ($h->types() as $type) {
                if (isset($used[$type->id])) $list[] = ['type' => $type, 'outlet' => $outlet, 'free' => $free[$type->id] ?? 0];
            }
        }

        return view('site.rooms', ['company' => $company, 'list' => $list, 'many' => count($hotels) > 1, 'arrival' => $arrival, 'departure' => $departure, 'nights' => Hotel::nights($arrival, $departure), 'dateError' => $error,
            'look' => WA::look($company), 'cur' => WA::currency($company), 'orders' => DB::table('tbl_outlets')->where('company_id', $company->id)->where('del_status', 'Live')->where('gk_wa_enabled', 1)->exists() ? WA::pageLink($company) : null]);
    }

    public function store(Request $r, string $slug): RedirectResponse
    {
        [$company, $hotels] = $this->find($slug);
        $d = $r->validate([
            'type_id' => ['required', 'integer'], 'arrival' => ['required', 'date_format:Y-m-d'], 'departure' => ['required', 'date_format:Y-m-d'], 'rooms' => ['required', 'integer', 'min:1', 'max:10'],
            'guest_name' => ['required', 'string', 'max:80'], 'guest_phone' => ['required', 'string', 'max:30', 'regex:/^[+\d\s()-]{9,}$/'], 'guest_email' => ['nullable', 'email', 'max:120'],
            'adults' => ['required', 'integer', 'min:1', 'max:40'], 'children' => ['nullable', 'integer', 'min:0', 'max:40'], 'notes' => ['nullable', 'string', 'max:300'],
            'website' => ['prohibited'],   // honeypot
        ], ['guest_phone.regex' => 'Please type a full phone number.', 'guest_name.required' => 'Please type your name.', 'type_id.required' => 'Please pick a room.']);
        foreach ($hotels as [$h, $outlet]) {
            if (isset($h->types()[$d['type_id']])) break;
        }
        try {
            $id = $h->request(['guest_name' => $d['guest_name'], 'guest_phone' => $d['guest_phone'], 'guest_email' => (string) ($d['guest_email'] ?? ''), 'adults' => $d['adults'], 'children' => (int) ($d['children'] ?? 0),
                'notes' => $d['notes'] ?? null, 'ip' => $r->ip()], $d['arrival'], $d['departure'], (int) $d['type_id'], (int) $d['rooms']);
        } catch (HotelException $e) {
            return back()->withInput()->withErrors(['type_id' => $e->getMessage()]);
        }
        $b = $h->booking($id);
        $type = $h->types()[$d['type_id']];
        $nights = Hotel::nights($b->arrival, $b->departure);
        $text = "*Room request {$b->ref}* for {$company->business_name}\n\n{$d['rooms']} x {$type->name}\nArriving: {$b->arrival}\nLeaving: {$b->departure} ($nights ".($nights === 1 ? 'night' : 'nights').")\nTotal: ".WA::money($company, $nights * $d['rooms'] * $type->price)
            ."\nGuests: ".($b->adults + $b->children)."\nName: {$b->guest_name}  Phone: {$b->guest_phone}".($b->notes ? "\nNote: {$b->notes}" : '');
        $to = WA::phone($outlet->gk_wa_number ?: ($outlet->phone ?: $company->phone));
        $wa = app(TwilioWhatsApp::class);
        if ($wa->configured() && $to !== '') {   // tell the hotel at once, even if the guest does not press Send
            dispatch(fn () => $wa->send($to, $text."\n\nOpen: ".url('hotel/bookings/'.$id)))->afterResponse();
        }

        return redirect()->route('rooms.public', $slug)->with('asked', ['ref' => $b->ref, 'wa' => $to !== '' ? "https://wa.me/$to?text=".rawurlencode($text) : null]);
    }
}
