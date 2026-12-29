<?php

namespace App\Services;

use Anthropic\Client;
use App\Models\PlatformSetting;
use App\Support\Tenant;
use Carbon\Carbon;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Gokatale AI: a chat helper in the back office. It explains how to do things in Gokatale (with links to
 * the right page) and, for users who may see reports, reads the business's own figures through
 * read-only tools that are always limited to the user's company and outlets. It never changes data.
 */
class Assistant
{
    public const MODEL = 'claude-opus-5-6';

    /** $t is null on the public website: then it only answers questions about Gokatale (no business data). */
    public function __construct(private ?Tenant $t, private string $visitor = '') {}

    public static function apiKey(): string
    {
        return PlatformSetting::readSecret('anthropic_api_key') ?: (string) config('services.anthropic.key', '');
    }

    /** The button shows when the super admin has switched it on; answers need the API key too. */
    public static function visible(): bool
    {
        return PlatformSetting::read('ai_assistant', '1') === '1';
    }

    public static function siteVisible(): bool
    {
        return self::visible() && PlatformSetting::read('ai_site', '1') === '1' && self::siteLimits()[0] > 0;
    }

    /** Which AI answers, chosen in Super admin: auto (Claude, then free AI, then built-in), claude, free or basic (built-in only). */
    public static function engine(): string
    {
        $e = PlatformSetting::read('ai_engine', 'auto');

        return in_array($e, ['auto', 'claude', 'free', 'basic'], true) ? $e : 'auto';
    }

    private static function useClaude(): bool
    {
        return in_array(self::engine(), ['auto', 'claude'], true) && self::apiKey() !== '';
    }

    private static function useFree(): bool
    {
        return in_array(self::engine(), ['auto', 'free'], true) && FreeAi::ready() !== [];
    }

    /** Full AI answers with the chosen service. Otherwise (or when it fails), the built-in answers reply. */
    public static function enabled(): bool
    {
        return PlatformSetting::read('ai_assistant', '1') === '1' && (self::useClaude() || self::useFree());
    }

    public static function dailyLimit(): int
    {
        return max(0, (int) PlatformSetting::read('ai_daily_limit', '40'));
    }

    /** Website visitors: questions per visitor per day, and for all visitors together. */
    public static function siteLimits(): array
    {
        return [max(0, (int) PlatformSetting::read('ai_site_visitor_limit', '10')), max(0, (int) PlatformSetting::read('ai_site_daily_limit', '300'))];
    }

    public static function siteEnabled(): bool
    {
        return self::enabled() && PlatformSetting::read('ai_site', '1') === '1' && self::siteLimits()[0] > 0;
    }

    /** Questions left today: for the business (all its users together), or for this website visitor. */
    public function left(): int
    {
        if (! $this->t) {
            [$per, $all] = self::siteLimits();

            return max(0, min($per - (int) Cache::get($this->usageKey(), 0), $all - (int) Cache::get($this->siteKey(), 0)));
        }

        return max(0, self::dailyLimit() - (int) Cache::get($this->usageKey(), 0));
    }

    private function usageKey(): string
    {
        return $this->t ? 'gk.ai.'.$this->t->company->id.'.'.today()->toDateString() : 'gk.ai.v.'.sha1($this->visitor).'.'.today()->toDateString();
    }

    private function siteKey(): string
    {
        return 'gk.ai.site.'.today()->toDateString();
    }

    private function count(int $by): void
    {
        foreach ($this->t ? [$this->usageKey()] : [$this->usageKey(), $this->siteKey()] as $k) {
            Cache::add($k, 0, now()->endOfDay());
            $by > 0 ? Cache::increment($k) : Cache::decrement($k);
        }
    }

    private function seesFigures(): bool
    {
        return $this->t !== null && $this->t->can('view', 161);   // the same right as the daily summary report
    }

    /**
     * @param  list<array{role:string,content:string,private?:bool}>  $history  earlier turns as plain text, newest last
     * @return array{ok:bool, reply?:string, error?:string, left:int}
     */
    public function ask(array $history, string $question): array
    {
        // Customers, suppliers, papers and goods are looked up here, without any outside AI: quick, free, and names stay in Gokatale.
        if ($this->t && ($found = $this->records()->answer($question)) !== null) {
            return ['ok' => true, 'reply' => $found, 'basic' => true, 'private' => true];
        }
        // Without the API key, or when today's AI questions are used up, the built-in answers reply (free, no limit).
        if (! self::enabled() || ($this->t ? false : ! self::siteEnabled()) || $this->left() <= 0) {
            return $this->basic($question);
        }
        $this->count(1);

        $messages = [];
        foreach (array_slice($history, -16) as $m) {
            $messages[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $question];
        // The free services may learn from what they are sent, so they never get the answers about people and papers.
        $public = array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['content']], array_values(array_filter(array_slice($history, -16), fn ($m) => empty($m['private']))));
        $public[] = ['role' => 'user', 'content' => $question];

