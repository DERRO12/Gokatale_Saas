<?php

namespace Tests\Feature;

use App\Exceptions\HotelException;
use App\Models\Company;
use App\Models\Plan;
use App\Services\Hotel;
use App\Services\Onboarding;
use App\Services\RestaurantProvisioner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Rooms, bookings and the guest's bill. Needs the migrated database; changes are rolled back. */
class HotelTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private Hotel $hotel;

    private object $user;

    /** @var array<int|string, int> room number => id */
    private array $room = [];

    private int $cash;

    private function signUp(string $kind, bool $free = false): Company
    {
        $plan = Plan::live()->get()->first(fn ($p) => $p->isFree() === $free);

        return app(RestaurantProvisioner::class)->create(['business_name' => 'Test '.$kind, 'owner_name' => 'Owner', 'email' => $kind.uniqid().'@example.test',
            'phone' => '0772123456', 'password' => 'password1', 'plan_id' => $plan->id, 'business_type' => $kind])['company']->fresh();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->signUp('hotel');
        $id = $this->company->id;
        $outlet = (int) DB::table('tbl_outlets')->where('company_id', $id)->value('id');
        $this->hotel = new Hotel(DB::table('tbl_companies')->where('id', $id)->first(), $outlet);
        $this->user = DB::table('tbl_users')->where('company_id', $id)->first();
        $this->cash = (int) DB::table('tbl_payment_methods')->where('company_id', $id)->value('id');
        $type = DB::table('gk_room_types')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'name' => 'Double', 'price' => 100000]);
        foreach (['101', '102'] as $n) {
            $this->room[$n] = DB::table('gk_rooms')->insertGetId(['company_id' => $id, 'outlet_id' => $outlet, 'type_id' => $type, 'number' => $n]);
        }
    }

    private function d(int $days): string
    {
        return today()->addDays($days)->toDateString();
    }

    private function book(string $room, int $from, int $to, string $name = 'Sarah Nakato', string $phone = '0772123456'): int
    {
        return $this->hotel->save(null, ['guest_name' => $name, 'guest_phone' => $phone, 'guest_email' => '', 'address' => ''], $this->d($from), $this->d($to), [$this->room[$room] => 100000], $this->user->id);
    }

    private function refused(\Closure $do, string $says): void
    {
        try {
            $do();
        } catch (HotelException $e) {
            $this->assertStringContainsString($says, $e->getMessage());

            return;
        }
        $this->fail("Should have been refused: $says");
    }

    /** What the till writes when a bill is closed without payment. */
    private function food(int $booking, float $amount): void
    {
        DB::statement("SET SESSION sql_mode = ''");   // the till writes only some columns, as here
        DB::table('tbl_sales')->insert(['sale_no' => 'T'.uniqid(), 'customer_id' => (string) $this->hotel->booking($booking)->customer_id, 'company_id' => $this->company->id, 'outlet_id' => $this->hotel->outletId,
            'user_id' => $this->user->id, 'sale_date' => today()->toDateString(), 'close_time' => now()->toTimeString(), 'total_payable' => $amount, 'paid_amount' => 0, 'due_amount' => $amount, 'order_status' => 3, 'del_status' => 'Live']);
    }

    public function test_a_room_is_never_booked_twice_but_can_be_taken_the_day_it_is_left(): void
    {
        $this->book('101', 1, 3);
        $this->refused(fn () => $this->book('101', 2, 4), 'not free');
        $this->refused(fn () => $this->book('101', 0, 2), 'not free');
        $this->refused(fn () => $this->book('101', 3, 3), 'after the arrival');
        $this->refused(fn () => $this->book('101', -1, 1), 'already passed');
        $this->assertGreaterThan(0, $this->book('101', 3, 5));   // the day the first guest leaves
        $this->assertGreaterThan(0, $this->book('101', 0, 1));
        $this->assertSame([$this->room['102']], $this->hotel->free($this->d(2), $this->d(3))->keys()->all());
    }

    public function test_food_room_and_extras_come_together_on_one_bill(): void
    {
        $id = $this->book('101', 0, 2);
        $this->hotel->pay($id, 50000, $this->cash, $this->d(0), 'Deposit', $this->user);
        $this->hotel->checkIn($id, $this->user->id);
        $b = $this->hotel->booking($id);
        $this->assertSame('Sarah Nakato (Room 101)', DB::table('tbl_customers')->where('id', $b->customer_id)->value('name'));
        $this->food($id, 30000);
        DB::table('gk_booking_extras')->insert(['booking_id' => $id, 'on_date' => $this->d(0), 'name' => 'Laundry', 'qty' => 2, 'price' => 5000]);
        DB::table('gk_bookings')->where('id', $id)->update(['discount' => 20000]);
        $bill = $this->hotel->bill($this->hotel->booking($id));
        $this->assertEquals([200000, 10000, 30000, 220000, 50000, 170000], [$bill['room_total'], $bill['extra_total'], $bill['food_total'], $bill['total'], $bill['paid'], $bill['balance']]);

        $this->refused(fn () => $this->hotel->checkOut($id, 2, false), 'still owes');
        $this->refused(fn () => $this->hotel->pay($id, 170001, $this->cash, $this->d(0), '', $this->user), 'more than the guest owes');
        $this->hotel->pay($id, 170000, $this->cash, $this->d(0), '', $this->user);
        $this->assertEquals(30000, DB::table('tbl_customer_due_receives')->where('gk_booking_id', $id)->sum('amount'));
        $this->assertEquals(190000, DB::table('gk_booking_payments')->where('booking_id', $id)->sum('amount'));
        $this->hotel->checkOut($id, 2, false);
        $this->assertSame('dirty', DB::table('gk_rooms')->where('id', $this->room['101'])->value('state'));
        $this->assertSame('Sarah Nakato', DB::table('tbl_customers')->where('id', $b->customer_id)->value('name'));
        $this->assertEquals(190000, Hotel::closed($this->company->id, [$this->hotel->outletId], null, $this->d(0))->sum('total'));

        // The same guest comes back: the old food is not on the new bill.
        $again = $this->book('102', 0, 1);
        $this->hotel->checkIn($again, $this->user->id);
        $this->assertSame((int) $b->customer_id, (int) $this->hotel->booking($again)->customer_id);
        $this->assertEquals(100000, $this->hotel->bill($this->hotel->booking($again))['balance']);
    }

    public function test_leaving_early_changes_the_bill_and_money_can_be_given_back(): void
    {
        $id = $this->book('101', 0, 3);
        $this->hotel->pay($id, 300000, $this->cash, $this->d(0), '', $this->user);
        $this->hotel->checkIn($id, $this->user->id);
        $this->hotel->checkOut($id, 1, false);
        $this->assertEquals(-200000, $this->hotel->bill($this->hotel->booking($id))['balance']);
        $this->refused(fn () => $this->hotel->refund($id, 300001, $this->cash, $this->d(0), '', $this->user), 'cannot give back more');
        $this->hotel->refund($id, 200000, $this->cash, $this->d(0), '', $this->user);
        $this->assertEquals(0, $this->hotel->bill($this->hotel->booking($id))['balance']);
        $this->assertTrue($this->hotel->free($this->d(1), $this->d(2))->has($this->room['101']));
    }

    public function test_a_guest_who_stays_on_keeps_the_room(): void
    {
        $id = $this->book('101', 0, 2);
        $this->hotel->checkIn($id, $this->user->id);
        DB::table('gk_bookings')->where('id', $id)->update(['arrival' => $this->d(-3), 'departure' => $this->d(-1)]);
        $this->refused(fn () => $this->book('101', 0, 1, 'Other Guest', '0700000001'), 'not free');
        $this->assertGreaterThan(0, $this->book('101', 1, 2, 'Other Guest', '0700000001'));
    }

    public function test_cancelling_frees_the_room_and_kept_money_is_income(): void
    {
        $id = $this->book('101', 0, 2);
        $this->hotel->pay($id, 40000, $this->cash, $this->d(0), 'Deposit', $this->user);
        $this->hotel->close($id, 'no_show');
        $other = $this->book('101', 0, 2, 'Other Guest', '0700000001');
        $this->assertEquals(40000, Hotel::closed($this->company->id, [$this->hotel->outletId], null, $this->d(0))->sum('total'));
        $this->refused(fn () => $this->hotel->undo($id), 'given to someone else');
        $this->hotel->close($other, 'cancelled');
        $this->hotel->undo($id);
        $this->assertSame('booked', $this->hotel->booking($id)->status);
    }

    public function test_guests_ask_online_and_the_hotel_confirms(): void
    {
        $url = '/rooms/'.$this->company->slug;
        $this->get($url)->assertNotFound();   // off until the owner turns it on
        DB::table('tbl_companies')->where('id', $this->company->id)->update(['gk_hotel_online' => 1]);
        $this->get($url)->assertOk()->assertSee('Double')->assertSee('100,000');
        $type = (int) DB::table('gk_room_types')->where('company_id', $this->company->id)->value('id');
        $ask = ['type_id' => $type, 'arrival' => $this->d(1), 'departure' => $this->d(2), 'rooms' => 2, 'adults' => 2, 'guest_name' => 'Web Guest', 'guest_phone' => '0701 234567'];
        $this->post($url, ['website' => 'x'] + $ask)->assertSessionHasErrors('website');
        $this->post($url, $ask)->assertSessionHas('asked');
        $this->post($url, $ask)->assertSessionHasErrors('type_id');
        $id = (int) DB::table('gk_bookings')->where('company_id', $this->company->id)->value('id');
        $this->book('101', 1, 2);   // a request holds nothing until it is confirmed
        $this->refused(fn () => $this->hotel->confirm($id), 'No Double room');
        $this->hotel->close((int) DB::table('gk_bookings')->where('guest_name', 'Sarah Nakato')->where('company_id', $this->company->id)->value('id'), 'cancelled');
        $this->hotel->confirm($id);
        $this->assertCount(2, $this->hotel->bookingRooms($id)->pluck('room_id')->filter()->unique());
    }

    public function test_only_hotels_on_a_plan_with_rooms_have_the_module(): void
    {
        $has = fn (Company $c) => Hotel::enabled(DB::table('tbl_companies')->where('id', $c->id)->first());
        $steps = fn (Company $c) => array_column(app(Onboarding::class)->steps($c->id), 'key');
        $this->assertTrue($has($this->company));
        $this->assertSame(['rooms', 'booking'], array_slice($steps($this->company), 0, 2));
        foreach ([$this->signUp('restaurant'), $this->signUp('retail'), $this->signUp('hotel', true)] as $c) {
            $this->assertFalse($has($c));
            $this->assertNotContains('rooms', $steps($c));
        }
    }

    public function test_one_hotel_cannot_open_another_hotels_booking(): void
    {
        $id = $this->book('101', 1, 2);
        $other = $this->signUp('hotel');
        $h = new Hotel(DB::table('tbl_companies')->where('id', $other->id)->first(), (int) DB::table('tbl_outlets')->where('company_id', $other->id)->value('id'));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $h->booking($id);
    }
}
