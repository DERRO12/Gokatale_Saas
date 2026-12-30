<?php
/**
 * "How this page works": a few plain steps for the main back-office pages, shown above the page when opened and used by
 * Gokatale AI. Plain PHP, for the Laravel pages and the older ones. Keys are the start of the page's path, longest match wins.
 */
if (!function_exists('gk_page_help')) {
    /** @return array{0:string, 1:list<string>}|null  title and steps */
    function gk_page_help(string $path, bool $retail): ?array
    {
        $thing = $retail ? 'item' : 'menu item';
        $all = [
            'overview' => ['Dashboard', ['See today\'s sales, profit and what customers still owe at a glance.', 'Pick another day or period at the top. Invoices count as sales.', 'Press **Open POS** to start selling.']],
            'sale/sales' => ['All sales', ['Every sale and invoice is here, newest first.', 'Search by sale number, customer or staff, or pick dates and press **Search**.', 'Use the icons at the end of a row to print the receipt again, refund, change or delete a sale.', 'Click an invoice number to open the invoice.']],
            'documents/quotes' => ['Quotations', ['A quotation is a price offer. It does not change stock or money.', 'Press **New quotation**, add the goods and send it by WhatsApp, email or print.', 'When the customer agrees, open it and press **Turn into invoice**.']],
            'documents/invoices' => ['Invoices', ['Press **New invoice**, pick the customer and add the goods. The goods leave your stock and the total counts as a sale.', 'Type what was paid now. The rest is added to what the customer owes.', 'When they pay later, open the invoice and press **Record payment**.', 'Deleting an invoice puts everything back: stock, payments, sales and the customer\'s balance.']],
            'documents/lpos' => ['Purchase orders (LPO)', ['An LPO is your order to a supplier. It does not change stock yet.', 'Press **New LPO**, type the supplier (a new one is saved by itself) and add the goods.', 'When the goods arrive, open the LPO and press **Receive into stock**. Less can arrive now and the rest later.', 'What you do not pay is added to what you owe the supplier.']],
            'documents/receipts' => ['E-receipts', ['Find a sale and send its receipt as a PDF, by email or on WhatsApp.', 'The tabs show credit sales and payments by customers.']],
            'customer_due_receive' => ['Customer payments', ['Record money a customer brings for goods they took on credit.', 'Pick the customer: you see what they owe. Type the amount and save.', 'The oldest debt is cleared first.']],
            'manage/customers' => ['Customers', ['Add customers here, or type a new name while selling.', '**Opening balance** is what they already owed you before Gokatale. It is added to what they owe and is not a sale.', '**Owes now** is their balance today. When they pay, use **Sales, Take a customer payment**.']],
            'manage/menu-items' => [$retail ? 'Items and prices' : 'Menu items and prices', ['Press **Add**, then type the name, category and price.', $retail ? 'Add the barcode so that you can scan the item when selling.' : 'The category decides which kitchen gets the order.', 'Change a price in the list and save. The POS uses the new price from then on.']],
            'manage/suppliers' => ['Suppliers', ['Add the people you buy from. You can also type a new name on an LPO or when stock comes in.', '**Opening balance** is what you already owed them before Gokatale. It is not a purchase.', '**We owe now** is the balance today. When you pay, use **Stock in, Pay a supplier**.']],
            'manage' => ['Quick edit', ['Pick a list, change it in place and save.']],
            'stock' => ['Stock and value', ['See how many pieces of each item are left and what they are worth.', 'Stock goes up with **Stock in** and down with sales and invoices, by itself.', 'Choose below if staff may sell an item that is out of stock.']],
            'inventory/getinventoryalertlist' => ['Running low', ['These items are at or below their warning level.', 'Order them with an LPO, or record new stock in **Stock in**.']],
            'inventory_adjustment' => ['Stock corrections', ['Use this when the count on the shelf is different from the system.', 'Pick the item, choose plus or minus, type the difference and save.']],
            'inventory' => ['Stock levels', ['See what is left. It is counted from what you bought, sold, wasted and corrected.']],
            'waste' => [$retail ? 'Damaged or expired' : 'Waste', ['Record goods you threw away, so that stock and profit stay right.']],
            'purchase/addeditpurchase' => [$retail ? 'Receive stock' : 'New purchase', ['If you made an LPO, press **From an LPO** and pick its number: everything is filled in.', 'If not, pick the supplier and add each item with its quantity and buying price.', 'Type the number on the supplier\'s invoice, so that you can find these goods by it later.', 'Under **Paid**, type what you paid now. The rest is added to what you owe.']],
            'purchase' => [$retail ? 'Stock received' : 'Purchases', ['Everything you bought, newest first.', 'Open one to see its goods. Deleting one takes the goods out of stock again.']],
            'supplierpayment' => ['Supplier payments', ['Record money you pay a supplier for goods you took on credit.', 'The oldest debt is cleared first.']],
            'expense' => ['Expenses', ['Record money spent on rent, transport, salaries and other costs.', 'Choose the type, amount and date, then save. Expenses are taken off your profit.']],
            'report/zreport' => ['Z report (end of day)', ['Count the money in the till and compare it with this page.', 'It shows cash, mobile money and card separately. Invoices are not in it, because it counts the till.']],
            'report/customerduereport' => ['Customer balances', ['Everyone who owes you, credit sales and invoices together.', 'Record a payment in **Sales, Take a customer payment**.']],
            'report/supplierduereport' => ['Supplier balances', ['What you still owe each supplier.', 'Record a payment in **Pay a supplier**.']],
            'report/profitlossreport' => ['Profit and loss', ['Sales, less the cost of the goods sold, less expenses.', 'Keep the buying prices of your items right, or the profit will be wrong.']],
            'report' => ['Reports', ['Pick the dates and press **Submit**.', 'Use **Export** to print it or save it as Excel or PDF.']],
            'accounts' => ['Accounts', ['Your books are kept from your sales, purchases and expenses. You type nothing twice.', 'Pick the dates at the top. **Excel downloads** has files for your accountant.']],
            'user' => ['Staff', ['Press **Add staff**, type the name, choose the role and give a PIN or password.', 'The role decides what they can open.']],
            'role' => ['Roles and rights', ['Tick what each role may do, for example give discounts, make LPOs or make invoices.', 'Staff must log in again to get the change.']],
            'promotion' => ['Promotions and discounts', ['Set an offer with its dates. The POS applies it by itself while it runs.']],
            'whatsapp-orders' => ['Online orders', ['Customers order on your own page. Share its link or print the QR code.', 'New orders show here and on WhatsApp. Accept one to send it to the POS.']],
            'hotel/rooms' => ['Rooms and prices', ['Add your room types with a price, then the rooms with their numbers.']],
            'hotel/bookings' => ['Bookings and guests', ['Make a booking for the dates. The same room cannot be booked twice.', 'On arrival press **Check in**. Food can then be put on the room from the POS.', 'At **Check out** the guest pays one bill.']],
            'hotel' => ['Front desk', ['See who arrives, who leaves and which rooms are free today.', 'Check guests in and out from here.']],
            'setting/index' => ['Business settings', ['Set your name, logo, currency, tax and what prints on receipts. Then save.']],
        ];
        $path = strtolower(trim($path, '/'));
        $best = '';
        foreach ($all as $k => $h) {
            if (($path === $k || strncmp($path, $k . '/', strlen($k) + 1) === 0) && strlen($k) > strlen($best)) $best = $k;
        }
        if ($best === 'manage' && $path !== 'manage') return null;   // a small list with its own name

        return $best === '' ? null : $all[$best];
    }
}
