<?php

namespace App\Services;

use App\Exceptions\HotelException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rooms, bookings and the guest's bill for one hotel outlet.
 *
 * A booking goes request (asked online) > booked > in (guest in the house) > out, or ends as cancelled / no_show.
 * Nights run from arrival to departure, so a room can be left and taken again on the same day.
 *
 * Restaurant and bar: checking in puts the room number behind the guest's name on their customer account. The till
 * picks that customer and closes the bill unpaid, which makes it a sale the customer owes. Those sales show on the
 * room bill, and money taken for them is a normal customer payment, so the tills, the books and stock all agree.
 */
class Hotel
{
    public const STATUS = ['request' => 'New request', 'booked' => 'Booked', 'in' => 'In the house', 'out' => 'Checked out', 'cancelled' => 'Cancelled', 'no_show' => 'Did not come'];

    public const STATES = ['ready' => 'Ready', 'dirty' => 'Needs cleaning', 'repair' => 'Out of order'];

    public const MAX_NIGHTS = 365;

    public function __construct(public readonly object $company, public readonly int $outletId) {}

    /** Has rooms: a hotel whose plan includes the module. */
    public static function enabled(object $company): bool
    {
        require_once resource_path('gk/plan_features.php');

        return $company->gk_business_type === 'hotel'
            && (! $company->plan_id || gk_plan_has(DB::table('tbl_pricing_plans')->where('id', $company->plan_id)->value('gk_features'), 'm900'));
    }

    /* ------------------------------------------------------------ rooms */

    public function types(): Collection
    {
        return DB::table('gk_room_types')->where('company_id', $this->company->id)->where('outlet_id', $this->outletId)->where('del_status', 'Live')->orderBy('price')->orderBy('id')->get()->keyBy('id');
    }

    private function roomQuery(): Builder
    {
        return DB::table('gk_rooms as r')->join('gk_room_types as t', 't.id', '=', 'r.type_id')
            ->where('r.company_id', $this->company->id)->where('r.outlet_id', $this->outletId)->where('r.del_status', 'Live');
    }

    /** Every room with its type and the price in use, in number order (2 before 10). */
    public function rooms(): Collection
    {
        return $this->roomQuery()->get(['r.*', 't.name as type', 't.sleeps', DB::raw('COALESCE(r.price, t.price) as rate')])
            ->sortBy('number', SORT_NATURAL | SORT_FLAG_CASE)->keyBy('id');
    }

    /**
     * Bookings that hold a room on any night between two dates. A guest still in the house holds the room until
     * tomorrow at least, also after their departure date passed.
     */
    private function holding(string $arrival, string $departure, ?int $except = null): Builder
    {
        return DB::table('gk_booking_rooms as br')->join('gk_bookings as b', 'b.id', '=', 'br.booking_id')
            ->where('b.company_id', $this->company->id)->where('b.outlet_id', $this->outletId)->whereIn('b.status', ['booked', 'in'])
            ->when($except, fn ($q) => $q->where('b.id', '!=', $except))
            ->where('b.arrival', '<', $departure)
            ->whereRaw("IF(b.status = 'in', GREATEST(b.departure, ?), b.departure) > ?", [today()->addDay()->toDateString(), $arrival]);
    }

    /** Rooms free for every night of the stay. Rooms out of order are left out. */
    public function free(string $arrival, string $departure, ?int $except = null): Collection
    {
        $taken = $this->holding($arrival, $departure, $except)->whereNotNull('br.room_id')->pluck('br.room_id')->flip();

        return $this->rooms()->reject(fn ($r) => isset($taken[$r->id]) || $r->state === 'repair');
    }

    /** @return array{0: string, 1: string} checked dates */
    public static function dates(?string $arrival, ?string $departure): array
    {
        try {
            $a = CarbonImmutable::createFromFormat('!Y-m-d', (string) $arrival);
            $d = CarbonImmutable::createFromFormat('!Y-m-d', (string) $departure);
        } catch (\Throwable) {
            throw new HotelException('Pick the arrival and departure dates.');
        }
        if ($d <= $a) {
            throw new HotelException('The departure date must be after the arrival date.');
        }
        if (self::nights($a, $d) > self::MAX_NIGHTS) {
            throw new HotelException('A stay can be '.self::MAX_NIGHTS.' nights at most.');
        }

        return [$a->toDateString(), $d->toDateString()];
    }

