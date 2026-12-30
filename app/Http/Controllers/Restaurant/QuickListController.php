<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Dues;
use App\Services\RestaurantSetup;
use App\Support\QuickLists;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Gokatale: add, rename and delete simple lists (tables, tills, categories...) on one page. */
class QuickListController extends Controller
{
    /** Lists of people with a balance. */
    private const OWING = ['customers' => 'customer', 'suppliers' => 'supplier'];

    public function index(string $list)
    {
        [$cfg, $t] = $this->load($list, 'view');
        if ($t->isRetail() && in_array($list, ['tables', 'areas', 'kitchens', 'modifiers'], true) && ! request()->expectsJson()) {
            return redirect('overview');   // an old link: shops have none of these
        }
        $rows = $this->withStock($list, $t, $this->ordered($cfg, $t)->get());
        $with = null;
        if (! empty($cfg['with']) && ($w = QuickLists::get($cfg['with'])) && $t->can('view', $w['module'])) {
            $with = ['key' => $cfg['with'], 'cfg' => $w, 'rows' => $this->ordered($w, $t)->get(),
                'can' => ['add' => $t->can('add', $w['module']), 'update' => $t->can('update', $w['module']), 'delete' => $t->can('delete', $w['module'])]];
        }

        return view(request()->boolean('partial') ? 'restaurant._quick-sections' : 'restaurant.quick-list', [
            'title' => $cfg['title'], 'key' => $list, 'cfg' => $cfg, 'rows' => $rows, 'with' => $with,
            'options' => $this->options($cfg, $t) + ($with ? $this->options($with['cfg'], $t) : []),
            'can' => ['add' => $t->can('add', $cfg['module']), 'update' => $t->can('update', $cfg['module']), 'delete' => $t->can('delete', $cfg['module'])],
        ]);
    }

    public function store(Request $r, string $list): JsonResponse
    {
        [$cfg, $t] = $this->load($list, 'add');
        $data = $this->clean($r, $cfg, $t, true);
        $opening = $this->takeOpening($data);
        $this->uniqueCode($list, $t, $data, 0);
        $count = ! empty($cfg['many']) ? max(1, min(50, (int) $r->input('count', 1))) : 1;
        $base = $data;
        $made = [];
        $existing = $this->query($cfg, $t)->count();
        for ($i = 0; $i < $count; $i++) {
            $row = $base;
            if ($count > 1 || $row[$this->first($cfg)] === '') {
                $row[$this->first($cfg)] = $this->autoName($cfg, $t, $base[$this->first($cfg)] ?: ucfirst($cfg['one']), $existing + $i + 1);
            }
            $row += $cfg['insert'] + ['del_status' => 'Live'] + (($cfg['company_col'] ?? true) !== false ? ['company_id' => $t->company->id] : []);
            if (! empty($cfg['counter'])) {
                $row['counter_id'] = (int) DB::table('tbl_register')->where('outlet_id', $this->outlet($t))->where('register_status', 1)
                    ->orderByRaw('user_id = ? DESC', [$t->user->id])->orderByDesc('id')->value('counter_id');
            }
            if ($cfg['scope'] === 'outlet') {
                $row['outlet_id'] = $this->outlet($t);
            }
            if (! empty($cfg['user'])) {
                $row['user_id'] = $t->user->id;
            }
            if (! empty($cfg['printer'])) {
                $p = app(RestaurantSetup::class)->defaultPrinter($t->company->id, $this->outlet($t));
                $row += ['invoice_printer_id' => $p, 'bill_printer_id' => $p, 'added_date' => now()->toDateTimeString()];
            }
            $id = $this->insertRow($list, $cfg, $t, $row);
            if (! $id) {
                return response()->json(['ok' => false, 'message' => 'There is already an item with that name.'], 422);
            }
            if ($opening) {
                Dues::setOpening($t, self::OWING[$list], $id, $opening, $this->outlet($t));
            }
            $made[] = DB::table($cfg['table'])->where('id', $id)->first();
        }

        $made = $this->withStock($list, $t, collect($made))->all();

        return response()->json(['ok' => true, 'rows' => $made, 'message' => $count > 1 ? "$count {$cfg['title']} added." : ucfirst($cfg['one']).' added.']);
    }

