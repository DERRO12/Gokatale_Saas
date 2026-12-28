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
    public const MODEL = 'claude-opus-5-5';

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

    /** Free AI services with an OpenAI-style API: base address and default model. The model can be changed in Super admin. */
    public const FREE_PROVIDERS = [
        'groq' => ['Groq', 'https://api.groq.com/openai/v1', 'llama-3.3-70b-versatile'],
        'openrouter' => ['OpenRouter', 'https://openrouter.ai/api/v1', 'meta-llama/llama-3.3-70b-instruct:free'],
        'gemini' => ['Google Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-2.5-flash'],
        'custom' => ['Other (OpenAI-style API)', '', ''],
    ];

    /** The free AI service set in Super admin: [base address, model, key], or null when none is set. */
    public static function freeAi(): ?array
    {
        $key = (string) PlatformSetting::readSecret('ai_free_key');
        $p = self::FREE_PROVIDERS[PlatformSetting::read('ai_free_provider', 'groq')] ?? self::FREE_PROVIDERS['groq'];
        $base = rtrim(PlatformSetting::read('ai_free_base_url', '') ?: $p[1], '/');
        $model = PlatformSetting::read('ai_free_model', '') ?: $p[2];

        return $key !== '' && $base !== '' && $model !== '' ? [$base, $model, $key] : null;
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
        return in_array(self::engine(), ['auto', 'free'], true) && self::freeAi() !== null;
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
     * @param  list<array{role:string,content:string}>  $history  earlier turns as plain text, newest last
     * @return array{ok:bool, reply?:string, error?:string, left:int}
     */
    public function ask(array $history, string $question): array
    {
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

        if (self::useClaude() && ($out = $this->claude($messages)) !== null) return $out;
        if (self::useFree() && ($out = $this->freeAnswer($messages)) !== null) return $out;
        $this->count(-1);

        return $this->basic($question);
    }

    /** Claude (Anthropic API). Null when it could not answer, so the next way is tried. */
    private function claude(array $messages): ?array
    {
        $client = new Client(apiKey: self::apiKey(), baseUrl: config('services.anthropic.base_url') ?: null, requestOptions: ['transporter' => new GuzzleClient(['timeout' => 90.0]), 'maxRetries' => 1]);
        $tools = $this->seesFigures() ? $this->tools() : [];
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

    /**
     * A free AI service with an OpenAI-style chat API (Groq, OpenRouter, Gemini...), with the same read-only tools.
     * Null when it could not answer (no free quota left, model gone, network), so the built-in answers reply.
     */
    private function freeAnswer(array $messages): ?array
    {
        [$base, $model, $key] = self::freeAi();
        $msgs = [['role' => 'system', 'content' => $this->system()."\n\nWrite links as markdown with the path, for example [Add expense](/Expense/addEditExpense). Keep answers short."]];
        foreach ($messages as $m) $msgs[] = ['role' => $m['role'], 'content' => (string) $m['content']];
        $tools = array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['inputSchema']]],
            $this->seesFigures() ? $this->tools() : []);
        $http = fn (array $body) => \Illuminate\Support\Facades\Http::withToken($key)->acceptJson()->timeout(60)
            ->withHeaders(['HTTP-Referer' => url('/'), 'X-Title' => PlatformSetting::read('platform_name') ?: 'Gokatale POS'])
            ->post($base.'/chat/completions', $body);
        try {
            for ($round = 0; $round < 5; $round++) {
                $body = ['model' => $model, 'messages' => $msgs, 'max_tokens' => 1500, 'temperature' => 0.3];
                if ($tools) $body['tools'] = $tools;
                $res = $http($body);
                if ($res->status() === 400 && $tools) {   // some free models cannot use tools: answer without figures
                    $tools = [];
                    unset($body['tools']);
                    $res = $http($body);
                }
                if (! $res->successful()) {
                    if (in_array($res->status(), [401, 403], true)) report(new \RuntimeException('Gokatale AI: the free AI key was refused ('.$res->status().')'));
                    elseif ($res->status() !== 429) report(new \RuntimeException('Gokatale AI: free AI service answered '.$res->status().': '.mb_substr($res->body(), 0, 300)));

                    return null;
                }
                $msg = $res->json('choices.0.message') ?? [];
                $calls = $msg['tool_calls'] ?? [];
                if (! $calls) {
                    $text = trim((string) ($msg['content'] ?? ''));

                    return $text === '' ? null : ['ok' => true, 'reply' => $text, 'left' => $this->left()];
                }
                $msgs[] = ['role' => 'assistant', 'content' => $msg['content'] ?? null, 'tool_calls' => $calls];
                foreach ($calls as $c) {
                    try {
                        $args = json_decode((string) ($c['function']['arguments'] ?? '{}'), true) ?: [];
                        $out = json_encode($this->run((string) ($c['function']['name'] ?? ''), $args), JSON_UNESCAPED_UNICODE);
                    } catch (\Throwable $e) {
                        $out = 'Error: '.$e->getMessage();
                    }
                    $msgs[] = ['role' => 'tool', 'tool_call_id' => (string) ($c['id'] ?? ''), 'content' => $out];
                }
            }

            return null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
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
- Selling happens on the POS screen (/POSChecker/posAndWaiterMiddleman). Orders sent to the kitchen print a KOT (kitchen ticket) on the kitchen's printer and show on the kitchen screen.
- Menu items are added under Menu > Items and prices; each item's category decides which kitchen gets it (set kitchens under Settings > Kitchens).
- Printers are set per kitchen; the Windows and Android apps can also print each kitchen's tickets on that kitchen's own printers (Printers and settings in the app).
- The Windows app keeps selling without internet and sends sales when it is back online.
{$this->hotelHelp()}- Books (accounts), quotations and invoices are under Accounts and Sales.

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

    private function hotelHelp(): string
    {
        return ! $this->t->isHotel() ? '' : <<<'TXT'
- Hotel: rooms and prices are set under Rooms > Rooms and prices (/hotel/rooms). The front desk (/hotel) shows every room, who arrives and who leaves. Make bookings at /hotel/bookings/new; the system does not allow the same room twice for the same nights.
- To charge food or drinks to a room: check the guest in first, then on the POS pick the guest as the customer (their name shows the room number) and press "Put on room" instead of taking payment. It appears on their room bill, and they pay everything at check-out.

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

        return implode("\n", $out)."\n- Help & support /support";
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
            ['name' => 'menu_items', 'description' => 'Find menu items or products by name and show their price and category. Leave search empty to list the first 40 items.',
                'inputSchema' => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'description' => 'Part of the item name']]]],
        ];
    }

    private function run(string $name, array $in): array
    {
        return match ($name) {
            'sales_summary' => $this->salesSummary(...$this->range($in)),
            'best_sellers' => $this->bestSellers(...[...$this->range($in), max(1, min(30, (int) ($in['limit'] ?? 10))), ($in['order'] ?? 'most') === 'least']),
            'expenses' => $this->expenseFigures(...$this->range($in)),
            'staff_sales' => $this->staffSales(...$this->range($in)),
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
        $out = ['from' => $from, 'to' => $to, 'currency' => $this->t->company->currency, 'sales' => (int) $row->n, 'total' => round((float) $row->total),
            'paid' => round((float) $row->paid), 'still_owed' => round((float) $row->due), 'discounts' => round((float) $row->disc), 'tax' => round((float) $row->tax), 'by_payment_method' => $byMethod];
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) <= 62) {
            $out['by_day'] = (clone $s)->selectRaw('sale_date d, COUNT(*) n, SUM(total_payable) t')->groupBy('sale_date')->orderBy('sale_date')->get()
                ->map(fn ($r) => ['date' => $r->d, 'sales' => (int) $r->n, 'total' => round((float) $r->t)])->all();
        }

        return $out;
    }

    private function bestSellers(string $from, string $to, int $limit, bool $least): array
    {
        $ids = $this->sales($from, $to)->pluck('id');
        $rows = $ids->isEmpty() ? collect() : DB::table('tbl_sales_details')->whereIn('sales_id', $ids)->where('del_status', 'Live')
            ->selectRaw('TRIM(menu_name) item, SUM(qty) qty, SUM(menu_price_with_discount) amount')->groupBy('item')
            ->orderBy('qty', $least ? 'asc' : 'desc')->limit($limit)->get();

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
