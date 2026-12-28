<?php

namespace App\Http\Controllers\Restaurant;

use App\Exceptions\HotelException;
use App\Http\Controllers\Controller;
use App\Services\Hotel;
use App\Services\Paperwork;
use App\Services\WhatsAppOrders;
use App\Support\Pdf;
use App\Support\Tenant;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Rooms: the front desk, the room calendar, bookings with the guest's bill, rooms and prices, and the hotel report. */
class HotelController extends Controller
{
    private function hotel(Tenant $t): Hotel
    {
        abort_unless($t->isHotel(), 404);
        $outlet = $t->outletId ?: (int) DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('del_status', 'Live')->orderBy('id')->value('id');

        return new Hotel($t->company, $outlet);
    }

    /** Runs a change; a problem comes back as a message on the same page. */
    private function attempt(\Closure $do, string $ok, ?string $to = null): RedirectResponse
    {
        try {
            $do();
        } catch (HotelException $e) {
            return back()->withInput()->withErrors(['hotel' => $e->getMessage()]);
        }

        return ($to ? redirect($to) : back())->with('ok', $ok);
    }

    private function base(Tenant $t, Hotel $h): array
    {
        return ['cur' => $t->company->currency ?: 'UGX', 'can' => ['add' => $t->can('add', 900), 'update' => $t->can('update', 900), 'delete' => $t->can('delete', 900)], 'today' => today()->toDateString()];
    }

    private function list(Hotel $h)
    {
        return DB::table('gk_bookings as b')->where('b.company_id', $h->company->id)->where('b.outlet_id', $h->outletId)
            ->select('b.*')->selectSub(DB::table('gk_booking_rooms as br')->leftJoin('gk_rooms as r', 'r.id', '=', 'br.room_id')->leftJoin('gk_room_types as t', 't.id', '=', 'br.type_id')
                ->whereColumn('br.booking_id', 'b.id')->selectRaw("GROUP_CONCAT(COALESCE(r.number, t.name) ORDER BY br.id SEPARATOR ', ')"), 'rooms');
    }

    public function desk(Tenant $t): View|RedirectResponse
    {
        $h = $this->hotel($t);
        $rooms = $h->rooms();
        if ($rooms->isEmpty()) {
            return redirect()->route('hotel.rooms');
        }
        $today = today()->toDateString();
        $now = [];   // room id => the booking on it today
        foreach (DB::table('gk_booking_rooms as br')->join('gk_bookings as b', 'b.id', '=', 'br.booking_id')->where('b.company_id', $t->company->id)->where('b.outlet_id', $h->outletId)
            ->where(fn ($q) => $q->where('b.status', 'in')->orWhere(fn ($w) => $w->where('b.status', 'booked')->where('b.arrival', '<=', $today)->where('b.departure', '>', $today)))
            ->orderByRaw("b.status = 'in'")->get(['br.room_id', 'b.id', 'b.status', 'b.guest_name', 'b.arrival', 'b.departure']) as $r) {
            $now[$r->room_id] = $r;   // a guest in the house wins over one who is still to arrive
        }

        return view('restaurant.hotel.desk', $this->base($t, $h) + [
            'rooms' => $rooms, 'now' => $now,
            'requests' => $this->list($h)->where('b.status', 'request')->orderBy('b.arrival')->get(),
            'arrivals' => $this->list($h)->where('b.status', 'booked')->where('b.arrival', '<=', $today)->orderBy('b.arrival')->get(),
            'departures' => $this->list($h)->where('b.status', 'in')->where('b.departure', '<=', $today)->orderBy('b.departure')->get(),
            'next' => $this->list($h)->where('b.status', 'booked')->where('b.arrival', '>', $today)->orderBy('b.arrival')->limit(8)->get(),
            'taken' => (float) DB::table('gk_booking_payments')->where('company_id', $t->company->id)->where('outlet_id', $h->outletId)->where('del_status', 'Live')->where('pay_date', $today)->sum('amount'),
        ]);
    }

    /** The till reads this every minute, so a guest who just checked in can be picked without opening the till again. */
    public function inHouse(Tenant $t): JsonResponse
    {
        $h = $this->hotel($t);
        $rows = $this->list($h)->where('b.status', 'in')->whereNotNull('b.customer_id')->orderBy('b.id')->get();

        return response()->json($rows->map(fn ($b) => ['customer' => (int) $b->customer_id, 'name' => $b->guest_name, 'phone' => $b->guest_phone, 'room' => $b->rooms]))->header('Cache-Control', 'no-store');
    }

