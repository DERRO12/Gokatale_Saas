<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\RestaurantSetup;
use App\Support\QuickLists;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Gokatale: add, rename and delete simple lists (tables, tills, categories...) on one page. */
class QuickListController extends Controller
{
    public function index(string $list)
    {
        [$cfg, $t] = $this->load($list, 'view');
        $rows = $this->query($cfg, $t)->orderBy($cfg['order'])->orderBy('id')->get();
        $with = null;
        if (! empty($cfg['with']) && ($w = QuickLists::get($cfg['with'])) && $t->can('view', $w['module'])) {
            $with = ['key' => $cfg['with'], 'cfg' => $w, 'rows' => $this->query($w, $t)->orderBy($w['order'])->orderBy('id')->get(),
                'can' => ['add' => $t->can('add', $w['module']), 'update' => $t->can('update', $w['module']), 'delete' => $t->can('delete', $w['module'])]];
        }

        return view('restaurant.quick-list', [
            'title' => $cfg['title'], 'key' => $list, 'cfg' => $cfg, 'rows' => $rows, 'with' => $with,
            'areas' => $this->areas($t),
            'can' => ['add' => $t->can('add', $cfg['module']), 'update' => $t->can('update', $cfg['module']), 'delete' => $t->can('delete', $cfg['module'])],
        ]);
    }

    public function store(Request $r, string $list): JsonResponse
    {
        [$cfg, $t] = $this->load($list, 'add');
        $data = $this->clean($r, $cfg, $t, true);
        $count = ! empty($cfg['many']) ? max(1, min(50, (int) $r->input('count', 1))) : 1;
        $base = $data;
        $made = [];
        $existing = $this->query($cfg, $t)->count();
        for ($i = 0; $i < $count; $i++) {
            $row = $base;
            if ($count > 1 || $row[$this->first($cfg)] === '') {
                $row[$this->first($cfg)] = $this->autoName($cfg, $t, $base[$this->first($cfg)] ?: ucfirst($cfg['one']), $existing + $i + 1);
            }
            $row += $cfg['insert'] + ['company_id' => $t->company->id, 'del_status' => 'Live'];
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
            $id = DB::table($cfg['table'])->insertGetId($row);
            $made[] = DB::table($cfg['table'])->where('id', $id)->first();
        }

        return response()->json(['ok' => true, 'rows' => $made, 'message' => $count > 1 ? "$count {$cfg['title']} added." : ucfirst($cfg['one']).' added.']);
    }

    public function update(Request $r, string $list, int $id): JsonResponse
    {
        [$cfg, $t] = $this->load($list, 'update');
        $item = $this->query($cfg, $t)->where('id', $id)->first();
        abort_unless($item, 404);
        $data = $this->clean($r, $cfg, $t, false);
        DB::table($cfg['table'])->where('id', $id)->update($data);

        return response()->json(['ok' => true, 'row' => DB::table($cfg['table'])->where('id', $id)->first(), 'message' => 'Saved.']);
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
        if (! empty($cfg['keep_one']) && $this->query($cfg, $t)->count() <= 1) {
            return response()->json(['ok' => false, 'message' => 'Keep at least one '.$cfg['one'].'.'], 422);
        }
        DB::table($cfg['table'])->where('id', $id)->update(['del_status' => 'Deleted']);

        return response()->json(['ok' => true, 'message' => ucfirst($cfg['one']).' deleted.']);
    }

    private function load(string $list, string $right): array
    {
        $cfg = QuickLists::get($list);
        abort_unless($cfg, 404);
        $t = app(Tenant::class);
        abort_unless($t->can($right, $cfg['module']), 403, 'Your role does not allow this. Ask the restaurant owner to give you access.');

        return [$cfg, $t];
    }

    private function query(array $cfg, Tenant $t)
    {
        $q = DB::table($cfg['table'])->where('company_id', $t->company->id)->where('del_status', 'Live');

        return $cfg['scope'] === 'outlet' ? $q->where('outlet_id', $this->outlet($t)) : $q;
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
            if (! $creating && ! $r->has($col)) {
                continue;
            }
            $v = trim((string) $r->input($col, ''));
            if ($type === 'number') {
                $v = $v === '' ? ($default === '' ? '' : (string) $default) : (string) (0 + (float) $v);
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
            if ($isFirst && $v !== '') {
                $dupe = $this->query($cfg, $t)->where($col, $v);
                if (! $creating) {
                    $dupe->where('id', '!=', (int) $r->route('id'));
                }
                if ($dupe->exists()) {
                    abort(response()->json(['ok' => false, 'message' => "There is already a {$cfg['one']} called \"$v\"."], 422));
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