    public function update(Request $r, string $list, int $id): JsonResponse
    {
        [$cfg, $t] = $this->load($list, 'update');
        $item = $this->query($cfg, $t)->where('id', $id)->first();
        abort_unless($item, 404);
        $data = $this->clean($r, $cfg, $t, false);
        $opening = $this->takeOpening($data);
        $this->uniqueCode($list, $t, $data, $id);
        DB::table($cfg['table'])->where('id', $id)->update($data + $this->derived($list, $data));
        if ($opening !== null) {
            Dues::setOpening($t, self::OWING[$list], $id, $opening, $this->outlet($t));
        }
        if ($list === 'menu-items' && isset($data['sale_price'])) {
            $this->syncPrice($t, $item, (float) $data['sale_price']);
        }

        return response()->json(['ok' => true, 'row' => $this->withStock($list, $t, collect([DB::table($cfg['table'])->where('id', $id)->first()]))->first(), 'message' => 'Saved.']);
    }

    public function destroy(string $list, int $id): JsonResponse
    {
        [$cfg, $t] = $this->load($list, 'delete');
        $item = $this->query($cfg, $t)->where('id', $id)->first();
        abort_unless($item, 404);
        if (! empty($cfg['guard'])) {
            $bind = array_merge(array_fill(0, $cfg['guard'][2] ?? 1, $id), [$t->company->id]);
            if (DB::selectOne($cfg['guard'][0], $bind)) {
                return response()->json(['ok' => false, 'message' => $cfg['guard'][1]], 422);
            }
        }
        if (isset(self::OWING[$list]) && DB::table('gk_opening_balances')->where(['company_id' => $t->company->id, 'kind' => self::OWING[$list], 'person_id' => $id])->where('amount', '>', 0)->exists()) {
            return response()->json(['ok' => false, 'message' => 'There is an opening balance for this '.$cfg['one'].'. Set it to 0 first, then delete.'], 422);
        }
        if (! empty($cfg['keep_one']) && $this->query($cfg, $t)->count() <= 1) {
            return response()->json(['ok' => false, 'message' => 'Keep at least one '.$cfg['one'].'.'], 422);
        }
        DB::table($cfg['table'])->where('id', $id)->update(['del_status' => 'Deleted']);
        if ($list === 'menu-items') {
            foreach (['tbl_food_menus_ingredients', 'tbl_food_menus_modifiers'] as $child) {
                DB::table($child)->where('food_menu_id', $id)->update(['del_status' => 'Deleted']);
            }
            DB::table('tbl_food_menus')->where('parent_id', $id)->where('company_id', $t->company->id)->update(['del_status' => 'Deleted']);
        }

        return response()->json(['ok' => true, 'message' => ucfirst($cfg['one']).' deleted.']);
    }

    private function load(string $list, string $right): array
    {
        $cfg = QuickLists::get($list);
        abort_unless($cfg, 404);
        $t = app(Tenant::class);
        abort_unless($t->can($right, $cfg['module']), 403, 'Your role does not allow this. Ask the business owner to give you access.');

        if ($list === 'menu-items' && $t->isRetail()) {   // a shop finds items by barcode and wants to see what is left
            $cfg['fields'] += ['code' => ['Barcode', 'text', false, '']];
            if (! in_array(129, $t->blocked, true)) {
                $cfg['fields'] += ['stock_left' => ['In stock', 'info', false, '']];
            }
        }

        if (isset(self::OWING[$list]) && Dues::maySetOpening($t, self::OWING[$list])) {
            $cfg['fields'] += ['opening' => ['Opening balance', 'money', false, ''], 'owes' => [$list === 'customers' ? 'Owes now' : 'We owe now', 'info', false, '']];
            $cfg['help'] .= ' Opening balance: what '.($list === 'customers' ? 'they already owed you' : 'you already owed them').' before Gokatale.';
        }

        return [$cfg, $t];
    }