    public function calendar(Request $r, Tenant $t): View|RedirectResponse
    {
        $h = $this->hotel($t);
        $rooms = $h->rooms();
        if ($rooms->isEmpty()) {
            return redirect()->route('hotel.rooms');
        }
        $from = $this->day($r->query('from'), today()->subDay()->toDateString());
        $days = 14;
        $to = CarbonImmutable::parse($from)->addDays($days)->toDateString();
        $bars = [];
        foreach (DB::table('gk_booking_rooms as br')->join('gk_bookings as b', 'b.id', '=', 'br.booking_id')->where('b.company_id', $t->company->id)->where('b.outlet_id', $h->outletId)
            ->whereIn('b.status', ['booked', 'in', 'out'])->where('b.arrival', '<', $to)->where('b.departure', '>', $from)->whereNotNull('br.room_id')->orderBy('b.arrival')
            ->get(['br.room_id', 'b.id', 'b.status', 'b.guest_name', 'b.arrival', 'b.departure', 'b.ref']) as $b) {
            $bars[$b->room_id][] = $b;
        }

        return view('restaurant.hotel.calendar', $this->base($t, $h) + ['rooms' => $rooms, 'bars' => $bars, 'from' => CarbonImmutable::parse($from), 'days' => $days]);
    }

    private function day(mixed $v, string $default): string
    {
        return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : $default;
    }

    public function bookings(Request $r, Tenant $t)
    {
        $h = $this->hotel($t);
        $q = trim((string) $r->query('q'));
        $status = array_key_exists((string) $r->query('status'), Hotel::STATUS) ? (string) $r->query('status') : '';
        $rows = $this->list($h)->when($status !== '', fn ($w) => $w->where('b.status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('b.ref', 'like', "%$q%")->orWhere('b.guest_name', 'like', "%$q%")->orWhere('b.guest_phone', 'like', "%$q%")->orWhere('b.id_number', 'like', "%$q%")
                ->orWhereExists(fn ($e) => $e->from('gk_booking_rooms as x')->join('gk_rooms as y', 'y.id', '=', 'x.room_id')->whereColumn('x.booking_id', 'b.id')->where('y.number', $q))))
            ->orderByDesc('b.arrival')->orderByDesc('b.id');
        if ($r->query('export') === 'xlsx') {
            $x = [['Booking', 'Status', 'Guest', 'Phone', 'Email', 'ID or passport', 'Nationality', 'Address', 'Car', 'Adults', 'Children', 'Rooms', 'Arrival', 'Departure', 'Total', 'Paid', 'Balance']];
            foreach ($rows->limit(2000)->get() as $b) {
                $bill = $h->bill($b);
                $x[] = [$b->ref, Hotel::STATUS[$b->status], $b->guest_name, $b->guest_phone, $b->guest_email, $b->id_number, $b->nationality, $b->address, $b->car, (int) $b->adults, (int) $b->children, $b->rooms, $b->arrival, $b->departure, $bill['total'], $bill['paid'], $bill['balance']];
            }

            return Xlsx::download('guests-'.today()->toDateString().'.xlsx', ['Guests' => $x]);
        }
        $page = $rows->paginate(50)->withQueryString();

        return view('restaurant.hotel.bookings', $this->base($t, $h) + ['rows' => $page, 'bills' => collect($page->items())->mapWithKeys(fn ($b) => [$b->id => $h->bill($b)]), 'q' => $q, 'status' => $status]);
    }

    public function create(Request $r, Tenant $t): View|RedirectResponse
    {
        return $this->form($r, $t, null);
    }

    public function edit(Request $r, Tenant $t, int $id): View|RedirectResponse
    {
        $b = $this->hotel($t)->booking($id);
        abort_unless(in_array($b->status, ['request', 'booked', 'in'], true), 403, 'This stay is closed, so it cannot be changed.');

        return $this->form($r, $t, $b);
    }

