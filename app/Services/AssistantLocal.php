<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\PlatformSetting;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Gokatale AI without the Claude API: answers from what Gokatale already knows. It finds the right page and links it,
 * gives short how-to steps, plans and prices, contacts and blog articles, and quick figures (sales, best sellers,
 * expenses, staff sales) for a date or period. Used when no API key is set, when the AI service fails, and when the
 * day's AI questions are used up. Free: it does not count against the daily limit.
 */
class AssistantLocal
{
    public function __construct(private Assistant $ai, private ?Tenant $t) {}

    private const STOP = ['a', 'an', 'the', 'i', 'me', 'my', 'we', 'our', 'us', 'you', 'your', 'is', 'are', 'was', 'were', 'be', 'to', 'of', 'in', 'on', 'for', 'and', 'or',
        'do', 'does', 'did', 'can', 'could', 'how', 'what', 'where', 'when', 'which', 'who', 'why', 'it', 'this', 'that', 'there', 'please', 'pls', 'want', 'need', 'help',
        'with', 'from', 'at', 'by', 'about', 'show', 'tell', 'find', 'see', 'get', 'go', 'open', 'page', 'set', 'up', 'some', 'any', 'have', 'has', 'will', 'should', 'would',
        'like', 'know', 'let', 'make', 'gokatale', 'hi', 'hello', 'is', 'am', 'much', 'many', 'all', 'new', 'add', 'create'];

    /** Other words people use for the same thing. */
    private const SYN = [
        'sell' => 'pos', 'till' => 'pos', 'cashier' => 'pos', 'checkout' => 'pos', 'kot' => 'kitchen', 'chef' => 'kitchen', 'cook' => 'kitchen',
        'product' => 'item', 'products' => 'item', 'food' => 'item', 'dish' => 'item', 'drink' => 'item', 'price' => 'prices', 'menus' => 'menu',
        'inventory' => 'stock', 'employee' => 'staff', 'employees' => 'staff', 'worker' => 'staff', 'workers' => 'staff', 'user' => 'staff', 'users' => 'staff',
        'branch' => 'outlets', 'branches' => 'outlets', 'shop' => 'outlets', 'vat' => 'tax', 'momo' => 'payment', 'mobile' => 'payment', 'mpesa' => 'payment',
        'supplier' => 'suppliers', 'vendor' => 'suppliers', 'debt' => 'balances', 'owe' => 'balances', 'owes' => 'balances', 'credit' => 'balances',
        'spend' => 'expense', 'spent' => 'expense', 'costs' => 'expense', 'bill' => 'invoices', 'quote' => 'quotations', 'qr' => 'online',
        'whatsapp' => 'online', 'delivery' => 'online', 'password' => 'password', 'pin' => 'pin', 'app' => 'apps', 'download' => 'apps', 'android' => 'apps', 'windows' => 'apps',
        'subscription' => 'plan', 'pay' => 'plan', 'upgrade' => 'plan', 'billing' => 'plan', 'waiters' => 'waiter', 'tables' => 'table', 'printers' => 'kitchens', 'printer' => 'kitchens',
        'profit' => 'profit', 'loss' => 'profit', 'books' => 'accounts', 'accounting' => 'accounts', 'ledger' => 'statement', 'zreport' => 'z', 'close' => 'z',
    ];