    /** Takes the opening balance out of what was typed: it is not a column of the list. */
    private function takeOpening(array &$data): ?float
    {
        $v = $data['opening'] ?? null;
        unset($data['opening']);

        abort_if((float) $v < 0, response()->json(['ok' => false, 'message' => 'The opening balance cannot be below 0.'], 422));

        return $v === null ? null : (float) $v;
    }

    private function withOwing(string $list, Tenant $t, $rows)
    {
        $outlet = $this->outlet($t);
        $open = DB::table('gk_opening_balances')->where('kind', self::OWING[$list])->where('outlet_id', $outlet)->when($rows->count() === 1, fn ($q) => $q->where('person_id', $rows->first()->id))->pluck('amount', 'person_id');
        $owed = Dues::balances(self::OWING[$list], [$outlet]);

        return $rows->each(function ($row) use ($open, $owed) {
            $row->opening = (float) ($open[$row->id] ?? 0) ?: '';
            $row->owes = abs($owed[$row->id] ?? 0) < 0.5 ? '' : number_format($owed[$row->id]);
        });
    }

    /** Adds what is left of each item, for a shop's item list, and what people owe. */
    private function withStock(string $list, Tenant $t, $rows)
    {
        if (isset(self::OWING[$list]) && $rows->isNotEmpty() && Dues::maySetOpening($t, self::OWING[$list])) {
            return $this->withOwing($list, $t, $rows);
        }
        if ($list !== 'menu-items' || ! $t->isRetail() || $rows->isEmpty()) {
            return $rows;
        }
        $left = (new \App\Services\Stock($t->company->id, $this->outlet($t)))->left();

        return $rows->each(fn ($row) => $row->stock_left = isset($left[$row->id]) ? gk_stock_text($left[$row->id]->stock_left) : '');
    }

    /** Two items with one barcode would make the scanner pick the wrong one. An empty barcode keeps the old code. */
    private function uniqueCode(string $list, Tenant $t, array &$data, int $id): void
    {
        if ($list !== 'menu-items' || ! array_key_exists('code', $data)) {
            return;
        }
        if ($data['code'] === '') {
            unset($data['code']);

            return;
        }
        $same = DB::table('tbl_food_menus')->where('company_id', $t->company->id)->where('del_status', 'Live')->where('code', $data['code'])->where('id', '!=', $id)->value('name');
        if ($same) {
            abort(response()->json(['ok' => false, 'message' => "\"$same\" already has this barcode."], 422));
        }
    }

    private function query(array $cfg, Tenant $t)
    {
        $q = DB::table($cfg['table'])->where('del_status', 'Live');
        if (($cfg['company_col'] ?? true) !== false) {
            $q->where('company_id', $t->company->id);
        }

        foreach ($cfg['where'] ?? [] as $col => $val) {
            $q->where($col, $val);
        }

        return $cfg['scope'] === 'outlet' ? $q->where('outlet_id', $this->outlet($t)) : $q;
    }

    /** All lists on one page, as tabs. */
    public function hub()
    {
        $t = app(Tenant::class);
        $tabs = [];
        $shop = $t->isRetail();
        foreach (QuickLists::hub() as $group => $keys) {
            if ($shop) {   // a shop has no tables, ingredients or delivery riders
                $keys = array_values(array_diff($keys, ['tables', 'ingredients', 'ingredient-categories', 'delivery-partners']));
                $group = ['Menu' => 'Items', 'Floor' => 'Tills'][$group] ?? $group;
            }
            foreach ($keys as $k) {
                $c = QuickLists::get($k);
                if ($c && $t->can('view', $c['module'])) {
                    $tabs[$group][$k] = $c['title'].(! empty($c['with']) ? ' and '.strtolower(QuickLists::get($c['with'])['title']) : '');
                }
            }
        }
        abort_unless($tabs, 403, 'Your role does not allow this. Ask the business owner to give you access.');

        return view('restaurant.quick-hub', ['title' => 'Quick edit', 'tabs' => $tabs]);
    }