    private function form(Request $r, Tenant $t, ?object $b): View|RedirectResponse
    {
        $h = $this->hotel($t);
        if ($h->rooms()->isEmpty()) {
            return redirect()->route('hotel.rooms');
        }
        $arrival = $this->day(old('arrival', $r->query('arrival')), $b->arrival ?? today()->toDateString());
        $departure = $this->day(old('departure', $r->query('departure')), $b->departure ?? CarbonImmutable::parse($arrival)->addDay()->toDateString());
        if ($departure <= $arrival) {
            $departure = CarbonImmutable::parse($arrival)->addDay()->toDateString();
        }
        $free = $h->free($arrival, $departure, $b?->id);
        $picked = $b ? $h->bookingRooms($b->id) : collect();
        $rates = $picked->whereNotNull('room_id')->pluck('rate', 'room_id')->all();
        if ($b?->status === 'request') {   // suggest free rooms of the kind asked for
            foreach ($picked as $p) {
                $room = $free->first(fn ($f) => (int) $f->type_id === (int) $p->type_id && ! isset($rates[$f->id]));
                if ($room) $rates[$room->id] = $p->rate;
            }
        }
        if (! $b && $r->query('room')) {
            $rates[(int) $r->query('room')] = $free[(int) $r->query('room')]->rate ?? 0;
        }

        return view('restaurant.hotel.form', $this->base($t, $h) + ['b' => $b, 'arrival' => $arrival, 'departure' => $departure, 'free' => $free, 'rates' => $rates,
            'lost' => $picked->whereNotNull('room_id')->reject(fn ($p) => isset($free[$p->room_id])), 'nights' => Hotel::nights($arrival, $departure), 'methods' => $this->methods($t)]);
    }

    private function methods(Tenant $t)
    {
        return DB::table('tbl_payment_methods')->where('company_id', $t->company->id)->where('del_status', 'Live')->orderBy('order_by')->orderBy('id')->get(['id', 'name']);
    }

    private function guest(Request $r): array
    {
        $d = $r->validate([
            'guest_name' => ['required', 'string', 'max:80'], 'guest_phone' => ['nullable', 'string', 'max:30'], 'guest_email' => ['nullable', 'email', 'max:120'],
            'id_number' => ['nullable', 'string', 'max:60'], 'nationality' => ['nullable', 'string', 'max:60'], 'address' => ['nullable', 'string', 'max:190'], 'car' => ['nullable', 'string', 'max:30'],
            'adults' => ['required', 'integer', 'min:1', 'max:200'], 'children' => ['nullable', 'integer', 'min:0', 'max:200'], 'notes' => ['nullable', 'string', 'max:500'],
        ], ['guest_name.required' => 'Type the guest\'s name.']);
        $d['children'] = (int) ($d['children'] ?? 0);
        foreach (['guest_phone', 'guest_email', 'id_number', 'nationality', 'address', 'car'] as $k) $d[$k] = trim((string) ($d[$k] ?? ''));

        return $d;
    }

    private function pickedRooms(Request $r): array
    {
        $d = $r->validate(['room' => ['nullable', 'array', 'max:200'], 'room.*' => ['integer'], 'rate' => ['nullable', 'array'], 'rate.*' => ['nullable', 'numeric', 'min:0', 'max:999999999']]);
        $out = [];
        foreach ($d['room'] ?? [] as $id) $out[(int) $id] = (float) ($d['rate'][$id] ?? 0);

        return $out;
    }

    public function store(Request $r, Tenant $t): RedirectResponse
    {
        $h = $this->hotel($t);
        $guest = $this->guest($r);
        $rooms = $this->pickedRooms($r);
        $pay = $r->validate(['deposit' => ['nullable', 'numeric', 'min:0'], 'payment_method_id' => ['nullable', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)]]);
        $id = 0;
        try {
            DB::transaction(function () use (&$id, $h, $guest, $rooms, $pay, $r, $t) {
                $id = $h->save(null, $guest, $r->input('arrival'), $r->input('departure'), $rooms, $t->user->id);
                if ((float) ($pay['deposit'] ?? 0) > 0) {
                    if (empty($pay['payment_method_id'])) throw new HotelException('Pick how the deposit was paid.');
                    $h->pay($id, (float) $pay['deposit'], (int) $pay['payment_method_id'], today()->toDateString(), 'Deposit', $t->user);
                }
                if ($r->boolean('check_in')) $h->checkIn($id, $t->user->id);
            });
        } catch (HotelException $e) {
            return back()->withInput()->withErrors(['hotel' => $e->getMessage()]);
        }