    /** Short how-to answers. k: words that point to it; a: the answer; pages: menu words for the links under it. */
    private function howTos(): array
    {
        $shop = $this->t?->isRetail();
        $more = [];
        if ($this->t?->isHotel()) {
            $more[] = ['k' => ['room', 'rooms', 'booking', 'reservation', 'reserve', 'check in', 'check out', 'guest', 'front desk', 'put on room', 'room bill'],
                'a' => "Set your rooms and prices in **Rooms → Rooms and prices**, then make a booking in **New booking**. The **Front desk** shows who arrives and leaves; check guests in and out there. To put food on a room, check the guest in, pick the guest as the customer on the POS and press **Put on room**.",
                'pages' => ['Front desk', 'New booking', 'Rooms and prices']];
        }
        if ($shop) {
            $more[] = ['k' => ['add item', 'new item', 'menu item', 'add product', 'new product', 'change price', 'item price', 'prices'],
                'a' => "To add or change items: open **Items → Items and prices**, tap **Add**, type the name, category, price and barcode, then save. To add many at once, use the Excel list in **Getting started**.",
                'pages' => ['Items and prices', 'Categories', 'Barcode labels']];
            $more[] = ['k' => ['stock', 'inventory', 'running low', 'stock count', 'stock correction'],
                'a' => "Stock goes up when you receive goods and down with every sale and invoice, by itself. See what is left in **Stock and value**, what to buy in **Running low**, and fix a wrong count in **Stock in / out corrections**. You can also type an item's name here to see how many are left.",
                'pages' => ['Stock and value', 'Running low', 'Stock in / out corrections']];
            $more[] = ['k' => ['purchase', 'buy stock', 'supplier', 'restock', 'lpo', 'purchase order', 'receive', 'receive goods', 'stock in'],
                'a' => "1. Order: make an LPO in **Purchase orders (LPO)** and send it to the supplier.\n2. When the goods arrive, open **Stock in → Receive stock**, press **From an LPO** and pick the number. Without an LPO, pick the supplier and type the goods.\n3. Type what you paid. The rest is added to what you owe the supplier.",
                'pages' => ['Purchase orders (LPO)', 'Receive stock (new purchase)', 'Pay a supplier']];
            $more[] = ['k' => ['barcode', 'scan', 'scanner', 'price tag', 'print label'],
                'a' => "On the POS, scan a product's barcode to add it to the sale. Print barcode labels in **Barcode labels**.",
                'pages' => ['Barcode labels', 'Items and prices', 'POS']];
            $more[] = ['k' => ['printer', 'print', 'receipt'],
                'a' => "Receipts print by themselves when you take the payment. To print one again, press **Reprint** on the POS or the printer icon in **All sales**. In the Windows or Android app, choose your receipt printer in the app's printer settings.",
                'pages' => ['All sales', 'E-receipts (PDF, email, WhatsApp)']];
            $more[] = ['k' => ['make sale', 'sell', 'pos', 'till', 'print receipt'],
                'a' => "To sell: open **POS**, scan the barcode or search the product, then take the payment (cash, mobile money or card) and print the receipt.",
                'pages' => ['POS', 'All sales']];
        }

        return [
            ...$more,
            ['k' => ['make sale', 'sell', 'take order', 'new order', 'take an order', 'pos', 'till', 'close bill', 'split bill', 'print receipt'],
                'a' => "To sell: open **POS**, choose dine in (pick the table), take away or delivery, tap the items, then **Place order** to send it to the kitchen. When the customer pays, open the order, tap **Pay**, choose cash, mobile money or card, and print the receipt.",
                'pages' => ['POS', 'All sales']],
            ['k' => ['add item', 'new item', 'menu item', 'add product', 'new product', 'add food', 'change price', 'item price', 'prices'],
                'a' => "To add or change items: open **Menu → Items and prices**, tap **Add**, type the name, category and price, then save. Photos and recipes (so stock goes down as you sell) are in **Item details**.",
                'pages' => ['Items and prices', 'Categories', 'Item details']],
            ['k' => ['stock', 'inventory', 'ingredient', 'running low', 'stock count', 'stock correction'],
                'a' => "Stock goes down by itself when you sell items that have a recipe. See what you have in **Stock levels**, what to buy in **Running low**, and fix counts in **Stock corrections**.",
                'pages' => ['Stock levels', 'Running low', 'Stock corrections', 'Ingredients']],
            ['k' => ['purchase', 'buy stock', 'supplier', 'restock'],
                'a' => "Record what you buy in **Purchases → New purchase**: pick the supplier, add the items and quantities, and save. Stock goes up, and anything you still owe shows under the supplier.",
                'pages' => ['New purchase', 'Suppliers', 'Pay a supplier']],
            ['k' => ['expense', 'expenses', 'spent', 'spend', 'cost'],
                'a' => "Record money spent (rent, charcoal, transport, salaries) in **Expenses → Add expense**: choose the type, amount and date, then save. Expense types are in **Expense types**.",
                'pages' => ['Add expense', 'Expenses', 'Expense types']],
            ['k' => ['printer', 'print', 'kot', 'kitchen ticket', 'receipt', 'kitchen'],
                'a' => "Each kitchen or bar has its own printer: set it in **Settings → Kitchens**, and choose which categories go to which kitchen. With the Windows or Android app, open the app's printer settings to pick the printer for each kitchen and for receipts.",
                'pages' => ['Kitchens', 'Kitchen and bar screens']],
            ['k' => ['waiter', 'table', 'tables', 'area'],
                'a' => "Set up tables in **Settings → Tables and areas**. Waiters take orders on the **Waiter screen** (or the POS on a phone), and orders go to the kitchen.",
                'pages' => ['Tables and areas', 'Waiter screen', 'POS']],
            ['k' => ['staff', 'user', 'employee', 'role', 'rights', 'permission', 'cashier account', 'waiter account'],
                'a' => "Add people in **Staff → Add staff** and choose their role. A role decides what they can open: edit roles in **Roles and rights**. How many staff you can add depends on your plan.",
                'pages' => ['Add staff', 'Staff', 'Roles and rights']],
            ['k' => ['payment method', 'mobile money', 'momo', 'airtel', 'mtn', 'card', 'cash'],
                'a' => "Add or rename payment methods (Cash, MTN MoMo, Airtel Money, Card) in **Settings → Payment methods**. At the till, choose the method when you close the bill; the Z report shows totals for each.",
                'pages' => ['Payment methods', 'Z report (end of day)']],
            ['k' => ['customer', 'customers', 'loyalty', 'points', 'owes', 'credit', 'balance'],
                'a' => "Customers are in **Customers**. Sales on credit show in **Customer balances**; take a payment with **Take a customer payment**. To see one customer, type *balance of* and the name here. Loyalty points are in the reports.",
                'pages' => ['All customers', 'Customer balances', 'Take a customer payment']],
            ['k' => ['z report', 'end of day', 'close the day', 'close day', 'daily summary', 'zreport'],
                'a' => "At the end of the day open **Reports → Z report (end of day)** and count the cash, mobile money and card against it. The **Daily summary** shows the whole day at a glance.",
                'pages' => ['Z report (end of day)', 'Daily summary']],
            ['k' => ['report', 'reports', 'profit', 'loss', 'best selling', 'best seller'],
                'a' => "All reports are under **Reports**. The most used: Daily summary, Z report, Best-selling items, and Profit and loss.",
                'pages' => ['Daily summary', 'Best-selling items', 'Profit and loss', 'Sales by date']],
            ['k' => ['account', 'accounts', 'books', 'balance sheet', 'cash book', 'cash flow', 'accountant', 'excel'],
                'a' => "Your books are kept for you from your sales, purchases and expenses. See them in **Accounts**: cash book, profit and loss, balance sheet and cash flow, with Excel downloads for your accountant.",
                'pages' => ['Overview and money', 'Cash book', 'Balance sheet', 'Excel downloads']],
            ['k' => ['delete invoice', 'delete an invoice', 'cancel invoice', 'cancel an invoice', 'remove invoice', 'wrong invoice'],
                'a' => "Open the invoice and press **Delete invoice** at the bottom. Its goods go back into stock, its payments are removed, and it comes off your sales and the customer's balance. If it has payments, only the owner can delete it.",
                'pages' => ['Invoices', 'All sales']],
            ['k' => ['quotation', 'quote', 'invoice', 'invoices'],
                'a' => "Make a quotation in **Sales → Quotations**, turn it into an invoice when the customer agrees, and record part payments on the invoice.",
                'pages' => ['Quotations', 'Invoices']],
            ['k' => ['online order', 'online', 'whatsapp', 'qr', 'qr code', 'order link', 'my page', 'logo', 'delivery'],
                'a' => "Your own order page and QR code are in **Online orders**. Turn ordering on, add your logo, cover picture and photos under **How your page looks**, then share the link or print the QR poster. Orders come to that page and to your WhatsApp.",
                'pages' => ['Online orders']],
            ['k' => ['discount', 'promotion', 'offer', 'happy hour'],
                'a' => "Set up discounts and offers in **Sales → Promotions and discounts**. At the till you can also give a discount on one bill.",
                'pages' => ['Promotions and discounts']],
            ['k' => ['tax', 'vat', 'efris'],
                'a' => "Set your tax in **Settings → Tax**. The **Tax** report shows the tax collected for any dates.",
                'pages' => ['Tax']],
            ['k' => ['outlet', 'branch', 'branches', 'second shop'],
                'a' => "Add a branch in **Settings → Outlets**. Each outlet has its own stock, tills and sales; you see them all from one account. How many outlets you can have depends on your plan.",
                'pages' => ['Outlets', 'Transfers between outlets']],
            ['k' => ['password', 'pin', 'forgot', 'login', 'log in', 'sign in'],
                'a' => "Change your password in **My account → Change password** and your till PIN in **Change PIN**. If a staff member forgot theirs, the owner can set a new one in **Staff**.",
                'pages' => ['Change password', 'Change PIN', 'Staff']],
            ['k' => ['plan', 'subscription', 'upgrade', 'renew', 'pay for', 'billing', 'price of gokatale', 'how much is gokatale'],
                'a' => "See your plan, what it allows and when it ends in **My plan and billing**. Choose a plan there to upgrade or renew; you get the payment details, and your plan is extended as soon as the payment arrives.",
                'pages' => ['My plan and billing']],
            ['k' => ['app', 'apps', 'download', 'android', 'windows', 'offline', 'internet'],
                'a' => "Get the Windows and Android apps from **Get the apps**. The Windows app keeps selling without internet and sends the sales when the connection is back.",
                'pages' => ['Get the apps (Windows, Android)']],
            ['k' => ['support', 'problem', 'not working', 'error', 'contact', 'complain', 'call'],
                'a' => "For help from the Gokatale team, open **Help and support** and send a ticket, or contact us: ".$this->contacts().'.',
                'pages' => ['Help and support']],
        ];
    }

