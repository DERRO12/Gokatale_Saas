<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\MenuWriter;
use App\Services\Onboarding;
use App\Services\ProductImport;
use App\Services\RestaurantSetup;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Getting started: the checklist, a starter menu for the kind of business, and product import. */
class SetupController extends Controller
{
    public function __construct(private Onboarding $onboarding) {}

    /** Bound per request by the restaurant middleware, so it is looked up when used, not injected. */
    private function tenant(): Tenant
    {
        return app(Tenant::class);
    }

    public function index(): View
    {
        $companyId = $this->tenant()->company->id;

        return view('restaurant.setup.index', [
            'steps' => $this->onboarding->steps($companyId),
            'progress' => $this->onboarding->progress($companyId),
            'itemCount' => DB::table('tbl_food_menus')->where('company_id', $companyId)->where('del_status', 'Live')->where('parent_id', 0)->count(),
            'types' => RestaurantSetup::types(),
            'guessedType' => RestaurantSetup::detectType($this->tenant()->company->business_name),
            'canAddItems' => $this->tenant()->can('add', 234),
            'canImport' => $this->tenant()->can('upload_food_menu', 234),
            'isOwner' => $this->tenant()->user->isAdmin(),
        ]);
    }

    public function tick(string $step): RedirectResponse
    {
        abort_unless($this->tenant()->user->isAdmin(), 403);
        $this->onboarding->tick($this->tenant()->company->id, $step);

        return back()->with('ok', 'Marked as done.');
    }

    public function starter(Request $request, RestaurantSetup $setup): RedirectResponse
    {
        $type = $request->validate(['business_type' => ['required', Rule::in(array_keys(config('gokatale.business_types')))]])['business_type'];
        $outletId = $this->outletId();
        $r = DB::transaction(fn () => $setup->apply($this->tenant()->company->id, $outletId, $this->tenant()->user->id, $type,
            (string) $this->tenant()->company->country ?: 'Uganda'));

        return redirect()->route('setup.index')->with('ok', $r['items']
            ? "Added {$r['items']} starter items. Change their names and prices on the menu page."
            : 'Your menu already has these items, so nothing new was added.');
    }

    public function importForm(): View
    {
        return view('restaurant.setup.import', ['preview' => null]);
    }

    public function preview(Request $request, ProductImport $import): View|RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:2048', 'extensions:csv,txt,tsv'],
            'list' => ['nullable', 'string', 'max:300000', 'required_without:file'],
        ], ['list.required_without' => 'Choose a file or paste your list.', 'file.extensions' => 'Save the sheet as CSV first (File, Save as, CSV), or copy the cells and paste them below.']);

        $text = $request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : (string) $request->input('list');
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $parsed = $import->parse($text);
        if (! $parsed['rows']) {
            return back()->withInput()->withErrors(['list' => $parsed['errors'][0] ?? 'No items with a name and a price were found.']);
        }
        $existing = DB::table('tbl_food_menus')->where('company_id', $this->tenant()->company->id)->where('del_status', 'Live')
            ->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        foreach ($parsed['rows'] as &$row) {
            $row['exists'] = isset($existing[mb_strtolower($row['name'])]);
        }
        $request->session()->put('gk_import', $parsed['rows']);

        return view('restaurant.setup.import', ['preview' => $parsed]);
    }

    public function import(Request $request, RestaurantSetup $setup): RedirectResponse
    {
        $rows = $request->session()->pull('gk_import');
        if (! $rows) {
            return redirect()->route('setup.import');
        }
        $menu = new MenuWriter($this->tenant()->company->id, $this->tenant()->user->id);
        $retail = $this->tenant()->company->gk_business_type === 'retail';
        $added = DB::transaction(function () use ($menu, $rows, $setup, $retail) {
            $n = 0;
            $categories = [];
            $drinks = [];
            foreach ($rows as $r) {
                $cat = $categories[$r['category']] ??= $menu->category($r['category']);
                $drinks[$cat] = ($drinks[$cat] ?? 0) + ($r['kind'] === 'food' ? -1 : 1);
                $n += ($retail
                    ? $menu->product($cat, $r['name'], $r['price'], (float) ($r['cost'] ?? 0), $r['code'])
                    : $menu->item($cat, $r['name'], $r['price'], $r['kind'], $r['take_away'], $r['price'], $r['code'])) ? 1 : 0;
            }
            $menu->flush();
            if ($retail) {
                return $n;   // shops bill at the till: no kitchen tickets to route
            }
            // Order tickets for these categories: mostly-drinks categories to the bar, the rest to the kitchen.
            $setup->routeCategories($this->tenant()->company->id, $this->outletId(),
                array_keys(array_filter($drinks, fn ($v) => $v <= 0)), array_keys(array_filter($drinks, fn ($v) => $v > 0)));

            return $n;
        });

        return redirect()->route('setup.index')->with('ok', "Imported $added items. They are on the POS now.".($added < count($rows) ? ' Items already on your menu were left as they were.' : ''));
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "Name,Category,Price,Take away price,Code\n";
            echo "Chicken pilau,Local dishes,12000,12000,\n";
            echo "Rolex,Snacks,5000,5000,\n";
            echo "Soda 500ml,Drinks,2500,2500,\n";
        }, 'menu-template.csv', ['Content-Type' => 'text/csv']);
    }

    private function outletId(): int
    {
        return $this->tenant()->outletId ?: (int) DB::table('tbl_outlets')->where('company_id', $this->tenant()->company->id)
            ->where('del_status', 'Live')->orderBy('id')->value('id');
    }
}
