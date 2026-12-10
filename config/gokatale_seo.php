<?php

/*
 * Search pages, one per kind of business. Each targets what owners type into Google
 * ("bar POS Uganda", "restaurant billing software Kampala"...). Slugs are public URLs: keep them stable,
 * and list any new one in bootstrap/legacy.php ($laravel) too.
 */
return [
    'country' => 'Uganda',
    'city' => 'Kampala',

    // Questions on the home page (also sent to Google as an FAQ).
    'home_faq' => [
        ['Do I need special hardware?', 'No. Gokatale runs on any Windows PC, laptop, tablet or phone with a browser. It works with standard 58mm and 80mm thermal receipt printers and cash drawers.'],
        ['What happens when the internet goes off?', 'The Windows till app keeps taking orders and printing receipts offline. It sends the sales to the cloud as soon as you are back online.'],
        ['How do I pay for my subscription?', 'By mobile money or card, monthly or yearly. You get a reminder before your plan renews, and a few days of grace if a payment is late.'],
        ['Can I move my menu from another system?', 'Yes. Import your menu items and ingredients from Excel, or send them to us and our team will help you set up.'],
        ['Does it work for bars, cafés, hotels and fast food too?', 'Yes. When you sign up you choose your kind of business, and Gokatale sets up a starter menu, tables and settings that fit it.'],
        ['How do I get help?', 'Open a support ticket from inside the system or chat with us on WhatsApp. We reply during business hours, and faster on Enterprise.'],
    ],

    'pages' => [
        'restaurant-pos' => [
            'type' => 'restaurant',
            'title' => 'Restaurant POS Software in Uganda',
            'h1' => 'Restaurant POS software that runs the whole restaurant',
            'description' => 'Restaurant POS for Uganda: take orders by table, send tickets to the kitchen, track stock and see daily profit. Mobile money, receipts, works offline. Free trial.',
            'intro' => 'From the first order to the end-of-day report, Gokatale POS keeps your tables, kitchen, stock and money in one place, on a phone, tablet, laptop or Windows till.',
            'features' => [
                ['Orders by table', 'Open a table, add dishes, split the bill and print the receipt. Busy tables show at a glance.'],
                ['Kitchen tickets', 'Orders go straight to the kitchen screen or the 80mm kitchen printer, so nothing gets lost.'],
                ['Stock from recipes', 'Each dish uses its ingredients, so stock goes down on its own and you know what is running low.'],
                ['Mobile money and cash', 'Take MTN MoMo, Airtel Money, card and cash, and see how customers paid at the end of the day.'],
                ['Profit every day', 'Daily summary, Z report and profit and loss, so you know if today made money.'],
                ['Staff rights', 'Waiters only take orders, cashiers take payments, managers see reports. Every action is logged.'],
            ],
            'faq' => [
                ['Can waiters take orders on their phones?', 'Yes. Waiters log in with the restaurant code and their PIN, take the order at the table and it goes straight to the kitchen.'],
                ['Does it print to the kitchen?', 'Yes. Orders print on standard 58mm or 80mm thermal printers, or show on a kitchen screen.'],
                ['What if the internet goes off?', 'The Windows till keeps selling and printing offline, and sends the sales to the cloud when the connection returns.'],
            ],
        ],
        'bar-pos' => [
            'type' => 'bar',
            'title' => 'Bar and Lounge POS System in Uganda',
            'h1' => 'A bar POS that stops stock walking out the door',
            'description' => 'Bar POS for Uganda: fast drink orders, tabs per table, stock by the bottle, staff accountability and nightly Z reports. Works offline. Free trial.',
            'intro' => 'Busy nights need fast orders and tight stock. Gokatale POS tracks every bottle and every shilling, and shows who sold what.',
            'features' => [
                ['Tabs per table', 'Keep a running tab for each table or customer and close it when they leave.'],
                ['Stock by the bottle', 'Beer, spirits and soft drinks go down with every sale, with alerts before you run out.'],
                ['Who sold what', 'Each barman logs in with a PIN, and every sale, discount and delete is recorded.'],
                ['Happy hours and promotions', 'Set discounts and promotions that apply themselves at the till.'],
                ['End-of-night Z report', 'Cash, mobile money and card totals per shift, ready for counting.'],
                ['Bites from the kitchen', 'Food orders go to the kitchen printer while drinks are served at the bar.'],
            ],
            'faq' => [
                ['Can I see stock for each drink?', 'Yes. Every drink has its own stock level, and purchases from suppliers add to it.'],
                ['Can barmen delete sales?', 'Only if their role allows it. Each role has its own rights, and deletions are logged.'],
                ['Does it work at night without internet?', 'Yes. The Windows till keeps working offline and syncs later.'],
            ],
        ],
        'cafe-pos' => [
            'type' => 'cafe',
            'title' => 'Café and Coffee Shop POS in Uganda',
            'h1' => 'A café POS as quick as your baristas',
            'description' => 'Café and coffee shop POS for Uganda: tap-to-sell menu, extras like milk and sugar, loyalty points, stock of beans and bakes, mobile money. Free trial.',
            'intro' => 'Serve the morning queue fast. Gokatale POS keeps orders, extras, stock and loyalty simple for cafés and coffee shops.',
            'features' => [
                ['Tap-to-sell menu', 'Big buttons for coffees, teas and bakes, with photos and prices.'],
                ['Extras and options', 'Add extra shot, oat milk or no sugar with modifiers, priced or free.'],
                ['Loyalty points', 'Regulars earn points on every visit and spend them at the till.'],
                ['Stock of beans and bakes', 'Know how much coffee, milk and pastry you have left today.'],
                ['Takeaway and dine in', 'Switch order type in one tap; receipts and reports follow.'],
                ['Mobile money', 'MTN MoMo, Airtel Money, card and cash in one place.'],
            ],
            'faq' => [
                ['Can customers order with a QR code?', 'Yes. Print a QR code for each table so customers can order from their phones.'],
                ['Does it handle loyalty?', 'Yes. Loyalty points are built in and work at the till.'],
                ['Will it run on a tablet?', 'Yes. It runs in any browser, on tablets, phones, laptops and the Windows till.'],
            ],
        ],
        'fast-food-pos' => [
            'type' => 'fast_food',
            'title' => 'Fast Food and Takeaway POS in Uganda',
            'h1' => 'Fast food POS built for the lunch rush',
            'description' => 'Fast food and takeaway POS for Uganda: quick counter sales, kitchen tickets, delivery orders, combo pricing and daily sales reports. Mobile money ready. Free trial.',
            'intro' => 'Serve more customers in less time. Gokatale POS keeps the counter fast and the kitchen in step.',
            'features' => [
                ['Quick counter sales', 'Tap, pay, print. Takeaway is the default, so there are no extra steps.'],
                ['Kitchen tickets', 'Every order prints in the kitchen or shows on a screen as it is paid.'],
                ['Delivery orders', 'Record delivery partners and charges, and track each delivery.'],
                ['Combos and extras', 'Sell meals with extras like cheese or sauce as modifiers.'],
                ['Best sellers', 'See what sells by hour and by item, so you prepare the right food.'],
                ['Online ordering', 'Your own online menu where customers order for pickup or delivery.'],
            ],
            'faq' => [
                ['Can I take delivery orders?', 'Yes. Mark an order as delivery, choose the partner and the delivery charge.'],
                ['Does it work with a cash drawer?', 'Yes. It opens the cash drawer when the receipt prints.'],
                ['Can customers order online?', 'Yes. Each restaurant gets an online menu for pickup and delivery orders.'],
            ],
        ],
        'hotel-pos' => [
            'type' => 'hotel',
            'title' => 'Hotel Restaurant and Bar POS in Uganda',
            'h1' => 'One POS for your hotel restaurant, bar and room service',
            'description' => 'Hotel POS for Uganda: restaurant, bar and room service in one system, several outlets and kitchens, guest bills, stock and reports for management. Free trial.',
            'intro' => 'Run the restaurant, the bar and room service from one system, with separate kitchens and outlets and one set of reports.',
            'features' => [
                ['Several outlets', 'Restaurant, bar, pool bar or a second branch, each with its own menu, stock and staff.'],
                ['Room service', 'Use rooms as tables and keep a running bill for each guest.'],
                ['Kitchens and bars', 'Food goes to the kitchen and drinks to the bar, each on its own printer or screen.'],
                ['Stock transfers', 'Move stock between store, kitchen and bar and see what each used.'],
                ['Management reports', 'Sales, profit, stock and staff performance across all outlets.'],
                ['Roles for every team', 'Waiters, cashiers, storekeepers and managers each see only what they need.'],
            ],
            'faq' => [
                ['Can I run more than one outlet?', 'Yes. Plans include one or more outlets, each with its own stock and staff.'],
                ['Can I charge to a room?', 'Yes. Set up rooms as tables and keep the bill open until the guest pays.'],
                ['Is there a report for all outlets?', 'Yes. Reports can show each outlet or all of them together.'],
            ],
        ],
        'pizzeria-pos' => [
            'type' => 'pizzeria',
            'title' => 'Pizzeria POS System in Uganda',
            'h1' => 'A pizzeria POS for dine in, takeaway and delivery',
            'description' => 'Pizzeria POS for Uganda: sizes and toppings, kitchen tickets, delivery orders, online menu and ingredient stock. Mobile money ready. Free trial.',
            'intro' => 'Sell pizzas by size with any toppings, send them to the oven and out for delivery, and keep cheese and flour in check.',
            'features' => [
                ['Sizes and toppings', 'Add toppings and extras as modifiers, each with its own price.'],
                ['Oven tickets', 'Orders print in the kitchen with every topping clearly listed.'],
                ['Delivery and pickup', 'Track delivery orders, partners and charges.'],
                ['Ingredient stock', 'Cheese, flour and toppings go down with each pizza sold.'],
                ['Online menu', 'Customers order from your own online menu.'],
                ['Daily figures', 'See sales, best sellers and profit every day.'],
            ],
            'faq' => [
                ['Can I sell half-and-half or extra toppings?', 'Yes. Use modifiers for toppings and extras, priced or free.'],
                ['Does it track ingredients?', 'Yes. Recipes link each pizza to its ingredients, so stock updates by itself.'],
                ['Can customers order online?', 'Yes. Your online menu takes pickup and delivery orders.'],
            ],
        ],
        'fine-dining-pos' => [
            'type' => 'fine_dining',
            'title' => 'Fine Dining Restaurant POS in Uganda',
            'h1' => 'A calm, precise POS for fine dining',
            'description' => 'Fine dining POS for Uganda: courses, table service, split bills, wine stock, service charge and detailed reports. Works offline. Free trial.',
            'intro' => 'Give every table attentive service while the system keeps courses, bills and stock in order behind the scenes.',
            'features' => [
                ['Table service', 'Seat guests, take orders course by course and keep each table\'s bill open.'],
                ['Split bills', 'Split a bill by item or by person, and take several payments.'],
                ['Service charge and tax', 'Add service charge and tax automatically to every bill.'],
                ['Wine and bar stock', 'Every bottle and glass is tracked, with alerts before you run out.'],
                ['Kitchen timing', 'See how long each order takes in the kitchen.'],
                ['Detailed reports', 'Sales by item, waiter, table and hour.'],
            ],
            'faq' => [
                ['Can I add a service charge?', 'Yes. Set a service charge that is added to dine-in bills automatically.'],
                ['Can bills be split?', 'Yes. Split by item or into equal parts, with different payment methods.'],
                ['Can I see each waiter\'s sales?', 'Yes. Reports show sales per waiter and per table.'],
            ],
        ],
        'street-food-pos' => [
            'type' => 'street_food',
            'title' => 'POS for Street Food, Kiosks and Food Trucks in Uganda',
            'h1' => 'A simple POS for kiosks, stalls and food trucks',
            'description' => 'Simple POS for street food, kiosks, rolex stands and food trucks in Uganda: sell from a phone, take mobile money, track daily sales. Free trial.',
            'intro' => 'Sell from your phone, take mobile money and know exactly what you made today, without any training.',
            'features' => [
                ['Sell from a phone', 'Works on any smartphone, no special hardware needed.'],
                ['Mobile money', 'Record MTN MoMo, Airtel Money and cash payments.'],
                ['Today\'s takings', 'See what you sold and what you made today, at a glance.'],
                ['Stock of ingredients', 'Know how many eggs, chapatis and sodas are left.'],
                ['Optional receipts', 'Print on a small receipt printer if you want.'],
                ['Grow later', 'Add staff, a second stall or tables when you are ready.'],
            ],
            'faq' => [
                ['Do I need a computer?', 'No. A smartphone with a browser is enough.'],
                ['Is it expensive?', 'Plans are monthly, start with a free trial, and are paid by mobile money.'],
                ['Can I use it without a printer?', 'Yes. Receipts are optional.'],
            ],
        ],
    ],
];