    public function answer(string $question): string
    {
        $q = $this->norm($question);
        if ($q === '' || preg_match('/^(hi|hello|hey|hallo|good (morning|afternoon|evening)|oli otya|habari|mambo|jambo|thanks?|thank you|webale)\b/', $q)) {
            return $this->hello(str_starts_with($q, 'thank') || str_starts_with($q, 'webale'));
        }
        if ($this->t && $this->ai->canSeeFigures() && ($fig = $this->figures($q))) {
            return $fig;
        }
        if (! $this->t) {
            return $this->siteAnswer($q);
        }

        return $this->officeAnswer($q);
    }

    /* ------------------------------------------------------------------ back office */

    private function officeAnswer(string $q): string
    {
        $pages = $this->ai->pageList();
        $best = $this->bestHowTo($q);
        // A page named in the question wins, unless the how-to is about that page.
        $named = [];
        foreach ($pages as $p) {
            $label = $this->norm(preg_replace('/\s*\(.*\)\s*/', '', $p['label']));
            if (strlen($label) >= 4 && (str_contains($label, ' ') || $label === trim($q, ' ?!.')) && preg_match('/\b'.preg_quote($label, '/').'\b/', $q)) $named[$p['path']] ??= $p;
        }
        if ($named && (! $best || ! array_intersect(array_map(fn ($p) => $p['label'], $named), $best['pages']))) {
            return 'Here it is:'."\n\n".$this->linkList(array_values($named));
        }
        if ($best) {
            $links = [];
            foreach ($best['pages'] as $label) {
                foreach ($pages as $p) {
                    if (strcasecmp($p['label'], $label) === 0) { $links[$p['path']] ??= $p; break; }
                }
            }
            $out = $best['a'];
            if ($links) $out .= "\n\n".$this->linkList(array_values($links));
            elseif ($best['pages']) $out .= "\n\nYour role cannot open these pages. Ask the owner if you need them.";

            return $out;
        }
        $found = $this->searchPages($q, $pages);
        if ($found) {
            return "These pages look right:\n\n".$this->linkList($found);
        }

        return "I am not sure about that one. Try a few words, for example *add expense*, *sales today*, *best sellers this week* or *printer*.\n\nYou can also ask the team in [Help and support](/support).";
    }

