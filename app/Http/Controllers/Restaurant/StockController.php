<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Stock;
use App\Support\Tenant;
use App\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Stock of a shop: how many of each item are left and what they are worth, found by name or barcode. */
class StockController extends Controller
{
    public function index(Request $r, Tenant $t)
    {
        abort_unless($t->can('view', 129), 403, 'Your role does not allow stock. Ask the owner to give you access.');
        if (! $t->isRetail()) {
            return redirect('Inventory/index');   // kitchens count ingredients, on the older page
        }
        abort_unless($t->outletId, 403, 'Choose an outlet first.');
        $rows = (new Stock($t->company->id, $t->outletId))->items()->each(function ($s) {
            $s->state = $s->stock_left <= 0 ? 'out' : ($s->stock_left <= $s->alert ? 'low' : 'ok');
            // Goods sold before they were entered count below zero, but are worth nothing on the shelf.
            $s->cost_value = max(0, $s->stock_left) * $s->cost;
            $s->sale_value = max(0, $s->stock_left) * $s->price;
        });
        if ($r->query('export') === 'xlsx') {
            $x = [['Item', 'Barcode or code', 'Category', 'In stock', 'Warn below', 'Buying price', 'Selling price', 'Value at buying price', 'Value at selling price', 'Expected profit']];
            foreach ($rows as $s) {
                $x[] = [$s->name, (string) $s->code, $s->category, (float) $s->stock_left, (float) $s->alert, (float) $s->cost, (float) $s->price, $s->cost_value, $s->sale_value, $s->sale_value - $s->cost_value];
            }

            return Xlsx::download('stock-'.now()->toDateString().'.xlsx', ['Stock' => $x]);
        }

        return view('restaurant.stock', ['rows' => $rows, 'company' => $t->company, 'admin' => $t->user->isAdmin(), 'canLpo' => $t->can('add', 910),
            'canReceive' => $t->can('add', 106), 'canCorrect' => $t->can('add', 131)]);
    }

    /** What the POS shows on each item: {sell_zero, items: {id: [left, warn below]}}. */
    public function left(Tenant $t): JsonResponse
    {
        abort_unless($t->can('pos_1', 73) || $t->can('view', 129), 403);
        if (! $t->isRetail() || ! $t->outletId || in_array(129, $t->blocked, true)) {
            return response()->json(['sell_zero' => true, 'items' => (object) []]);
        }

        return response()->json(['sell_zero' => (int) $t->company->gk_sell_zero === 1,
            'items' => (object) (new Stock($t->company->id, $t->outletId))->left(true)->map(fn ($s) => [(float) $s->stock_left, (float) $s->alert])->all()]);
    }

    /** The owner allows or stops selling items that are out of stock. */
    public function rule(Request $r, Tenant $t): RedirectResponse
    {
        abort_unless($t->user->isAdmin(), 403, 'Only the owner can change this.');
        $on = (int) $r->validate(['sell_zero' => ['required', 'in:0,1']])['sell_zero'];
        $t->company->forceFill(['gk_sell_zero' => $on])->save();

        return back()->with('ok', $on ? 'Items can be sold at zero stock. Their stock goes below zero until you receive more.' : 'Items that are out of stock can no longer be sold.');
    }
}
