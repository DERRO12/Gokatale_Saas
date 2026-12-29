<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Super admin: start a business's sales from zero, or empty it. The business, its settings, branches and logins stay.
 * Each is one database transaction (all or nothing), and a backup is saved on the server first.
 */
class BusinessData
{
    /** Kept when a business is emptied: how it is set up, who works there, and the platform's own records about it. */
    private const SETUP = ['tbl_outlets', 'tbl_users', 'tbl_roles', 'tbl_role_access', 'tbl_user_menu_access', 'tbl_user_sessions', 'tbl_payment_methods',
        'tbl_denominations', 'tbl_multiple_currencies', 'tbl_counters', 'tbl_printers', 'tbl_kitchens', 'tbl_units', 'tbl_settings', 'tbl_plugins',
        'gk_acc_accounts', 'gk_sync_receipts', 'gk_activity', 'gk_impersonations', 'gk_messages', 'gk_password_resets', 'gk_support_messages', 'gk_support_tickets'];

    /** Tables that only hold sales, orders and till sessions. */
    private const SALES = ['tbl_sales_details_modifiers', 'tbl_sales_details', 'tbl_sale_payments', 'tbl_sale_consumptions_of_modifiers_of_menus',
        'tbl_sale_consumptions', 'tbl_orders_table', 'tbl_kitchen_sales_details_modifiers', 'tbl_kitchen_sales_details', 'tbl_kitchen_sales',
        'tbl_holds_details_modifiers', 'tbl_holds_details', 'tbl_holds_table', 'tbl_holds', 'tbl_notifications', 'tbl_notification_bar_kitchen_panel',
        'tbl_running_orders', 'tbl_running_order_tables', 'tbl_carts', 'gk_wa_orders', 'tbl_register', 'tbl_sales'];

    /** Bookings that are over; guests who are in the house or still to come keep theirs. */
    private const OVER = ['out', 'cancelled', 'no_show'];

    public function __construct(private BusinessEraser $eraser, private BusinessBackup $backup) {}

    /** Removes all sales, invoices and customer payments. Stock is counted from sales, so what was sold is back in stock. */
    public function resetSales(Company $c, int $adminId): int
    {
        return $this->change($c, 'sales_reset', $adminId, $this->salesScopes($c->id), function () use ($c) {
            DB::table('gk_docs')->where('company_id', $c->id)->where('kind', 'quote')->where('status', 'converted')->update(['status' => 'accepted']);
        });
    }

    /** Removes everything except SETUP and the walk-in customer. */
    public function empty(Company $c, int $adminId): int
    {
        $scopes = array_diff_key($this->eraser->scopes($c->id), array_flip(self::SETUP));
        $walkIn = (int) $c->default_customer;
        $scopes['tbl_customers'] = fn () => DB::table('tbl_customers')->where('company_id', $c->id)->where('id', '!=', $walkIn);

        return $this->change($c, 'emptied', $adminId, $scopes, function () use ($c) {
            DB::table('tbl_outlets')->where('company_id', $c->id)->update(['food_menus' => '', 'food_menu_prices' => '{}', 'delivery_price' => '{}',
                'available_online_foods' => null, 'explore_section_items' => null]);
        });
    }

    public function salesScopes(int $id): array
    {
        $all = $this->eraser->scopes($id);
        $invoices = fn () => DB::table('gk_docs')->where('company_id', $id)->where('kind', 'invoice')->select('id');
        $over = fn () => DB::table('gk_bookings')->where('company_id', $id)->whereIn('status', self::OVER)->select('id');
        $open = fn () => DB::table('gk_bookings')->where('company_id', $id)->whereNotIn('status', self::OVER)->select('id');
        $corrections = fn () => DB::table('tbl_inventory_adjustment')->whereIn('gk_doc_id', $invoices())->select('id');

        return array_intersect_key($all, array_flip(self::SALES)) + [
            // The same table also holds what production used up; that is not a sale.
            'tbl_sale_consumptions_of_menus' => fn () => $all['tbl_sale_consumptions_of_menus']()->where(fn ($q) => $q->whereNull('production_id')->orWhere('production_id', 0)),
            // Deposits of guests who are here or still to come stay.
            'tbl_customer_due_receives' => fn () => DB::table('tbl_customer_due_receives')->where('company_id', $id)
                ->where(fn ($q) => $q->whereNull('gk_booking_id')->orWhereNotIn('gk_booking_id', $open())),
            'tbl_inventory_adjustment_ingredients' => fn () => DB::table('tbl_inventory_adjustment_ingredients')->whereIn('inventory_adjustment_id', $corrections()),
            'tbl_inventory_adjustment' => fn () => DB::table('tbl_inventory_adjustment')->whereIn('gk_doc_id', $invoices()),
            'gk_doc_items' => fn () => DB::table('gk_doc_items')->whereIn('doc_id', $invoices()),
            'gk_doc_payments' => fn () => DB::table('gk_doc_payments')->whereIn('doc_id', $invoices()),
            'gk_docs' => fn () => DB::table('gk_docs')->where('company_id', $id)->where('kind', 'invoice'),
            'gk_booking_extras' => fn () => DB::table('gk_booking_extras')->whereIn('booking_id', $over()),
            'gk_booking_rooms' => fn () => DB::table('gk_booking_rooms')->whereIn('booking_id', $over()),
            'gk_booking_payments' => fn () => DB::table('gk_booking_payments')->whereIn('booking_id', $over()),
            'gk_bookings' => fn () => DB::table('gk_bookings')->where('company_id', $id)->whereIn('status', self::OVER),
        ];
    }

    private function change(Company $c, string $what, int $adminId, array $scopes, callable $after): int
    {
        return BusinessBackup::alone($c->id, function () use ($c, $what, $adminId, $scopes, $after) {
            $this->backup->keepCopy($c, $what);
            $n = DB::transaction(function () use ($c, $what, $adminId, $scopes, $after) {
                $n = 0;
                foreach ($scopes as $table => $scope) {
                    $n += $this->eraser->wipe($table, $scope);
                }
                $after();
                $this->eraser->event($c->id, $what, null, $adminId);

                return $n;
            });
            $this->eraser->flushFiles();

            return $n;
        });
    }
}