    /* ------------------------------------------------------------------ public website */

    private function siteAnswer(string $q): string
    {
        $name = PlatformSetting::read('platform_name') ?: 'Gokatale POS';
        if (preg_match('/\b(who (uses|is using)|customers|clients|used by|references?|which (businesses|companies|restaurants|shops))\b/', $q) && ($users = \App\Http\Controllers\Site\SeoController::customers())) {
            return "Some of the businesses using {$name}:\n".implode("\n", array_map(fn ($c) => '- **'.$c['name'].'**'.($c['town'] ? ', '.$c['town'] : '').($c['kind'] ? ' ('.$c['kind'].')' : ''), $users))."\n\nYou can [start free](/signup) the same way.";
        }
        if (preg_match('/\b(price|prices|pricing|cost|how much|plan|plans|package|fee|subscription|free)\b/', $q)) {
            $trial = (int) PlatformSetting::read('default_trial_days');

            return "**Plans** (per month):\n".$this->plansList()."\n\n".($trial ? "Every new business gets a {$trial}-day free trial with all features, no card needed. " : '')
                ."[See pricing](/pricing) or [start now](/signup).";
        }
        if (preg_match('/\b(sign ?up|register|start|trial|create account|open account|join)\b/', $q)) {
            return "Starting takes about 2 minutes: [sign up here](/signup). Your menu, tables and till are set up for you, and you can sell the same day. No card needed.";
        }
        if (preg_match('/\b(download|app|apps|android|windows|offline|internet|phone|tablet|computer|laptop)\b/', $q)) {
            return "$name works in the browser on any phone, tablet or computer. There is also a **Windows app** that keeps selling without internet, and an **Android app**. [Download the apps](/download).";
        }
        if (preg_match('/\b(contact|call|phone number|whatsapp|email|talk|support|help|demo)\b/', $q)) {
            $c = $this->contacts();

            return 'Talk to the team: '.$c.(str_contains($c, 'green') ? '.' : '. You can also tap the green WhatsApp button on this page.');
        }
        if (preg_match('/\b(log ?in|sign ?in|password|account)\b/', $q)) {
            return "[Log in here](/Authentication/index). If you forgot your password, use *Forgot password* on the login page, or contact us: ".$this->contacts().'.';
        }
        $features = [
            ['/\b(stock|inventory|ingredient|recipe)/', 'Stock goes down by itself as you sell, with recipes, purchases, suppliers, waste and a *running low* list.'],
            ['/\b(kitchen|kot|printer|print|chef|bar)/', 'Orders print at each kitchen or bar on its own printer, or show on a kitchen screen, so nothing gets lost.'],
            ['/\b(mobile money|momo|airtel|mtn|payment|pay|card|cash)/', 'Take cash, MTN and Airtel mobile money and card, with split payments; the Z report shows each total at the end of the day.'],
            ['/\b(report|profit|account|books|accountant|tax|vat)/', 'More than 30 reports (Z report, best sellers, profit), plus books of accounts: cash book, profit and loss, balance sheet and Excel downloads.'],
            ['/\b(online|whatsapp|order|qr|delivery)/', 'Every business gets its own order page with its logo, photos and menu, a QR code to print, and orders that arrive on WhatsApp.'],
            ['/\b(staff|waiter|cashier|employee|role)/', 'Each staff member has their own login and role, and you see who sold what, voids and discounts.'],
            ['/\b(hotel|lodge|guest ?house|room|rooms|booking|reservation|check ?in)/', 'Hotels and lodges get rooms with prices, a booking calendar, check-in and check-out, and one bill for the room, food and drinks.'],
            ['/\b(shop|supermarket|retail|barcode|boutique|pharmacy)/', 'It works for shops and supermarkets too: barcodes, stock, suppliers and fast checkout.'],
            ['/\b(branch|branches|outlet|outlets)/', 'Run several branches from one account, each with its own stock and sales.'],
        ];
        $hits = [];
        foreach ($features as [$re, $text]) if (preg_match($re, $q)) $hits[] = '- '.$text;
        $posts = $this->blogSearch($q);
        if ($hits || $posts) {
            return ($hits ? "Yes, $name does that:\n".implode("\n", $hits)."\n\n" : '')
                .($posts ? "Read more:\n".implode("\n", array_map(fn ($p) => '- ['.$p->title.'](/blog/'.$p->slug.')', $posts))."\n\n" : '')
                .'[Start free](/signup) to try it in your business.';
        }

        return "$name is a POS and back office for restaurants, bars, cafés, hotels and shops: orders by table, kitchen tickets, stock, mobile money, reports and your own online order page.\n\n"
            ."Ask me about **prices**, **the apps**, **stock**, **kitchen printing** or **online orders**, or [start free](/signup). You can also [read our tips](/blog) or contact us: ".$this->contacts().'.';
    }