        return redirect()->route('hotel.show', $id)->with('ok', $r->boolean('check_in') ? 'The guest is checked in.' : 'Booking saved.');
    }

    public function update(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        $guest = $this->guest($r);
        $rooms = $this->pickedRooms($r);

        return $this->attempt(fn () => $h->save($id, $guest, $r->input('arrival'), $r->input('departure'), $rooms, $t->user->id), 'Booking saved.', route('hotel.show', $id));
    }

    public function show(Tenant $t, int $id): View
    {
        $h = $this->hotel($t);
        $b = $h->booking($id);
        $phone = WhatsAppOrders::phone($b->guest_phone);
        $wa = fn (string $kind) => $phone !== '' ? 'https://wa.me/'.$phone.'?text='.rawurlencode($h->message($b, $kind)) : null;

        return view('restaurant.hotel.show', $this->base($t, $h) + ['b' => $b, 'bill' => $h->bill($b), 'methods' => $this->methods($t), 'open' => $b->status === 'in' ? $h->openOrders($b) : 0,
            'wa' => ['confirm' => $wa('confirm'), 'decline' => $wa('decline'), 'bill' => $wa('bill')],
            'stayed' => max(1, Hotel::nights($b->arrival, max($b->arrival, today()->toDateString())))]);
    }

    public function pdf(Request $r, Tenant $t, int $id)
    {
        [$bytes, $name] = Paperwork::stayPdf($this->hotel($t)->booking($id));

        return Pdf::response($bytes, $name, (bool) $r->query('download'));
    }

    public function act(Request $r, Tenant $t, int $id, string $action): RedirectResponse
    {
        $h = $this->hotel($t);
        abort_if($action === 'undo' && ! $t->can('delete', 900), 403, 'Your role does not allow this. Ask the owner.');

        return match ($action) {
            'confirm' => $this->attempt(fn () => $h->confirm($id), 'Booking confirmed. Send the guest the message on WhatsApp.', route('hotel.show', $id)),
            'in' => $this->attempt(fn () => $h->checkIn($id, $t->user->id), 'The guest is checked in.', route('hotel.show', $id)),
            'out' => $this->attempt(fn () => $h->checkOut($id, $r->integer('nights'), $r->boolean('owing'), $r->boolean('leave_orders')), 'The guest is checked out. The room is marked for cleaning.', route('hotel.show', $id)),
            'undo' => $this->attempt(fn () => $h->undo($id), 'Taken back.'),
            default => $this->attempt(fn () => $h->close($id, $action), $action === 'no_show' ? 'Marked as did not come.' : 'Booking cancelled.', route('hotel.show', $id)),
        };
    }

    private function payment(Request $r, Tenant $t): array
    {
        return $r->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:99999999999'], 'pay_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method_id' => ['required', Rule::exists('tbl_payment_methods', 'id')->where('company_id', $t->company->id)], 'note' => ['nullable', 'string', 'max:150']]);
    }

    public function pay(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        $p = $this->payment($r, $t);

        return $this->attempt(fn () => $h->pay($id, (float) $p['amount'], (int) $p['payment_method_id'], $p['pay_date'], (string) ($p['note'] ?? ''), $t->user), 'Payment recorded.');
    }

    public function refund(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        $p = $this->payment($r, $t);

        return $this->attempt(fn () => $h->refund($id, (float) $p['amount'], (int) $p['payment_method_id'], $p['pay_date'], (string) ($p['note'] ?? ''), $t->user), 'Refund recorded.');
    }

    private function open(Hotel $h, int $id): object
    {
        $b = $h->booking($id);
        abort_unless(in_array($b->status, ['booked', 'in'], true), 403, 'This bill is closed.');

        return $b;
    }

    public function extra(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $this->open($this->hotel($t), $id);
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'qty' => ['required', 'numeric', 'gt:0', 'max:9999'], 'price' => ['required', 'numeric', 'min:0', 'max:999999999']]);
        DB::table('gk_booking_extras')->insert($d + ['booking_id' => $id, 'on_date' => today()->toDateString(), 'user_id' => $t->user->id]);

        return back()->with('ok', 'Added to the bill.');
    }

    public function removeExtra(Tenant $t, int $id, int $extra): RedirectResponse
    {
        $this->open($this->hotel($t), $id);
        DB::table('gk_booking_extras')->where('booking_id', $id)->where('id', $extra)->delete();

        return back()->with('ok', 'Removed from the bill.');
    }

    public function discount(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $this->open($this->hotel($t), $id);
        $d = $r->validate(['discount' => ['required', 'numeric', 'min:0', 'max:999999999']]);
        DB::table('gk_bookings')->where('id', $id)->update(['discount' => $d['discount'], 'updated_at' => now()]);

        return back()->with('ok', 'Discount saved.');
    }

    /* ------------------------------------------------------------ rooms and prices */

    public function rooms(Tenant $t): View
    {
        $h = $this->hotel($t);

        return view('restaurant.hotel.rooms', $this->base($t, $h) + ['types' => $h->types(), 'rooms' => $h->rooms(), 'company' => $t->company, 'link' => route('rooms.public', $t->company->slug)]);
    }

    public function saveType(Request $r, Tenant $t): RedirectResponse
    {
        $h = $this->hotel($t);
        $d = $r->validate(['id' => ['nullable', 'integer'], 'name' => ['required', 'string', 'max:60'], 'price' => ['required', 'numeric', 'min:0', 'max:999999999'], 'sleeps' => ['required', 'integer', 'min:1', 'max:50'],
            'about' => ['nullable', 'string', 'max:255'], 'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);
        $row = ['name' => $d['name'], 'price' => $d['price'], 'sleeps' => $d['sleeps'], 'about' => $d['about'] ?? null];
        $old = ! empty($d['id']) ? ($h->types()[$d['id']] ?? abort(404)) : null;
        if ($r->hasFile('photo')) {
            $row['photo'] = $r->file('photo')->store('shops/'.$t->company->id, 'public');
            if ($old?->photo) Storage::disk('public')->delete($old->photo);
        }
        $old ? DB::table('gk_room_types')->where('id', $old->id)->update($row)
            : DB::table('gk_room_types')->insert($row + ['company_id' => $t->company->id, 'outlet_id' => $h->outletId]);

        return redirect()->route('hotel.rooms')->with('ok', $old ? 'Room type saved.' : 'Room type added. Now add its room numbers.');
    }

    public function deleteType(Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        abort_unless(isset($h->types()[$id]), 404);
        if ($h->rooms()->contains('type_id', $id)) {
            return back()->withErrors(['hotel' => 'Rooms still use this type. Change or delete those rooms first.']);
        }
        DB::table('gk_room_types')->where('id', $id)->update(['del_status' => 'Deleted']);

        return back()->with('ok', 'Room type deleted.');
    }

    /** One number, a list "101, 102, 105" or a run "101-110". */
    public function addRooms(Request $r, Tenant $t): RedirectResponse
    {
        $h = $this->hotel($t);
        $d = $r->validate(['type_id' => ['required', 'integer'], 'numbers' => ['required', 'string', 'max:1000'], 'floor' => ['nullable', 'string', 'max:30']], ['numbers.required' => 'Type the room numbers.']);
        abort_unless(isset($h->types()[$d['type_id']]), 404);
        $names = [];
        foreach (preg_split('/[,;\n]+/', $d['numbers']) as $part) {
            $part = trim($part);
            if (preg_match('/^(\D*?)(\d{1,6})\s*(?:-|to)\s*\1(\d{1,6})$/i', $part, $m) && (int) $m[3] >= (int) $m[2] && (int) $m[3] - (int) $m[2] < 300) {
                for ($i = (int) $m[2]; $i <= (int) $m[3]; $i++) $names[] = $m[1].str_pad((string) $i, strlen($m[2]), '0', STR_PAD_LEFT);
            } elseif ($part !== '') {
                $names[] = mb_substr($part, 0, 20);
            }
        }
        $have = $h->rooms()->map(fn ($x) => mb_strtolower($x->number))->flip();
        $added = 0;
        foreach (array_slice(array_unique($names), 0, 500) as $n) {
            if (isset($have[mb_strtolower($n)])) continue;
            DB::table('gk_rooms')->insert(['company_id' => $t->company->id, 'outlet_id' => $h->outletId, 'type_id' => $d['type_id'], 'number' => $n, 'floor' => $d['floor'] ?? null]);
            $have[mb_strtolower($n)] = 1;
            $added++;
        }

        return $added ? back()->with('ok', $added.' '.($added === 1 ? 'room' : 'rooms').' added.') : back()->withErrors(['numbers' => 'Those room numbers are already there.']);
    }

    private function room(Hotel $h, int $id): object
    {
        return $h->rooms()[$id] ?? abort(404);
    }

    public function updateRoom(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        $this->room($h, $id);
        $d = $r->validate(['number' => ['required', 'string', 'max:20'], 'type_id' => ['required', 'integer'], 'floor' => ['nullable', 'string', 'max:30'], 'price' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'state' => ['required', Rule::in(array_keys(Hotel::STATES))]]);
        abort_unless(isset($h->types()[$d['type_id']]), 404);
        if ($h->rooms()->contains(fn ($x) => $x->id !== $id && mb_strtolower($x->number) === mb_strtolower($d['number']))) {
            return back()->withErrors(['number' => "There is already a room {$d['number']}."]);
        }
        DB::table('gk_rooms')->where('id', $id)->update(['number' => $d['number'], 'type_id' => $d['type_id'], 'floor' => $d['floor'] ?? null, 'price' => $d['price'] ?? null, 'state' => $d['state']]);

        return back()->with('ok', "Room {$d['number']} saved.");
    }

    public function deleteRoom(Tenant $t, int $id): RedirectResponse
    {
        $h = $this->hotel($t);
        $room = $this->room($h, $id);
        if (DB::table('gk_booking_rooms as br')->join('gk_bookings as b', 'b.id', '=', 'br.booking_id')->where('br.room_id', $id)->whereIn('b.status', ['booked', 'in'])->exists()) {
            return back()->withErrors(['hotel' => "Room {$room->number} has a guest or a booking. Move the booking to another room first."]);
        }
        DB::table('gk_rooms')->where('id', $id)->update(['del_status' => 'Deleted']);

        return back()->with('ok', "Room {$room->number} deleted.");
    }

    public function state(Request $r, Tenant $t, int $id): RedirectResponse
    {
        $room = $this->room($this->hotel($t), $id);
        $s = $r->validate(['state' => ['required', Rule::in(array_keys(Hotel::STATES))]])['state'];
        DB::table('gk_rooms')->where('id', $id)->update(['state' => $s]);

        return back()->with('ok', "Room {$room->number}: ".mb_strtolower(Hotel::STATES[$s]).'.');
    }

    public function settings(Request $r, Tenant $t): RedirectResponse
    {
        $h = $this->hotel($t);
        $d = $r->validate(['in' => ['required', 'date_format:H:i'], 'out' => ['required', 'date_format:H:i'], 'note' => ['nullable', 'string', 'max:500']]);
        $online = $r->boolean('online');
        if ($online && $h->rooms()->isEmpty()) {
            return back()->withErrors(['hotel' => 'Add your rooms first, then turn on online booking.']);
        }
        DB::table('tbl_companies')->where('id', $t->company->id)->update(['gk_hotel_online' => $online ? 1 : 0, 'gk_hotel_in' => $d['in'], 'gk_hotel_out' => $d['out'], 'gk_hotel_note' => $d['note'] ?? null]);

        return back()->with('ok', $online ? 'Saved. Guests can ask for a room on your page.' : 'Saved. Online booking is off.');
    }

    public function report(Request $r, Tenant $t)
    {
        $h = $this->hotel($t);
        $from = $this->day($r->query('from'), today()->startOfMonth()->toDateString());
        $to = max($from, $this->day($r->query('to'), today()->toDateString()));
        $f = $h->report($from, $to);
        if ($r->query('export') === 'xlsx') {
            $sum = [['Hotel report', "$from to $to"], ['Rooms', $f['rooms']], ['Nights sold', $f['nights']], ['Nights available', $f['available']], ['Rooms full %', round($f['full'], 1)], ['Room income', $f['income']], ['Average price per night', round($f['average'])], ['Income per available room', round($f['per_room'])], ['Extras', $f['extras']]];
            $types = [['Room type', 'Nights', 'Income']];
            foreach ($f['types'] as $n => $v) $types[] = [$n, $v['nights'], $v['income']];
            $money = [['Payment method', 'Room', 'Restaurant bills paid with the room', 'Total']];
            foreach ($f['money'] as $n => $v) $money[] = [$n, $v[0] ?? 0, $v[1] ?? 0, ($v[0] ?? 0) + ($v[1] ?? 0)];

            return Xlsx::download("hotel-$from-$to.xlsx", ['Summary' => $sum, 'Room types' => $types, 'Money taken' => $money]);
        }

        return view('restaurant.hotel.report', $this->base($t, $h) + ['f' => $f, 'from' => $from, 'to' => $to]);
    }
}