    private function ordered(array $cfg, Tenant $t)
    {
        [$col, $dir] = is_array($cfg['order']) ? $cfg['order'] : [$cfg['order'], 'asc'];
        $q = $this->query($cfg, $t)->orderBy($col, $dir)->orderBy('id', $dir);

        return isset($cfg['limit']) ? $q->limit($cfg['limit']) : $q;
    }
    private function options(array $cfg, Tenant $t): array
    {
        $out = [];
        foreach ($cfg['fields'] as $col => $f) {
            if ($f[1] === 'area') {
                $out[$col] = $this->areas($t)->all();
            } elseif ($f[1] === 'select') {
                [$src, $label] = $f[4];
                $out[$col] = DB::table($src)->where('company_id', $t->company->id)->where('del_status', 'Live')->orderBy($f[4][2] ?? $label)->pluck($label, 'id')->all();
            }
        }

        return $out;
    }

    /** Menu items go through the same writer as signup, so every outlet's menu and prices get them. */
    private function insertRow(string $list, array $cfg, Tenant $t, array $row): ?int
    {
        if ($list === 'menu-items') {
            $w = new \App\Services\MenuWriter($t->company->id, $t->user->id);
            $id = $t->isRetail()
                ? $w->product((int) $row['category_id'], (string) $row['name'], (float) $row['sale_price'], 0, $row['code'] ?? null)
                : $w->item((int) $row['category_id'], (string) $row['name'], (float) $row['sale_price']);
            $w->flush();

            return $id;
        }
        if ($list === 'ingredients') {
            $n = DB::table('tbl_ingredients')->where('company_id', $t->company->id)->count() + 1;
            $row += ['code' => 'ING-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT)] + $this->derived($list, $row);
        }

        return DB::table($cfg['table'])->insertGetId($row);
    }

    /** Columns the old screens keep in step with the ones shown here. */
    private function derived(string $list, array $data): array
    {
        $out = [];
        if ($list === 'ingredients') {
            if (array_key_exists('unit_id', $data)) {
                $out['purchase_unit_id'] = $data['unit_id'];
            }
            if (array_key_exists('purchase_price', $data)) {
                $out['consumption_unit_cost'] = $data['purchase_price'];
                $out['average_consumption_per_unit'] = $data['purchase_price'];
            }
        }

        return $out;
    }

    /** A new price applies to dine-in, and to take-away and delivery where they matched the old price. */
    private function syncPrice(Tenant $t, object $item, float $price): void
    {
        $old = (float) $item->sale_price;
        $ta = (float) $item->sale_price_take_away == $old || $item->sale_price_take_away === null ? $price : (float) $item->sale_price_take_away;
        $dl = (float) $item->sale_price_delivery == $old || $item->sale_price_delivery === null ? $price : (float) $item->sale_price_delivery;
        DB::table('tbl_food_menus')->where('id', $item->id)->update(['sale_price_take_away' => $ta, 'sale_price_delivery' => $dl]);
        foreach (DB::table('tbl_outlets')->where('company_id', $t->company->id)->where('del_status', 'Live')->get(['id', 'food_menu_prices']) as $o) {
            $prices = json_decode((string) $o->food_menu_prices, true) ?: [];
            if (isset($prices['tmp'.$item->id])) {
                [$p, $pt, $pd] = array_pad(explode('||', (string) $prices['tmp'.$item->id]), 3, $old);
                $prices['tmp'.$item->id] = $price.'||'.((float) $pt == $old ? $price : $pt).'||'.((float) $pd == $old ? $price : $pd);
                DB::table('tbl_outlets')->where('id', $o->id)->update(['food_menu_prices' => json_encode($prices)]);
            }
        }
    }
    private function outlet(Tenant $t): int
    {
        return (int) ($t->outletId ?: ($t->outletIds()[0] ?? 0));
    }

    private function first(array $cfg): string
    {
        return array_key_first($cfg['fields']);
    }

    private function areas(Tenant $t)
    {
        return DB::table('tbl_areas')->where('company_id', $t->company->id)->where('outlet_id', $this->outlet($t))
            ->where('del_status', 'Live')->orderBy('id')->pluck('area_name', 'id');
    }

    private function clean(Request $r, array $cfg, Tenant $t, bool $creating): array
    {
        $out = [];
        foreach ($cfg['fields'] as $col => [$label, $type, $required, $default]) {
            if ($type === 'info') {
                continue;   // shown, never typed
            }
            if (! $creating && ! $r->has($col)) {
                continue;
            }
            $v = trim((string) $r->input($col, ''));
            if ($type === 'date') {
                $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : now()->toDateString();
            } elseif ($type === 'number' || $type === 'money') {
                $v = $v === '' ? ($default === '' ? '' : (string) $default) : (string) (0 + (float) $v);
            } elseif ($type === 'select') {
                [$src, $label2] = $cfg['fields'][$col][4];
                $v = (int) $v;
                if ($v && ! DB::table($src)->where('id', $v)->where('company_id', $t->company->id)->where('del_status', 'Live')->exists()) {
                    $v = 0;
                }
                if (! $v && $required) {
                    abort(response()->json(['ok' => false, 'message' => "Choose a ".strtolower($label).' first. You can add one under Menu or Stock.'], 422));
                }
                $v = $v ?: null;
            } elseif ($type === 'area') {
                $v = (int) $v;
                if ($v && ! DB::table('tbl_areas')->where('id', $v)->where('company_id', $t->company->id)->where('del_status', 'Live')->exists()) {
                    $v = 0;
                }
                if (! $v) {
                    $v = (int) DB::table('tbl_areas')->where('company_id', $t->company->id)->where('outlet_id', $this->outlet($t))->where('del_status', 'Live')->orderBy('id')->value('id')
                        ?: DB::table('tbl_areas')->insertGetId(['outlet_id' => $this->outlet($t), 'area_name' => 'Main area', 'description' => '', 'company_id' => $t->company->id, 'del_status' => 'Live']);
                }
            }
            $isFirst = $col === $this->first($cfg);
            if ($required && $v === '' && ! ($creating && $isFirst && ! empty($cfg['many']))) {
                abort(response()->json(['ok' => false, 'message' => "$label is needed."], 422));
            }
            if (is_string($v)) {
                $v = mb_substr($v, 0, 50);
            }
            if ($isFirst && $v !== '' && ($cfg['unique'] ?? true)) {
                $dupe = $this->query($cfg, $t)->where($col, $v);
                if (! $creating) {
                    $dupe->where('id', '!=', (int) $r->route('id'));
                }
                if ($dupe->exists()) {
                    abort(response()->json(['ok' => false, 'message' => "There is already ".(preg_match('/^[aeiou]/i', $cfg['one']) ? 'an ' : 'a ')."{$cfg['one']} called \"$v\"."], 422));
                }
            }
            $out[$col] = $v;
        }

        return $out;
    }

    private function autoName(array $cfg, Tenant $t, string $base, int $n): string
    {
        $base = preg_replace('/\s*\d+$/', '', $base) ?: ucfirst($cfg['one']);
        $col = $this->first($cfg);
        while ($this->query($cfg, $t)->where($col, "$base $n")->exists()) {
            $n++;
        }

        return "$base $n";
    }
}