    private function blogSearch(string $q): array
    {
        $words = $this->words($q);
        if (! $words) return [];
        $rows = BlogPost::live()->get(['title', 'slug', 'excerpt', 'tag']);
        $scored = [];
        foreach ($rows as $p) {
            $hay = $this->norm($p->title.' '.$p->excerpt.' '.$p->tag);
            $s = 0;
            foreach ($words as $w) if (strlen($w) > 2 && str_contains($hay, $w)) $s++;
            if ($s) $scored[] = [$s, $p];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_map(fn ($x) => $x[1], array_slice($scored, 0, 2));
    }

    /* ------------------------------------------------------------------ figures */

    private function figures(string $q): ?string
    {
        $kind = match (true) {
            (bool) preg_match('/\b(profit|gain|net income)\b/', $q) && ! preg_match('/\b(report|where|how (do|to|can))\b/', $q) => 'profit',
            (bool) preg_match('/\b(best|top|most|popular|fast(est)? moving|least|slow(est)?|worst)\b.*\b(sell|sold|seller|sellers|selling|item|items|product|products|dish|drinks?)\b|\bbest ?sellers?\b/', $q) => 'best',
            (bool) preg_match('/\b(expense|expenses|spent|spend|spending|costs)\b/', $q) => 'expenses',
            (bool) preg_match('/\b(staff|waiter|waiters|cashier|cashiers|who sold|employee)\b/', $q) && preg_match('/\b(sale|sales|sold|sell|perform|performance|best)/', $q) => 'staff',
            (bool) preg_match('/\b(sales|sold|takings|revenue|income|collected|turnover)\b|\bhow much\b.*\b(make|made|sell|earn|earned|collect)\b/', $q) => 'sales',
            default => null,
        };
        if (! $kind) return null;
        if ($kind === 'sales' && preg_match('/\b(how (do|to|can)|where)\b/', $q)) return null;   // a how-to question, not figures
        [$from, $to, $label] = $this->period($q);
        $money = fn ($v) => $this->t->company->currency.' '.number_format((float) $v);
        try {
            if ($kind === 'sales') {
                $r = $this->ai->tool('sales_summary', ['from' => $from, 'to' => $to]);
                if (! $r['sales']) return "No completed sales $label.\n\n[Open sales](/Sale/sales)";
                $out = "**Sales $label:** ".$money($r['total']).' from '.$r['sales'].' '.($r['sales'] === 1 ? 'sale' : 'sales').'.';
                if ($r['of_which_invoices']) $out .= ' Invoices are '.$money($r['invoices_total']).' of it.';
                if ($r['still_owed'] > 0) $out .= ' Still owed: '.$money($r['still_owed']).'.';
                if ($r['discounts'] > 0) $out .= ' Discounts: '.$money($r['discounts']).'.';
                if ($r['by_payment_method']) $out .= "\n\nBy payment method:\n".implode("\n", array_map(fn ($m) => '- '.$m['method'].': '.$money($m['amount']), $r['by_payment_method']));
                if (! empty($r['by_day']) && count($r['by_day']) > 1 && count($r['by_day']) <= 14) {
                    $out .= "\n\nBy day:\n".implode("\n", array_map(fn ($d) => '- '.Carbon::parse($d['date'])->format('D j M').': '.$money($d['total']), $r['by_day']));
                }

                return $out."\n\n[Daily summary](/Report/dailySummaryReport) · [Sales by date](/Report/saleReportByDate)";
            }
            if ($kind === 'profit') {
                $r = $this->ai->tool('profit', ['from' => $from, 'to' => $to]);

                return "**Profit $label:** ".$money($r['profit'])."\n\n- Sales: ".$money($r['sales']).($r['tax'] ? "\n- Tax: ".$money($r['tax']) : '')."\n- Cost of the goods sold: ".$money($r['cost_of_goods'])."\n- Expenses: ".$money($r['expenses'])
                    ."\n\nThe cost comes from the buying price saved on each item.\n\n[Profit and loss](/Report/profitLossReport)";
            }
            if ($kind === 'best') {
                $least = (bool) preg_match('/\b(least|slow(est)?|worst)\b/', $q);
                $r = $this->ai->tool('best_sellers', ['from' => $from, 'to' => $to, 'limit' => 10, 'order' => $least ? 'least' : 'most']);
                if (! $r['items']) return "Nothing sold $label.";
                $n = 0;

                return '**'.($least ? 'Slowest' : 'Best').' sellers '.$label.":**\n".implode("\n", array_map(function ($i) use (&$n, $money) {
                    return ++$n.'. '.$i['item'].': '.rtrim(rtrim(number_format((float) $i['qty'], 2), '0'), '.').' sold, '.$money($i['amount']);
                }, $r['items']))."\n\n[Best-selling items report](/Report/foodMenuSales)";
            }
            if ($kind === 'expenses') {
                $r = $this->ai->tool('expenses', ['from' => $from, 'to' => $to]);
                if (! $r['total']) return "No expenses recorded $label.\n\n[Add expense](/Expense/addEditExpense)";

                return "**Expenses $label:** ".$money($r['total'])."\n\n".implode("\n", array_map(fn ($e) => '- '.$e['type'].': '.$money($e['amount']).' ('.$e['count'].')', $r['by_type']))
                    ."\n\n[All expenses](/Expense/expenses)";
            }
            $r = $this->ai->tool('staff_sales', ['from' => $from, 'to' => $to]);
            $rows = $r['by_waiter'] ?: $r['by_cashier'];
            if (! $rows) return "No completed sales $label.";

            return '**Sales by '.($r['by_waiter'] ? 'waiter' : 'cashier')." $label:**\n".implode("\n", array_map(fn ($s) => '- '.$s['name'].': '.$money($s['total']).' ('.$s['sales'].' sales)', $rows))
                ."\n\n[Staff performance](/accounts/staff-performance)";
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }

    /** @return array{0:string,1:string,2:string} from, to and how to say it */
    private function period(string $q): array
    {
        $d = today();
        $f = fn (Carbon $a, Carbon $b, string $l) => [$a->toDateString(), $b->toDateString(), $l];
        if (preg_match_all('/\b(\d{4}-\d{2}-\d{2})\b/', $q, $m) && $m[1]) {
            $a = Carbon::parse($m[1][0]); $b = Carbon::parse($m[1][1] ?? $m[1][0]);
            if ($b < $a) [$a, $b] = [$b, $a];

            return $f($a, $b, $a->eq($b) ? 'on '.$a->format('j M Y') : 'from '.$a->format('j M').' to '.$b->format('j M Y'));
        }
        if (preg_match('/\b(\d{1,3}) days?\b/', $q, $m)) return $f($d->copy()->subDays(max(1, (int) $m[1]) - 1), $d, 'in the last '.$m[1].' days');
        if (str_contains($q, 'yesterday') || str_contains($q, 'jana')) return $f($d->copy()->subDay(), $d->copy()->subDay(), 'yesterday');
        if (str_contains($q, 'last week')) return $f($d->copy()->subWeek()->startOfWeek(), $d->copy()->subWeek()->endOfWeek(), 'last week');
        if (preg_match('/\b(this|current) week\b|\bweek\b/', $q)) return $f($d->copy()->startOfWeek(), $d, 'this week');
        if (str_contains($q, 'last month')) return $f($d->copy()->subMonthNoOverflow()->startOfMonth(), $d->copy()->subMonthNoOverflow()->endOfMonth(), 'in '.$d->copy()->subMonthNoOverflow()->format('F'));
        if (str_contains($q, 'last year')) return $f($d->copy()->subYear()->startOfYear(), $d->copy()->subYear()->endOfYear(), 'in '.$d->copy()->subYear()->year);
        if (preg_match('/\b(this|current) year\b|\byear\b/', $q)) return $f($d->copy()->startOfYear(), $d, 'this year');
        foreach (['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'] as $i => $mon) {
            if (preg_match('/\b'.$mon.'|\b'.substr($mon, 0, 3).'\b/', $q)) {
                $a = Carbon::create($d->year, $i + 1, 1)->startOfDay();
                if ($a > $d) $a->subYear();

                return $f($a, $a->copy()->endOfMonth()->min($d), 'in '.$a->format('F Y'));
            }
        }
        if (preg_match('/\b(this|current) month\b|\bmonth\b/', $q)) return $f($d->copy()->startOfMonth(), $d, 'this month');

        return $f($d, $d, 'today');
    }

    /* ------------------------------------------------------------------ helpers */

    private function hello(bool $thanks): string
    {
        if ($thanks) return 'You are welcome! Ask me anything else about Gokatale.';
        if (! $this->t) {
            return "Hello! I can tell you about Gokatale: **prices**, **the apps**, **stock**, **kitchen printing**, **online orders**, or how to [start free](/signup).";
        }
        $out = 'Hello '.trim(explode(' ', (string) $this->t->user->full_name)[0]).'! I can find any page for you and explain how to do things';
        $out .= $this->ai->canSeeFigures() ? ', and show your figures. Try:' : '. Try:';
        $tries = [...$this->ai->tries(), 'how do I add staff?'];

        return $out."\n".implode("\n", array_map(fn ($x) => '- *'.$x.'*', $tries));
    }

    private function bestHowTo(string $q): ?array
    {
        $best = null; $top = 0;
        $q = ' '.preg_replace('/\b(a|an|the|my|our|your|some|new|this|these|more|another)\b ?/', '', $q);
        foreach ($this->howTos() as $h) {
            $s = 0;
            foreach ($h['k'] as $k) {
                if (preg_match('/\b'.preg_quote($k, '/').'/', $q)) $s += str_contains($k, ' ') ? 3 : 2;
            }
            if ($s > $top) { $top = $s; $best = $h; }
        }

        return $top >= 2 ? $best : null;
    }

    /** Menu pages ranked by the words of the question. */
    private function searchPages(string $q, array $pages): array
    {
        $words = $this->words($q);
        if (! $words) return [];
        $scored = [];
        foreach ($pages as $p) {
            $label = $this->norm($p['label']);
            $more = $this->norm($p['group'].' '.$p['parent'].' '.str_replace(['/', '_', '-'], ' ', preg_replace('/([a-z])([A-Z])/', '$1 $2', $p['path'])));
            $s = 0;
            foreach ($words as $w) {
                if (preg_match('/\b'.preg_quote($w, '/').'/', $label)) $s += 3;
                elseif (str_contains($more, $w)) $s += 1;
            }
            if ($s) $scored[] = [$s, $p];
        }
        if (! $scored) return [];
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);
        $top = $scored[0][0];
        $out = [];
        foreach ($scored as [$s, $p]) {
            if ($s < max(2, $top * 0.6) || isset($out[$p['path']])) continue;
            $out[$p['path']] = $p;
            if (count($out) >= 5) break;
        }

        return array_values($out);
    }

    private function words(string $q): array
    {
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', $q) as $w) {
            if ($w === '' || in_array($w, self::STOP, true)) continue;
            $w = self::SYN[$w] ?? $w;
            if (strlen($w) > 4) $w = preg_replace('/(ies|es|s|ing)$/', '', $w);
            $out[$w] = true;
        }

        return array_keys($out);
    }