        if (self::useClaude() && ($out = $this->claude($messages)) !== null) return $out;
        if (self::useFree() && ($out = $this->freeAnswer($public)) !== null) return $out;
        $this->count(-1);

        return $this->basic($question);
    }

    /** Claude (Anthropic API). Null when it could not answer, so the next way is tried. */
    private function claude(array $messages): ?array
    {
        $client = new Client(apiKey: self::apiKey(), baseUrl: config('services.anthropic.base_url') ?: null, requestOptions: ['transporter' => new GuzzleClient(['timeout' => 90.0]), 'maxRetries' => 1]);
        $tools = [...($this->seesFigures() ? $this->tools() : []), ...($this->t ? $this->recordTools() : [])];
        try {
            for ($round = 0; $round < 6; $round++) {
                $r = $client->beta->messages->create(
                    model: self::MODEL,
                    maxTokens: 16000,
                    system: [['type' => 'text', 'text' => $this->system(), 'cacheControl' => ['type' => 'ephemeral']]],
                    messages: $messages,
                    tools: $tools ?: null,
                    outputConfig: ['effort' => 'low'],
                    fallbacks: 'default',
                    betas: ['server-side-fallback-2026-07-01'],
                );
                if ($r->stopReason === 'refusal') {
                    return ['ok' => true, 'reply' => 'Sorry, I can\'t help with that one. I can help with Gokatale'.($this->t ? ' and with your business figures.' : '.'), 'left' => $this->left()];
                }
                if ($r->stopReason !== 'tool_use') {
                    $text = '';
                    foreach ($r->content as $b) {
                        if ($b->type === 'text') $text .= $b->text;
                    }

                    return ['ok' => true, 'reply' => trim($text) ?: 'Sorry, I have no answer for that. Try asking in another way.', 'left' => $this->left()];
                }
                $results = [];
                foreach ($r->content as $b) {
                    if ($b->type !== 'tool_use') continue;
                    try {
                        $out = json_encode($this->run($b->name, (array) $b->input), JSON_UNESCAPED_UNICODE);
                        $results[] = ['type' => 'tool_result', 'toolUseID' => $b->id, 'content' => $out];
                    } catch (\Throwable $e) {
                        $results[] = ['type' => 'tool_result', 'toolUseID' => $b->id, 'content' => 'Error: '.$e->getMessage(), 'isError' => true];
                    }
                }
                $messages[] = ['role' => 'assistant', 'content' => $r->content];
                $messages[] = ['role' => 'user', 'content' => $results];
            }

            return ['ok' => true, 'reply' => 'That needed too many steps. Please ask a smaller question, for example one date range at a time.', 'left' => $this->left()];
        } catch (\Anthropic\Core\Exceptions\RateLimitException|\Anthropic\Core\Exceptions\OverloadedException) {
            return null;
        } catch (\Anthropic\Core\Exceptions\AuthenticationException|\Anthropic\Core\Exceptions\PermissionDeniedException) {
            report(new \RuntimeException('Gokatale AI: the Anthropic API key was refused'));

            return null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** The free AI services, with the same read-only tools. Null when none could answer, so the built-in answers reply. */
    private function freeAnswer(array $messages): ?array
    {
        $system = $this->system()."\n\nWrite links as markdown with the path, for example [Add expense](/Expense/addEditExpense). Keep answers short."
            .($this->t ? " You cannot see single customers, suppliers, invoices or stock here. If asked, tell the user to type it as one short question, such as *balance of* and the name, *who owes us money*, *invoice* and its number, or the item name and *in stock*: Gokatale answers those itself." : '');
        $text = FreeAi::answer($system, $messages, $this->seesFigures() ? $this->tools() : [], function (string $name, array $in): string {
            try {
                return (string) json_encode($this->run($name, $in), JSON_UNESCAPED_UNICODE);
            } catch (\Throwable $e) {
                return 'Error: '.$e->getMessage();
            }
        });

        return $text === null ? null : ['ok' => true, 'reply' => $text, 'left' => $this->left()];
    }

    /** The built-in answers (see AssistantLocal): pages, how-tos, plans and quick figures, without the Claude API. */
    private function basic(string $question): array
    {
        try {
            $reply = (new AssistantLocal($this, $this->t))->answer($question);
        } catch (\Throwable $e) {
            report($e);
            $reply = 'Sorry, I could not answer that. Please try again'.($this->t ? ' or ask in [Help and support](/support).' : '.');
        }

        return ['ok' => true, 'reply' => $reply, 'basic' => true];
    }

    public function canSeeFigures(): bool
    {
        return $this->seesFigures();
    }

    /** Runs one of the read-only figure tools (for the built-in answers). */
    public function tool(string $name, array $in): array
    {
        return $this->run($name, $in);
    }

    /** The back-office pages this user may open: label, path, group, parent. */
    public function pageList(): array
    {
        require_once resource_path('gk/sidenav.php');
        $groups = gk_sidenav_groups($this->t->navFlags());
        $can = function (string $k): bool {
            if ($k === '') return true;
            [$f, $m] = array_pad(explode('-', $k, 2), 2, '');

            return $m === '' || $this->t->can($f, $m);
        };
        $out = [];
        foreach ($groups as $group => $items) {
            foreach ($items as $it) {
                $subs = array_filter($it[5] ?? [], fn ($s) => $can((string) ($s[2] ?? '')));
                if (! $subs && ! $can((string) ($it[2] ?? ''))) continue;
                if (! $subs) $out[] = ['label' => $it[0], 'path' => $it[1], 'group' => is_string($group) ? $group : '', 'parent' => ''];
                foreach ($subs as $s) $out[] = ['label' => $s[0], 'path' => $s[1], 'group' => is_string($group) ? $group : '', 'parent' => $it[0]];
            }
        }
        $out[] = ['label' => 'Help and support', 'path' => 'support', 'group' => '', 'parent' => ''];

        return $out;
    }

    /* ------------------------------------------------------------------ prompt */

    private function system(): string
    {
        if (! $this->t) return $this->siteSystem();
        $c = $this->t->company;
        $u = $this->t->user;
        $retail = $this->t->isRetail();
        $kind = \App\Support\BusinessKind::of($c);
        $type = $retail === \App\Support\BusinessKind::isRetail($kind) ? mb_strtolower(\App\Support\BusinessKind::label($kind)) : ($retail ? 'shop or supermarket' : 'restaurant');
        $figures = $this->seesFigures()
            ? 'You can read this business\'s own figures with your tools (sales, best sellers, expenses, staff sales, menu prices). Use them whenever a question needs numbers, and never guess a figure. Say which dates the numbers cover.'
            : 'This user is not allowed to see sales figures or reports. If they ask for them, say kindly that the owner can give them that right under Settings > Roles.';

        return <<<TXT
You are Gokatale AI, the helper inside Gokatale POS, a point of sale and back office system for restaurants, bars, cafes, hotels and shops in Uganda and East Africa.

You are talking to {$u->full_name} ({$this->role()}) of "{$c->business_name}", a {$type}. Money is in {$c->currency}.

What you do:
- Explain how to do things in Gokatale step by step, and link to the page: write links as markdown with the path from the list below, for example [Add expense](/Expense/addEditExpense).
- Answer questions about the business. {$figures}
- Give practical advice for running the business (pricing, cutting waste, slow days, staff), based on their figures when you have them.

How you write:
- Short, friendly and simple. Most users read on a phone. Use short lists for steps. No tables unless asked.
- Reply in the language the user writes in (English, Luganda, Swahili, or another).
- Write money like {$c->currency} 25,000.
- You cannot change anything in the system yourself. Tell the user where to do it.
- If you are not sure how something works in Gokatale, say so and point to Help & support (/support) instead of guessing.
- Only talk about this business and Gokatale. You never see other businesses' data.

Useful to know:
{$this->howItWorks($retail)}

This business's account and limits:
{$this->account()}

Gokatale plans (prices per month in UGX):
{$this->plans()}

Help from people: {$this->contacts()}. Apps: Windows and Android apps at /download.

Pages this user can open:
{$this->pages()}

Today is {$this->today()}.
TXT;
    }

    /** Plan, subscription, how much of the plan is used, and this assistant's own limit. */
    private function account(): string
    {
        $c = $this->t->company;
        $st = app(SubscriptionService::class)->state($c);
        $plan = $c->plan_id ? DB::table('tbl_pricing_plans')->where('id', $c->plan_id)->first() : null;
        $users = DB::table('tbl_users')->where('company_id', $c->id)->where('del_status', 'Live')->count();
        $outlets = DB::table('tbl_outlets')->where('company_id', $c->id)->where('del_status', 'Live')->count();
        $l = [];
        $l[] = '- Plan: '.($plan ? $plan->plan_name : 'none').'; status: '.$st['status']
            .($st['ends_at'] ? ', ends '.Carbon::parse($st['ends_at'])->format('j M Y').' ('.$st['days_left'].' days left)' : '')
            .'. Renew or upgrade at /plan (My plan) or /upgrade.';
        if ($plan) {
            $l[] = '- Users: '.$users.' of '.($plan->number_of_maximum_users ?: 'unlimited').'; outlets (branches): '.$outlets.' of '.($plan->number_of_maximum_outlets ?: 'unlimited').'.';
        }
        if ($this->t->blocked) {
            require_once resource_path('gk/plan_features.php');
            $names = array_unique(array_filter(array_map(function ($m) { $k = gk_plan_feature_of_module((int) $m); return $k ? (gk_plan_features()[$k][0] ?? null) : null; }, $this->t->blocked)));
            $l[] = '- Not in this plan (needs an upgrade): '.($names ? implode(', ', $names) : 'some modules').'.';
        }
        if ($this->t->noApps) $l[] = '- The Windows and Android apps are not in this plan.';
        $l[] = '- This assistant: '.self::dailyLimit().' questions a day for the whole business (the chat window shows how many are left).';
        if ($this->t->supportSession) $l[] = '- This is Gokatale support looking at the account.';

        return implode("\n", $l);
    }

    private function plans(): string
    {
        return DB::table('tbl_pricing_plans')->where('del_status', 'Live')->orderBy('monthly_cost')->get()
            ->map(fn ($p) => '- '.$p->plan_name.': '.number_format((float) $p->monthly_cost).' a month, up to '.($p->number_of_maximum_users ?: 'unlimited').' users and '
                .($p->number_of_maximum_outlets ?: 'unlimited').' outlets'.($p->gk_features ? ' (basic features only)' : ' (all features)'))->implode("\n");
    }

    private function contacts(): string
    {
        $c = array_filter(['WhatsApp '.PlatformSetting::read('support_whatsapp', '') => PlatformSetting::read('support_whatsapp', ''),
            'phone '.PlatformSetting::read('support_phone', '') => PlatformSetting::read('support_phone', ''),
            'email '.PlatformSetting::read('support_email', '') => PlatformSetting::read('support_email', '')]);

        return ($c ? implode(', ', array_keys($c)).', or ' : '').'a support ticket at /support';
    }

    /** The public website: questions from people deciding whether to use Gokatale. */
    private function siteSystem(): string
    {
        $name = PlatformSetting::read('platform_name');
        $trial = PlatformSetting::read('default_trial_days');
        $users = implode('; ', array_map(fn ($c) => trim($c['name'].($c['town'] ? ', '.$c['town'] : '')), \App\Http\Controllers\Site\SeoController::customers()));
        $users = $users !== '' ? "\nBusinesses that use it (you may mention them when asked who uses it): {$users}." : '';

        return <<<TXT
You are Gokatale AI on the website of {$name}, a point of sale (POS) and back office system for restaurants, bars, cafes, hotels, fast food and shops in Uganda and East Africa. You talk to visitors who are deciding whether to use it.

What Gokatale does: a POS that works on any phone, tablet or computer in the browser, plus Windows and Android apps (the Windows app keeps selling without internet); kitchen and bar screens and kitchen ticket (KOT) printing to each kitchen's own printer; waiter screen and tables; menu with modifiers, recipes and stock that goes down as you sell; purchases, suppliers and expenses; customers, customer credit and loyalty points; mobile money, cash and card payments; more than 30 reports including the Z report, best sellers and profit; books of accounts (cash book, profit and loss, balance sheet, cash flow); quotations and invoices; WhatsApp ordering page for customers; several outlets (branches) and staff roles; daily sales summary to the owner; a built-in AI assistant.
For shops, supermarkets, pharmacies and hardware stores: barcode sales, product stock and suppliers, without the restaurant parts.
For hotels, lodges and guest houses (paid plans and the free trial): rooms with prices, bookings on a room calendar, check-in and check-out, a page where guests ask for a room, and one bill for the room, food, drinks and extras.
Visitors who are not sure what they need can answer a few short questions at /start.

Plans (prices per month in UGX):
{$this->plans()}
Every new business gets a {$trial}-day free trial with all features, no card needed. Sign up at /signup. Prices: /pricing. Apps: /download.

Contact: {$this->contacts()}.

How you write: short, friendly and simple; reply in the visitor's language (English, Luganda, Swahili or another); write links as markdown, for example [Start free trial](/signup). Only talk about Gokatale and running a business with it. Do not invent features or prices that are not listed here; if you are not sure, suggest contacting the team. You cannot see any business's data and cannot log anyone in or change accounts; for account problems, send them to the contacts above.

Today is {$this->today()}.{$users}
TXT;
    }

    private function role(): string
    {
        $u = $this->t->user;
        if ($u->isAdmin()) return 'owner';

        return (string) ($u->designation ?: 'staff');
    }

    private function today(): string
    {
        return now()->format('l j F Y, H:i');
    }

    /** How the main things work, for this kind of business only. */
    private function howItWorks(bool $retail): string
    {
        $l = $retail ? [
            'Selling happens on the POS screen (/POSChecker/posAndWaiterMiddleman): scan the barcode or search the product, then take the payment.',
            'Products are added under Items > Items and prices (/manage/menu-items). Print barcode labels at /foodMenu/foodMenuBarcode.',
            'Stock goes up with purchases (/Purchase/addEditPurchase) and down with sales. See Stock levels and Running low.',
        ] : [
            'Selling happens on the POS screen (/POSChecker/posAndWaiterMiddleman). Orders sent to the kitchen print a KOT (kitchen ticket) on the kitchen\'s printer and show on the kitchen screen.',
            'Menu items are added under Menu > Items and prices; each item\'s category decides which kitchen gets it (set kitchens under Settings > Kitchens).',
            'Printers are set per kitchen; the Windows and Android apps can also print each kitchen\'s tickets on that kitchen\'s own printers (Printers and settings in the app).',
            'Stock goes down with sales when items have a recipe (Item details).',
        ];
        $l[] = 'The Windows app keeps selling without internet and sends sales when it is back online.';
        $l[] = 'Online orders (/whatsapp-orders): the business has its own order page with a link and a QR code. Orders arrive there and on WhatsApp.';
        $l[] = 'Receipts can be sent as PDF, by email or on WhatsApp (/documents/receipts). Quotations, invoices and purchase orders (LPO) are under Sales and Purchases.';
        $l[] = 'Customers who buy on credit: the debt shows in Customer balances, and money they bring is recorded with Take a customer payment.';
        $l[] = 'Books (cash book, profit and loss, balance sheet) are under Accounts.';

        return '- '.implode("\n- ", $l).$this->hotelHelp();
    }

    private function hotelHelp(): string
    {
        return ! $this->t->isHotel() ? '' : "\n".<<<'TXT'
- Hotel: rooms and prices are set under Rooms > Rooms and prices (/hotel/rooms). The front desk (/hotel) shows every room, who arrives and who leaves. Make bookings at /hotel/bookings/new; the system does not allow the same room twice for the same nights.
- To charge food or drinks to a room: check the guest in first, then on the POS pick the guest as the customer (their name shows the room number) and press "Put on room" instead of taking payment. It appears on their room bill, and they pay everything at check-out.
- Guests can ask for a room themselves on the hotel's own page once the owner switches it on in Rooms and prices. A room is held only after the hotel confirms.
TXT;
    }

    /** The back-office menu, as far as this user may open it. */
    private function pages(): string
    {
        require_once resource_path('gk/sidenav.php');
        $groups = gk_sidenav_groups($this->t->navFlags());
        $can = function (string $k): bool {
            if ($k === '') return true;
            [$f, $m] = array_pad(explode('-', $k, 2), 2, '');

            return $m === '' || $this->t->can($f, $m);
        };
        $out = [];
        foreach ($groups as $group => $items) {
            $lines = [];
            foreach ($items as $it) {
                $subs = array_filter($it[5] ?? [], fn ($s) => $can((string) ($s[2] ?? '')));
                if (! $subs && ! $can((string) ($it[2] ?? ''))) continue;
                $lines[] = '- '.$it[0].($subs ? ': '.implode('; ', array_map(fn ($s) => $s[0].' /'.$s[1], $subs)) : ' /'.$it[1]);
            }
            if ($lines) $out[] = (is_string($group) ? $group : 'Main').":\n".implode("\n", $lines);
        }

        return implode("\n", $out);
    }

    /* ------------------------------------------------------------------ tools (read only) */

    private function tools(): array
    {
        $range = [
            'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD'],
            'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD (same as from for one day)'],
        ];

        return [
            ['name' => 'sales_summary', 'description' => 'Completed sales between two dates: number of sales, total, amount paid and still owed, discounts, tax, takings by payment method, and the total for each day when the range is 62 days or less.',
                'inputSchema' => ['type' => 'object', 'properties' => $range, 'required' => ['from', 'to']]],
            ['name' => 'best_sellers', 'description' => 'Items sold between two dates with quantity and amount, best first. Use order "least" to find slow sellers.',
                'inputSchema' => ['type' => 'object', 'properties' => $range + [
                    'limit' => ['type' => 'integer', 'description' => 'How many items, 1 to 30 (default 10)'],
                    'order' => ['type' => 'string', 'enum' => ['most', 'least'], 'description' => 'most (default) or least sold'],
                ], 'required' => ['from', 'to']]],
            ['name' => 'expenses', 'description' => 'Expenses between two dates: total and per expense type, with the largest ones.',
                'inputSchema' => ['type' => 'object', 'properties' => $range, 'required' => ['from', 'to']]],
            ['name' => 'staff_sales', 'description' => 'Completed sales between two dates per staff member (the user who made the sale and the waiter).',
                'inputSchema' => ['type' => 'object', 'properties' => $range, 'required' => ['from', 'to']]],
            ...($this->t->can('view', 175) ? [['name' => 'profit', 'description' => 'Profit between two dates: sales (invoices included), tax, cost of the goods sold, expenses and what is left.',
                'inputSchema' => ['type' => 'object', 'properties' => $range, 'required' => ['from', 'to']]]] : []),
            ['name' => 'menu_items', 'description' => 'Find menu items or products by name and show their price and category. Leave search empty to list the first 40 items.',
                'inputSchema' => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'description' => 'Part of the item name']]]],
        ];
    }

    /** @return list<string> questions to start with, for this business and this user's rights */
    public function tries(): array
    {
        $r = $this->records();

        return array_slice(array_merge($this->seesFigures() ? ['How much did we sell today?', 'What sold best this week?'] : [],
            $r->may('customers') ? ['Who owes us money?'] : [], $r->may('suppliers') ? ['How much do we owe suppliers?'] : [],
            $r->may('stock') && $this->t->isRetail() ? ['What is running low?'] : [], $r->may('invoice') ? ['Show unpaid invoices'] : [], ['How do I add an item?']), 0, 6);
    }

    public function records(): AssistantRecords
    {
        return new AssistantRecords($this->t, $this->outlets());
    }

    /** Lookups of people, papers and goods, for Claude only (its API does not learn from them). Each part checks the user's rights. */
    private function recordTools(): array
    {
        $r = $this->records();
        $one = fn (string $name, string $what, string $field, string $about) => ['name' => $name, 'description' => $what, 'inputSchema' => ['type' => 'object', 'properties' => [$field => ['type' => 'string', 'description' => $about]]]];

        return [
            ...($r->may('customers') ? [$one('customer_account', 'What a customer owes, their unpaid sales and invoices, last payments, and what they buy most. Without a name: all customers who owe money.', 'name', 'Name or phone number')] : []),
            ...($r->may('suppliers') ? [$one('supplier_account', 'What the business owes a supplier, unpaid deliveries, last payments, and what they supply most. Without a name: all suppliers owed money.', 'name', 'Name or phone number')] : []),
            $one('find_document', 'Finds an invoice, LPO, quotation, sale or goods received by its number, or by the number on the supplier\'s own invoice: goods, amounts, paid and owed.', 'number', 'For example INV-0004'),
            ...($r->may('stock') ? [$one('stock_left', 'Pieces left in stock and the price of items by name or barcode. Without a name: items running low.', 'name', 'Item name or barcode')] : []),
        ];
    }

    private function person(string $name, bool $customer): array
    {
        $r = $this->records();
        if (trim($name) === '') return $customer ? $r->customersOwing() : $r->suppliersOwed();
        if (! $r->may($customer ? 'customers' : 'suppliers')) throw new \InvalidArgumentException('This user\'s role does not allow it.');
        $table = $customer ? 'tbl_customers' : 'tbl_suppliers';
        $ids = $r->match($name, $table);
        if (count($ids) === 1) return $customer ? $r->customer($ids[0]) : $r->supplier($ids[0]);

        return ['found' => count($ids), 'which_one' => DB::table($table)->whereIn('id', array_slice($ids, 0, 10))->get(['name', 'phone'])->all()];
    }

    private function run(string $name, array $in): array
    {
        return match ($name) {
            'sales_summary' => $this->salesSummary(...$this->range($in)),
            'best_sellers' => $this->bestSellers(...[...$this->range($in), max(1, min(30, (int) ($in['limit'] ?? 10))), ($in['order'] ?? 'most') === 'least']),
            'expenses' => $this->expenseFigures(...$this->range($in)),
            'staff_sales' => $this->staffSales(...$this->range($in)),
            'profit' => $this->profit(...$this->range($in)),
            'customer_account' => $this->person((string) ($in['name'] ?? ''), true),
            'supplier_account' => $this->person((string) ($in['name'] ?? ''), false),
            'find_document' => $this->records()->documents((string) ($in['number'] ?? '')) ?: ['found' => 0],
            'stock_left' => trim((string) ($in['name'] ?? '')) === '' ? $this->records()->goods(null) : $this->records()->goods($this->records()->match($in['name'], 'tbl_food_menus')),
            'menu_items' => $this->menuItems(trim((string) ($in['search'] ?? ''))),
            default => throw new \InvalidArgumentException('Unknown tool'),
        };
    }

    /** @return array{0:string,1:string} */
    private function range(array $in): array
    {
        $from = Carbon::parse((string) ($in['from'] ?? 'today'))->toDateString();
        $to = Carbon::parse((string) ($in['to'] ?? $from))->toDateString();
        if ($to < $from) [$from, $to] = [$to, $from];
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 400) throw new \InvalidArgumentException('Ask for at most about one year at a time.');

        return [$from, $to];
    }

    private function outlets(): array
    {
        $ids = DB::table('tbl_outlets')->where('company_id', $this->t->company->id)->where('del_status', 'Live')->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (! $this->t->user->isAdmin()) $ids = array_values(array_intersect($ids, array_map('intval', $this->t->outletIds())));

        return $ids ?: [0];
    }

    private function sales(string $from, string $to)
    {
        return DB::table('tbl_sales')->where('company_id', $this->t->company->id)->whereIn('outlet_id', $this->outlets())
            ->where('del_status', 'Live')->where('order_status', 3)->whereBetween('sale_date', [$from, $to]);
    }

    private function salesSummary(string $from, string $to): array
    {
        $s = $this->sales($from, $to);
        $row = (clone $s)->selectRaw('COUNT(*) n, SUM(total_payable) total, SUM(paid_amount) paid, SUM(due_amount) due, SUM(total_discount_amount) disc, SUM(vat) tax')->first();
        $ids = (clone $s)->pluck('id');
        $byMethod = $ids->isEmpty() ? [] : DB::table('tbl_sale_payments as p')->leftJoin('tbl_payment_methods as m', 'm.id', '=', 'p.payment_id')
            ->whereIn('p.sale_id', $ids)->where(fn ($q) => $q->where('p.del_status', 'Live')->orWhereNull('p.del_status'))
            ->selectRaw('COALESCE(m.name, p.payment_name, "Other") method, SUM(p.amount) amount')->groupBy('method')->orderByDesc('amount')
            ->get()->map(fn ($r) => ['method' => $r->method, 'amount' => round((float) $r->amount)])->all();
        // Invoices are sales too, from the day on the invoice.
        $bills = DashboardStats::invoices($this->t->company->id, $this->outlets())->whereBetween('d.doc_date', [$from, $to])->get(['d.*']);
        Dues::settle($bills);
        foreach (['n' => $bills->count(), 'total' => $bills->sum('total'), 'paid' => $bills->sum('paid'), 'due' => $bills->sum('owed'), 'disc' => $bills->sum('discount'), 'tax' => $bills->sum('tax')] as $k => $v) $row->$k += $v;
        $out = ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency, 'sales' => (int) $row->n, 'of_which_invoices' => $bills->count(), 'invoices_total' => round((float) $bills->sum('total')), 'total' => round((float) $row->total),
            'paid' => round((float) $row->paid), 'still_owed' => round((float) $row->due), 'discounts' => round((float) $row->disc), 'tax' => round((float) $row->tax), 'by_payment_method' => $byMethod];
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) <= 62) {
            $out['by_day'] = (clone $s)->selectRaw('sale_date d, COUNT(*) n, SUM(total_payable) t')->groupBy('sale_date')->get()
                ->concat($bills->groupBy('doc_date')->map(fn ($l, $d) => (object) ['d' => $d, 'n' => $l->count(), 't' => $l->sum('total')])->values())
                ->groupBy('d')->map(fn ($l, $d) => (object) ['d' => $d, 'n' => $l->sum('n'), 't' => $l->sum('t')])->sortBy('d')->values()
                ->map(fn ($r) => ['date' => $r->d, 'sales' => (int) $r->n, 'total' => round((float) $r->t)])->all();
        }

        return $out;
    }

    private function profit(string $from, string $to): array
    {
        if (! $this->t->can('view', 175)) throw new \InvalidArgumentException('Your role cannot see profit. The owner can allow it in Staff, Roles and rights.');
        $s = new DashboardStats($this->t->company->id, $this->outlets());
        $all = $s->totals($from, $to);
        $cost = $s->costOfSales($from, $to);
        $spent = $this->expenseFigures($from, $to)['total'];

        return ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency, 'sales' => round((float) $all->revenue), 'tax' => round((float) $all->tax), 'cost_of_goods' => round($cost), 'expenses' => $spent,
            'profit' => round($all->revenue - $all->tax - $cost - $spent)];
    }

    private function bestSellers(string $from, string $to, int $limit, bool $least): array
    {
        $ids = $this->sales($from, $to)->pluck('id');
        $rows = $ids->isEmpty() ? collect() : DB::table('tbl_sales_details')->whereIn('sales_id', $ids)->where('del_status', 'Live')
            ->selectRaw('TRIM(menu_name) item, SUM(qty) qty, SUM(menu_price_with_discount) amount')->groupBy('item')->get();
        $rows = $rows->concat(DashboardStats::invoices($this->t->company->id, $this->outlets())->whereBetween('d.doc_date', [$from, $to])->join('gk_doc_items as i', 'i.doc_id', '=', 'd.id')
            ->selectRaw('TRIM(i.name) item, SUM(i.qty) qty, SUM(i.total) amount')->groupBy('item')->get())
            ->groupBy('item')->map(fn ($l, $item) => (object) ['item' => (string) $item, 'qty' => $l->sum('qty'), 'amount' => $l->sum('amount')])
            ->sortBy('qty', SORT_REGULAR, ! $least)->take($limit)->values();

        return ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency,
            'items' => $rows->map(fn ($r) => ['item' => $r->item, 'qty' => 0 + $r->qty, 'amount' => round((float) $r->amount)])->all()];
    }

    private function expenseFigures(string $from, string $to): array
    {
        $q = DB::table('tbl_expenses as e')->leftJoin('tbl_expense_items as i', 'i.id', '=', 'e.category_id')
            ->whereIn('e.outlet_id', $this->outlets())->where('e.del_status', 'Live')->whereBetween('e.date', [$from, $to]);

        return ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency, 'total' => round((float) (clone $q)->sum('e.amount')),
            'by_type' => (clone $q)->selectRaw('COALESCE(i.name, "Other") type, SUM(e.amount) amount, COUNT(*) n')->groupBy('type')->orderByDesc('amount')->get()
                ->map(fn ($r) => ['type' => $r->type, 'amount' => round((float) $r->amount), 'count' => (int) $r->n])->all(),
            'largest' => (clone $q)->orderByDesc('e.amount')->limit(5)->get(['e.date', 'e.amount', 'e.note', 'i.name'])
                ->map(fn ($r) => ['date' => $r->date, 'amount' => round((float) $r->amount), 'type' => $r->name, 'note' => mb_substr((string) $r->note, 0, 80)])->all()];
    }

    private function staffSales(string $from, string $to): array
    {
        $names = DB::table('tbl_users')->where('company_id', $this->t->company->id)->pluck('full_name', 'id');
        $by = fn (string $col) => $this->sales($from, $to)->selectRaw("$col uid, COUNT(*) n, SUM(total_payable) t")->groupBy($col)->orderByDesc('t')->get()
            ->filter(fn ($r) => (int) $r->uid > 0)->map(fn ($r) => ['name' => $names[$r->uid] ?? 'User '.$r->uid, 'sales' => (int) $r->n, 'total' => round((float) $r->t)])->values()->all();

        return ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency, 'by_cashier' => $by('user_id'), 'by_waiter' => $by('waiter_id')];
    }

    private function menuItems(string $search): array
    {
        $q = DB::table('tbl_food_menus as f')->leftJoin('tbl_food_menu_categories as c', 'c.id', '=', 'f.category_id')
            ->where('f.company_id', $this->t->company->id)->where('f.del_status', 'Live');
        if ($search !== '') $q->where('f.name', 'like', '%'.addcslashes($search, '%_\\').'%');

        return ['currency' => $this->t->company->currency, 'count' => (clone $q)->count(),
            'items' => $q->orderBy('f.name')->limit(40)->get(['f.name', 'f.sale_price', 'c.category_name'])
                ->map(fn ($r) => ['name' => $r->name, 'price' => round((float) $r->sale_price), 'category' => $r->category_name])->all()];
    }
}