    public static function nights($arrival, $departure): int
    {
        return (int) CarbonImmutable::parse($arrival)->startOfDay()->diffInDays(CarbonImmutable::parse($departure)->startOfDay());
    }

    /* ------------------------------------------------------------ bookings */

    public function booking(int $id, bool $lock = false): object
    {
        $b = DB::table('gk_bookings')->where('company_id', $this->company->id)->where('outlet_id', $this->outletId)->where('id', $id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($b, 404);

        return $b;
    }

    /** The booking's rooms (room_id is null on a request that has no room yet). */
    public function bookingRooms(int $bookingId): Collection
    {
        return DB::table('gk_booking_rooms as br')->leftJoin('gk_rooms as r', 'r.id', '=', 'br.room_id')->leftJoin('gk_room_types as t', 't.id', '=', 'br.type_id')
            ->where('br.booking_id', $bookingId)->orderBy('br.id')->get(['br.*', 'r.number', 'r.state', 't.name as type']);
    }

    /** One change at a time per hotel, so two people cannot take the same room together. */
    private function locked(\Closure $do): mixed
    {
        return DB::transaction(function () use ($do) {
            DB::table('tbl_outlets')->where('id', $this->outletId)->lockForUpdate()->value('id');

            return $do();
        }, 3);
    }

    /**
     * Makes or changes a booking.
     *
     * @param  array<string, mixed>  $guest  guest_name, guest_phone, ... columns of gk_bookings
     * @param  array<int, float>  $rooms  room id => price per night
     */
    public function save(?int $id, array $guest, ?string $arrival, ?string $departure, array $rooms, ?int $userId, string $source = 'desk'): int
    {
        [$arrival, $departure] = self::dates($arrival, $departure);
        if (! $rooms) {
            throw new HotelException('Pick at least one room.');
        }

        return $this->locked(function () use ($id, $guest, $arrival, $departure, $rooms, $userId, $source) {
            $old = $id ? $this->booking($id, true) : null;
            if ($old && ! in_array($old->status, ['request', 'booked', 'in'], true)) {
                throw new HotelException('This stay is closed, so it cannot be changed.');
            }
            if (! $old && $arrival < today()->toDateString()) {
                throw new HotelException('The arrival date has already passed.');
            }
            $all = $this->rooms();
            $free = $this->free($arrival, $departure, $id);
            $mine = $old ? $this->bookingRooms($id)->pluck('room_id')->filter()->all() : [];
            foreach (array_keys($rooms) as $r) {
                if (! isset($all[$r])) {
                    throw new HotelException('One of the rooms no longer exists.');
                }
                $stuck = $all[$r]->state === 'repair' && in_array($r, $mine, true) && ! $this->holding($arrival, $departure, $id)->where('br.room_id', $r)->exists();
                if (! isset($free[$r]) && ! $stuck) {
                    throw new HotelException("Room {$all[$r]->number} is not free for those nights. Pick another room or other dates.");
                }
            }
            $row = $guest + ['arrival' => $arrival, 'departure' => $departure, 'updated_at' => now()];
            if ($old) {
                if ($old->status === 'request') {
                    $row['status'] = 'booked';
                }
                DB::table('gk_bookings')->where('id', $id)->update($row);
            } else {
                $id = $this->insert($row + ['status' => 'booked', 'source' => $source, 'user_id' => $userId]);
            }
            DB::table('gk_booking_rooms')->where('booking_id', $id)->delete();
            foreach ($rooms as $r => $rate) {
                DB::table('gk_booking_rooms')->insert(['booking_id' => $id, 'room_id' => $r, 'type_id' => $all[$r]->type_id, 'rate' => round(max(0, $rate), 2)]);
            }
            if ($old?->status === 'in') {
                DB::table('gk_rooms')->whereIn('id', array_diff($mine, array_keys($rooms)))->update(['state' => 'dirty']);   // moved out of these
                $this->nameCustomer($this->booking($id));
            }

            return $id;
        });
    }

    private function insert(array $row): int
    {
        $last = (string) DB::table('gk_bookings')->where('company_id', $this->company->id)->orderByDesc('id')->lockForUpdate()->value('ref');
        $n = preg_match('/(\d+)$/', $last, $m) ? (int) $m[1] + 1 : 1;

        return DB::table('gk_bookings')->insertGetId($row + ['company_id' => $this->company->id, 'outlet_id' => $this->outletId, 'ref' => 'BK-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'created_at' => now()]);
    }

    /** Free rooms per type for a stay, less the ones already asked for online: [type id => count]. */
    public function freeByType(string $arrival, string $departure): array
    {
        $n = $this->free($arrival, $departure)->countBy('type_id')->all();
        $asked = DB::table('gk_booking_rooms as br')->join('gk_bookings as b', 'b.id', '=', 'br.booking_id')->where('b.outlet_id', $this->outletId)->where('b.status', 'request')
            ->where('b.arrival', '<', $departure)->where('b.departure', '>', $arrival)->where('b.created_at', '>=', now()->subDays(2))->groupBy('br.type_id')->selectRaw('br.type_id t, COUNT(*) n')->pluck('n', 't');

        return $this->types()->map(fn ($t) => max(0, ($n[$t->id] ?? 0) - ($asked[$t->id] ?? 0)))->all();
    }

    /** A guest asks for rooms on the public page. The hotel confirms it, so no room is held yet. */
    public function request(array $guest, ?string $arrival, ?string $departure, int $typeId, int $count): int
    {
        [$arrival, $departure] = self::dates($arrival, $departure);
        if ($arrival < today()->toDateString()) {
            throw new HotelException('The arrival date has already passed.');
        }
        $type = $this->types()[$typeId] ?? throw new HotelException('Pick a room.');

        return $this->locked(function () use ($guest, $arrival, $departure, $type, $count) {
            $left = $this->freeByType($arrival, $departure)[$type->id] ?? 0;
            if ($left < $count) {
                throw new HotelException($left ? "Only {$left} left of {$type->name} for those nights." : "{$type->name} is full for those nights. Please try other dates or another room.");
            }
            $id = $this->insert($guest + ['arrival' => $arrival, 'departure' => $departure, 'status' => 'request', 'source' => 'online', 'updated_at' => now()]);
            for ($i = 0; $i < $count; $i++) {
                DB::table('gk_booking_rooms')->insert(['booking_id' => $id, 'room_id' => null, 'type_id' => $type->id, 'rate' => $type->price]);
            }

            return $id;
        });
    }

    /** Accepts an online request: gives it the first free rooms of the kind the guest asked for. */
    public function confirm(int $id): void
    {
        $this->locked(function () use ($id) {
            $b = $this->booking($id, true);
            if ($b->status !== 'request') {
                throw new HotelException('This request was already answered.');
            }
            $free = $this->free($b->arrival, $b->departure);
            foreach ($this->bookingRooms($id) as $br) {
                $room = $free->first(fn ($r) => (int) $r->type_id === (int) $br->type_id) ?? throw new HotelException("No {$br->type} room is free for those nights any more. Open Change to pick another room, or decline the request.");
                $free->forget($room->id);
                DB::table('gk_booking_rooms')->where('id', $br->id)->update(['room_id' => $room->id]);
            }
            DB::table('gk_bookings')->where('id', $id)->update(['status' => 'booked', 'updated_at' => now()]);
        });
    }

    public function checkIn(int $id, int $userId): void
    {
        $this->locked(function () use ($id, $userId) {
            $b = $this->booking($id, true);
            if ($b->status !== 'booked') {
                throw new HotelException('Only a confirmed booking can be checked in.');
            }
            $today = today()->toDateString();
            if ($b->departure <= $today) {
                throw new HotelException('The departure date has passed. Change the dates first.');
            }
            $arrival = min($b->arrival, $today);   // came early: the earlier nights must be free too
            $free = $this->free($arrival, $b->departure, $id);
            foreach ($this->bookingRooms($id) as $br) {
                if (! isset($free[$br->room_id])) {
                    throw new HotelException("Room {$br->number} is not free. The last guest may not have checked out, or it is out of order. Change the room first.");
                }
            }
            DB::table('gk_bookings')->where('id', $id)->update(['status' => 'in', 'arrival' => $arrival, 'checked_in_at' => now(), 'customer_id' => $this->customer($b, $userId),
                'from_sale_id' => (int) DB::table('tbl_sales')->max('id'), 'to_sale_id' => null,
                'from_receive_id' => (int) DB::table('tbl_customer_due_receives')->max('id'), 'to_receive_id' => null, 'updated_at' => now()]);
            $this->nameCustomer($this->booking($id));
        });
    }

    /** The guest's customer account: the one with their phone, unless it is already on another guest's room. */
    private function customer(object $b, int $userId): int
    {
        $phone = WhatsAppOrders::phone($b->guest_phone);
        $local = str_starts_with($phone, '256') ? '0'.substr($phone, 3) : $phone;
        $id = $phone === '' ? null : DB::table('tbl_customers')->where('company_id', $this->company->id)->where('del_status', 'Live')->where('id', '!=', 1)->whereIn('phone', array_unique([$phone, '+'.$phone, $local, $b->guest_phone]))
            ->whereNotIn('id', DB::table('gk_bookings')->where('company_id', $this->company->id)->where('status', 'in')->whereNotNull('customer_id')->select('customer_id'))->value('id');

        return (int) ($id ?: DB::table('tbl_customers')->insertGetId(['name' => mb_substr($b->guest_name, 0, 50), 'phone' => $local, 'email' => mb_substr($b->guest_email, 0, 100), 'address' => $b->address,
            'company_id' => $this->company->id, 'user_id' => $userId, 'del_status' => 'Live', 'added_date' => now()]));
    }

    /** "Sarah Nakato (Room 101)" while in the house, so the till finds the guest by room; just the name after. */
    private function nameCustomer(object $b): void
    {
        $tag = $b->status === 'in' ? ' (Room '.$this->bookingRooms($b->id)->pluck('number')->implode(', ').')' : '';
        $tag = mb_strlen($tag) > 28 ? mb_substr($tag, 0, 24).'...)' : $tag;
        DB::table('tbl_customers')->where('id', $b->customer_id)->where('company_id', $this->company->id)->update(['name' => mb_substr($b->guest_name, 0, 50 - mb_strlen($tag)).$tag]);
    }

    /**
     * @param  int  $nights  nights to charge: fewer when they leave early, more when they stayed on
     * @param  bool  $leaveOrders  go ahead with orders still open on the till (left there by mistake)
     */
    public function checkOut(int $id, int $nights, bool $owing, bool $leaveOrders = false): void
    {
        $this->locked(function () use ($id, $nights, $owing, $leaveOrders) {
            $b = $this->booking($id, true);
            if ($b->status !== 'in') {
                throw new HotelException('This guest is not checked in.');
            }
            if ($nights < 1 || $nights > self::MAX_NIGHTS) {
                throw new HotelException('Type how many nights to charge, 1 or more.');
            }
            if (! $leaveOrders && ($n = $this->openOrders($b))) {
                throw new HotelException("This guest has $n open ".($n === 1 ? 'order' : 'orders').' on the POS. Close '.($n === 1 ? 'it' : 'them').' there first, so the bill is complete.');
            }
            DB::table('gk_bookings')->where('id', $id)->update(['departure' => CarbonImmutable::parse($b->arrival)->addDays($nights)->toDateString()]);
            $bill = $this->bill($this->booking($id));
            if ($bill['balance'] > 0.005 && ! $owing) {
                throw new HotelException('The guest still owes '.number_format($bill['balance']).'. Take the payment first, or tick that they will pay later.');
            }
            DB::table('gk_bookings')->where('id', $id)->update(['status' => 'out', 'closed_at' => now(), 'closed_on' => today()->toDateString(), 'to_sale_id' => (int) DB::table('tbl_sales')->max('id'),
                'to_receive_id' => (int) DB::table('tbl_customer_due_receives')->max('id'), 'updated_at' => now()]);
            DB::table('gk_rooms')->whereIn('id', $this->bookingRooms($id)->pluck('room_id'))->where('state', 'ready')->update(['state' => 'dirty']);
            $this->nameCustomer($this->booking($id));
        });
    }

    /** Orders on the till for this guest that are not closed into a bill yet. */
    public function openOrders(object $b): int
    {
        return DB::table('tbl_kitchen_sales as k')->where('k.company_id', $this->company->id)->where('k.customer_id', (string) $b->customer_id)->where('k.del_status', 'Live')->whereIn('k.order_status', [1, 2])
            ->whereNotExists(fn ($q) => $q->from('tbl_sales as s')->whereColumn('s.sale_no', 'k.sale_no')->whereColumn('s.company_id', 'k.company_id')->where('s.order_status', 3))->count();
    }

    /** Cancels a request or booking, or marks a guest who did not come. Money already paid is kept unless refunded. */
    public function close(int $id, string $status): void
    {
        $this->locked(function () use ($id, $status) {
            $b = $this->booking($id, true);
            if (! in_array($b->status, ['request', 'booked'], true) || ! in_array($status, ['cancelled', 'no_show'], true)) {
                throw new HotelException('This booking cannot be cancelled now.');
            }
            if ($status === 'no_show' && ($b->status !== 'booked' || $b->arrival > today()->toDateString())) {
                throw new HotelException('The arrival date has not come yet. Cancel the booking instead.');
            }
            DB::table('gk_bookings')->where('id', $id)->update(['status' => $status, 'closed_at' => now(), 'closed_on' => today()->toDateString(), 'updated_at' => now()]);
        });
    }

    /** Takes back a check-in, check-out or cancellation made by mistake. */
    public function undo(int $id): void
    {
        $this->locked(function () use ($id) {
            $b = $this->booking($id, true);
            $rooms = $this->bookingRooms($id);
            if ($b->status === 'in') {
                if ($this->sales($b)->exists() || $this->foodPaid($b)->exists() || $this->openOrders($b)) {
                    throw new HotelException('This guest already has restaurant bills on the room, so the check-in cannot be taken back.');
                }
                DB::table('gk_bookings')->where('id', $id)->update(['status' => 'booked', 'checked_in_at' => null, 'updated_at' => now()]);
                $this->nameCustomer($this->booking($id));

                return;
            }
            if (! in_array($b->status, ['out', 'cancelled', 'no_show'], true)) {
                throw new HotelException('There is nothing to take back.');
            }
            if ($rooms->contains(fn ($r) => ! $r->room_id)) {
                DB::table('gk_bookings')->where('id', $id)->update(['status' => 'request', 'closed_at' => null, 'closed_on' => null, 'updated_at' => now()]);

                return;
            }
            $end = $b->status === 'out' ? max($b->departure, today()->addDay()->toDateString()) : $b->departure;
            $free = $this->free($b->arrival, $end, $id);
            foreach ($rooms as $r) {
                if (! isset($free[$r->room_id])) {
                    throw new HotelException("Room {$r->number} has been given to someone else, so this cannot be taken back.");
                }
            }
            if ($b->status === 'out' && DB::table('gk_bookings')->where('customer_id', $b->customer_id)->where('status', 'in')->exists()) {
                throw new HotelException('This guest has checked in again on another booking.');
            }
            DB::table('gk_bookings')->where('id', $id)->update(['status' => $b->status === 'out' ? 'in' : 'booked', 'closed_at' => null, 'closed_on' => null, 'to_sale_id' => null, 'to_receive_id' => null, 'updated_at' => now()]);
            if ($b->status === 'out') {
                $this->nameCustomer($this->booking($id));
            }
        });
    }

    /* ------------------------------------------------------------ the bill */

    /** Restaurant and bar bills the guest put on the room: unpaid sales on their account during the stay. */
    private function sales(object $b): Builder
    {
        return DB::table('tbl_sales')->where('company_id', $this->company->id)->where('customer_id', (string) ($b->customer_id ?: -1))->where('del_status', 'Live')->where('order_status', 3)
            ->where('id', '>', (int) $b->from_sale_id)->when($b->to_sale_id !== null, fn ($q) => $q->where('id', '<=', $b->to_sale_id))->where('due_amount', '>', 0);
    }

    /** Money taken for those bills: from the room bill, or on the Customer payments page during the stay. */
    private function foodPaid(object $b): Builder
    {
        return DB::table('tbl_customer_due_receives as p')->where('p.company_id', $this->company->id)->where('p.del_status', 'Live')
            ->where(fn ($w) => $w->where('p.gk_booking_id', $b->id)->orWhere(fn ($q) => $q->whereNull('p.gk_booking_id')->where('p.customer_id', $b->customer_id ?: -1)
                ->where('p.id', '>', $b->from_receive_id ?? PHP_INT_MAX)->when($b->to_receive_id !== null, fn ($q) => $q->where('p.id', '<=', $b->to_receive_id))));
    }

    /**
     * Everything the guest owes and paid. For a cancelled booking only the money matters.
     *
     * @return array{nights: int, rooms: Collection, extras: Collection, sales: Collection, payments: Collection, room_total: float, extra_total: float, food_total: float, discount: float, total: float, paid: float, balance: float, food_due: float}
     */
    public function bill(object $b): array
    {
        $rooms = $this->bookingRooms($b->id);
        $nights = self::nights($b->arrival, $b->departure);
        $extras = DB::table('gk_booking_extras')->where('booking_id', $b->id)->orderBy('on_date')->orderBy('id')->get();
        $sales = $b->checked_in_at ? $this->sales($b)->orderBy('id')->get(['id', 'sale_no', 'sale_date', 'due_amount']) : collect();
        $pays = DB::table('gk_booking_payments as p')->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_method_id')->where('p.booking_id', $b->id)->where('p.del_status', 'Live')
            ->orderBy('p.id')->get(['p.id', 'p.pay_date', 'p.amount', 'p.note', 'm.name as method', DB::raw("'room' as kind")]);
        $food = $this->foodPaid($b)->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_id')->orderBy('p.id')
            ->get(['p.id', 'p.only_date as pay_date', 'p.amount', 'p.note', 'm.name as method', DB::raw("'food' as kind")]);
        $live = ! in_array($b->status, ['cancelled', 'no_show'], true);
        $roomTotal = $live ? $nights * (float) $rooms->sum('rate') : 0.0;
        $extraTotal = $live ? (float) $extras->sum(fn ($e) => $e->qty * $e->price) : 0.0;
        $discount = min((float) $b->discount, $roomTotal + $extraTotal);
        $foodTotal = (float) $sales->sum('due_amount');
        $roomPaid = (float) $pays->sum('amount');
        $foodPaid = min((float) $food->sum('amount'), $foodTotal);   // the rest was for older debts
        $foodDue = round($foodTotal - $foodPaid, 2);
        $total = round($roomTotal + $extraTotal - $discount + $foodTotal, 2);
        $paid = round($roomPaid + $foodPaid, 2);

        return ['nights' => $nights, 'rooms' => $rooms, 'extras' => $extras, 'sales' => $sales, 'payments' => $pays->concat($food)->sortBy('pay_date')->values(),
            'room_total' => $roomTotal, 'extra_total' => $extraTotal, 'food_total' => $foodTotal, 'discount' => $discount, 'total' => $total, 'paid' => $paid,
            'balance' => $live ? round($total - $paid, 2) : 0.0, 'room_paid' => $roomPaid, 'food_due' => max(0.0, $foodDue)];
    }

    /** Takes money: restaurant bills first (a customer payment, as the till would record it), the rest for the room. */
    public function pay(int $id, float $amount, int $methodId, string $date, string $note, object $user): void
    {
        $this->locked(function () use ($id, $amount, $methodId, $date, $note, $user) {
            $b = $this->booking($id, true);
            if (! in_array($b->status, ['booked', 'in', 'out'], true)) {
                throw new HotelException('Confirm the booking before you take money for it.');
            }
            $bill = $this->bill($b);
            $amount = round($amount, 2);
            if ($amount > $bill['balance'] + 0.005) {
                throw new HotelException('That is more than the guest owes ('.number_format($bill['balance']).').');
            }
            $food = min($amount, $bill['food_due']);
            if ($food > 0.005) {
                $ref = str_pad((string) (DB::table('tbl_customer_due_receives')->where('outlet_id', $this->outletId)->count() + 1), 6, '0', STR_PAD_LEFT);
                DB::table('tbl_customer_due_receives')->insert(['reference_no' => $ref, 'payment_id' => $methodId, 'only_date' => $date, 'date' => now()->toDateTimeString(), 'customer_id' => $b->customer_id,
                    'amount' => $food, 'note' => mb_substr("Room bill {$b->ref}".($note !== '' ? ": $note" : ''), 0, 200), 'user_id' => $user->id, 'outlet_id' => $this->outletId, 'company_id' => $this->company->id,
                    'counter_id' => (int) DB::table('tbl_register')->where('outlet_id', $this->outletId)->where('register_status', 1)->orderByRaw('user_id = ? DESC', [$user->id])->orderByDesc('id')->value('counter_id'),
                    'del_status' => 'Live', 'gk_booking_id' => $b->id]);
            }
            if ($amount - $food > 0.005) {
                $this->money($b, $amount - $food, $methodId, $date, $note, $user->id);
            }
        });
    }

    /** Gives money back from what was paid for the room. */
    public function refund(int $id, float $amount, int $methodId, string $date, string $note, object $user): void
    {
        $this->locked(function () use ($id, $amount, $methodId, $date, $note, $user) {
            $b = $this->booking($id, true);
            $paid = $this->bill($b)['room_paid'];
            if ($amount > $paid + 0.005) {
                throw new HotelException('Only '.number_format($paid).' was paid for the room, so you cannot give back more than that.');
            }
            $this->money($b, -round($amount, 2), $methodId, $date, $note ?: 'Refund', $user->id);
        });
    }

    private function money(object $b, float $amount, int $methodId, string $date, string $note, int $userId): void
    {
        DB::table('gk_booking_payments')->insert(['booking_id' => $b->id, 'company_id' => $this->company->id, 'outlet_id' => $this->outletId, 'pay_date' => $date,
            'amount' => round($amount, 2), 'payment_method_id' => $methodId, 'note' => mb_substr($note, 0, 190), 'user_id' => $userId, 'created_at' => now()]);
    }

    /* ------------------------------------------------------------ figures */

    /** @return array<string, mixed> the hotel report for a period, both days included */
    public function report(string $from, string $to): array
    {
        $end = CarbonImmutable::parse($to)->addDay()->toDateString();
        $days = self::nights($from, $end);
        $rooms = $this->rooms();
        $stays = DB::table('gk_bookings as b')->join('gk_booking_rooms as br', 'br.booking_id', '=', 'b.id')->leftJoin('gk_room_types as t', 't.id', '=', 'br.type_id')
            ->where('b.company_id', $this->company->id)->where('b.outlet_id', $this->outletId)->whereIn('b.status', ['in', 'out'])->where('b.arrival', '<', $end)->where('b.departure', '>', $from)
            ->get(['b.id', 'b.arrival', 'b.departure', 'b.discount', 'br.room_id', 'br.rate', 't.name as type']);
        // Only nights already slept count, so a long stay does not show income for next week.
        $stop = min($end, today()->addDay()->toDateString());
        $byType = [];
        $byRoom = [];
        $nights = 0;
        $income = 0.0;
        foreach ($stays as $s) {
            $n = max(0, self::nightsBetween(max($s->arrival, $from), min($s->departure, $stop)));
            if (! $n) {
                continue;
            }
            $nights += $n;
            $income += $n * $s->rate;
            $byType[$s->type ?: 'Other']['nights'] = ($byType[$s->type ?: 'Other']['nights'] ?? 0) + $n;
            $byType[$s->type ?: 'Other']['income'] = ($byType[$s->type ?: 'Other']['income'] ?? 0) + $n * $s->rate;
            $byRoom[$s->room_id] = ($byRoom[$s->room_id] ?? 0) + $n;
        }
        $payments = fn (string $table, string $date, string $method) => DB::table("$table as p")->leftJoin('tbl_payment_methods as m', 'm.id', '=', "p.$method")
            ->where('p.company_id', $this->company->id)->where('p.outlet_id', $this->outletId)->where('p.del_status', 'Live')->whereBetween("p.$date", [$from, $to])
            ->groupBy('m.name')->selectRaw("COALESCE(m.name, 'Cash') name, SUM(p.amount) v");
        $money = [];
        foreach ([$payments('gk_booking_payments', 'pay_date', 'payment_method_id')->get(), $payments('tbl_customer_due_receives', 'only_date', 'payment_id')->whereNotNull('p.gk_booking_id')->get()] as $k => $rows) {
            foreach ($rows as $r) {
                $money[$r->name][$k] = (float) $r->v;
            }
        }
        $available = $rooms->count() * max(0, self::nightsBetween($from, $stop));

        return ['days' => $days, 'rooms' => $rooms->count(), 'nights' => $nights, 'available' => $available, 'full' => $available ? $nights / $available * 100 : 0.0, 'income' => $income,
            'average' => $nights ? $income / $nights : 0.0, 'per_room' => $available ? $income / $available : 0.0, 'types' => $byType, 'room_nights' => $byRoom, 'room_list' => $rooms, 'money' => $money,
            'extras' => (float) DB::table('gk_booking_extras as e')->join('gk_bookings as b', 'b.id', '=', 'e.booking_id')->where('b.company_id', $this->company->id)->where('b.outlet_id', $this->outletId)
                ->whereIn('b.status', ['in', 'out'])->whereBetween('e.on_date', [$from, $to])->sum(DB::raw('e.qty * e.price')),
            'ended' => DB::table('gk_bookings')->where('company_id', $this->company->id)->where('outlet_id', $this->outletId)->whereIn('status', ['cancelled', 'no_show'])->whereBetween('closed_on', [$from, $to])->count()];
    }

    private static function nightsBetween(string $a, string $b): int
    {
        return $b > $a ? self::nights($a, $b) : 0;
    }

    /**
     * Room income for the books, on the day a stay ended: the rooms and extras of guests who checked out, and money
     * kept from bookings that were cancelled or did not come. Rows: ref, closed_on, guest_name, total.
     */
    public static function closed(int $companyId, array $outletIds, ?string $from, string $to): Collection
    {
        return DB::table('gk_bookings as b')->where('b.company_id', $companyId)->whereIn('b.outlet_id', $outletIds ?: [0])->whereIn('b.status', ['out', 'cancelled', 'no_show'])
            ->when($from, fn ($q) => $q->where('b.closed_on', '>=', $from))->where('b.closed_on', '<=', $to)->orderBy('b.closed_on')->orderBy('b.id')
            ->selectRaw("b.ref, b.closed_on, b.guest_name, b.status, b.discount,
                (SELECT COALESCE(SUM(br.rate),0) FROM gk_booking_rooms br WHERE br.booking_id = b.id) * DATEDIFF(b.departure, b.arrival)
                + (SELECT COALESCE(SUM(e.qty * e.price),0) FROM gk_booking_extras e WHERE e.booking_id = b.id) charges,
                (SELECT COALESCE(SUM(p.amount),0) FROM gk_booking_payments p WHERE p.booking_id = b.id AND p.del_status = 'Live') kept")
            ->get()->map(fn ($b) => (object) ['ref' => $b->ref, 'closed_on' => $b->closed_on, 'guest_name' => $b->guest_name, 'status' => $b->status,
                'total' => round($b->status === 'out' ? max(0, $b->charges - $b->discount) : (float) $b->kept, 2)])
            ->filter(fn ($b) => abs($b->total) >= 0.005)->values();
    }

    /* ------------------------------------------------------------ messages to the guest */

    public function message(object $b, string $kind): string
    {
        $hi = 'Hello '.strtok($b->guest_name, ' ').', ';
        $day = fn ($d) => CarbonImmutable::parse($d)->format('D j M Y');
        $rooms = $this->bookingRooms($b->id);
        $names = $rooms->countBy('type')->map(fn ($n, $t) => ($n > 1 ? "$n x " : '').$t)->implode(', ');
        $bill = $this->bill($b);
        $cur = $this->company->currency ?: 'UGX';

        return match ($kind) {
            'confirm' => $hi."your booking {$b->ref} at {$this->company->business_name} is confirmed.\n\n{$names}\nArriving: {$day($b->arrival)}, from {$this->company->gk_hotel_in}\nLeaving: {$day($b->departure)}, by {$this->company->gk_hotel_out}\n{$bill['nights']} ".($bill['nights'] === 1 ? 'night' : 'nights').", total {$cur} ".number_format($bill['total']).($bill['paid'] > 0 ? "\nPaid: {$cur} ".number_format($bill['paid'])."\nTo pay: {$cur} ".number_format($bill['balance']) : '').($this->company->gk_hotel_note ? "\n\n{$this->company->gk_hotel_note}" : ''),
            'decline' => $hi."thank you for asking about {$this->company->business_name}. Sorry, we have no room for you from {$day($b->arrival)} to {$day($b->departure)}. Would other dates work for you?",
            'bill' => $hi."thank you for staying at {$this->company->business_name}. Your bill {$b->ref}: ".Paperwork::link('stay', $b->id),
            default => $hi,
        };
    }
}