    private function norm(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(str_replace(['’', "'"], '', $s))));
    }

    private function linkList(array $pages): string
    {
        return implode("\n", array_map(fn ($p) => '- ['.$p['label'].'](/'.ltrim($p['path'], '/').')'.($p['parent'] && $p['parent'] !== $p['label'] ? ' in '.$p['parent'] : ''), $pages));
    }

    private function plansList(): string
    {
        return DB::table('tbl_pricing_plans')->where('del_status', 'Live')->orderBy('monthly_cost')->get()
            ->map(fn ($p) => '- **'.$p->plan_name.'**: '.((float) $p->monthly_cost > 0 ? 'UGX '.number_format((float) $p->monthly_cost) : 'free').', up to '
                .($p->number_of_maximum_users ?: 'unlimited').' users and '.($p->number_of_maximum_outlets ?: 'unlimited').' '.((int) $p->number_of_maximum_outlets === 1 ? 'outlet' : 'outlets'))->implode("\n");
    }

    private function contacts(): string
    {
        $wa = PlatformSetting::read('support_whatsapp', '');
        $c = array_filter([
            $wa ? '[WhatsApp](https://wa.me/'.preg_replace('/\D/', '', $wa).')' : '',
            PlatformSetting::read('support_phone', '') ? 'phone '.PlatformSetting::read('support_phone', '') : '',
            PlatformSetting::read('support_email', '') ? 'email '.PlatformSetting::read('support_email', '') : '',
        ]);

        return $c ? implode(', ', $c) : ($this->t ? 'a ticket in [Help and support](/support)' : 'the green WhatsApp button on this page');
    }
}
