<?php

/*
 * Defaults a new restaurant starts with, so it can sell on day one without setting anything up.
 * Prices in the starter menus are in Uganda shillings; other countries scale them by price_factor
 * and round them to round_to. Owners change or clear every item from the menu pages.
 */
return [

    'countries' => [
        'Uganda' => ['currency' => 'UGX', 'zone' => 'Africa/Kampala', 'price_factor' => 1, 'round_to' => 500, 'notes' => [1000, 2000, 5000, 10000, 20000, 50000]],
        'Kenya' => ['currency' => 'KES', 'zone' => 'Africa/Nairobi', 'price_factor' => 0.035, 'round_to' => 10, 'notes' => [50, 100, 200, 500, 1000]],
        'Tanzania' => ['currency' => 'TZS', 'zone' => 'Africa/Dar_es_Salaam', 'price_factor' => 0.7, 'round_to' => 500, 'notes' => [500, 1000, 2000, 5000, 10000]],
        'Rwanda' => ['currency' => 'RWF', 'zone' => 'Africa/Kigali', 'price_factor' => 0.37, 'round_to' => 100, 'notes' => [500, 1000, 2000, 5000]],
        'South Sudan' => ['currency' => 'SSP', 'zone' => 'Africa/Juba', 'price_factor' => 1.2, 'round_to' => 500, 'notes' => [100, 500, 1000, 5000]],
        'DR Congo' => ['currency' => 'CDF', 'zone' => 'Africa/Lubumbashi', 'price_factor' => 0.75, 'round_to' => 500, 'notes' => [500, 1000, 5000, 10000, 20000]],
        'Burundi' => ['currency' => 'BIF', 'zone' => 'Africa/Bujumbura', 'price_factor' => 0.78, 'round_to' => 500, 'notes' => [500, 1000, 2000, 5000, 10000]],
        'Other' => ['currency' => 'USD', 'zone' => 'UTC', 'price_factor' => 0.00027, 'round_to' => 0.5, 'notes' => [1, 5, 10, 20, 50, 100]],
    ],

    /*
     * Business types. "dine_in" adds a dining area with tables; "keywords" let signup guess the
     * type from the business name when the owner does not pick one.
     */
    'business_types' => [
        'restaurant' => [
            'label' => 'Restaurant',
            'dine_in' => true,
            'tables' => 8,
            'keywords' => ['restaurant', 'kitchen', 'grill', 'eatery', 'dining', 'foods'],
            'menu' => [
                'Local dishes' => [['Luwombo (chicken)', 25000], ['Matooke and beef', 15000], ['Rice and beans', 8000], ['Posho and fish', 18000], ['Pilau', 12000]],
                'Grill' => [['Quarter chicken and chips', 18000], ['Beef skewers (3)', 9000], ['Goat ribs', 20000]],
                'Snacks' => [['Rolex', 5000], ['Samosa (2)', 2000], ['Chips plain', 6000]],
                'Drinks' => [['Soda 500ml', 2500, 'beverage'], ['Water 500ml', 1500, 'beverage'], ['Fresh juice', 5000, 'beverage'], ['African tea', 3000, 'beverage']],
            ],
        ],
        'cafe' => [
            'label' => 'Café or coffee shop',
            'dine_in' => true,
            'tables' => 6,
            'keywords' => ['cafe', 'café', 'coffee', 'tea', 'espresso', 'brew'],
            'menu' => [
                'Coffee' => [['Espresso', 6000, 'beverage'], ['Cappuccino', 9000, 'beverage'], ['Café latte', 9000, 'beverage'], ['Americano', 7000, 'beverage']],
                'Tea and more' => [['African tea', 4000, 'beverage'], ['Hot chocolate', 9000, 'beverage'], ['Smoothie', 12000, 'beverage']],
                'Breakfast' => [['Full breakfast', 22000], ['Pancakes', 12000], ['Omelette', 10000]],
                'Bakes' => [['Muffin', 5000], ['Croissant', 6000], ['Slice of cake', 8000]],
            ],
        ],
        'bar' => [
            'label' => 'Bar or lounge',
            'dine_in' => true,
            'tables' => 10,
            'keywords' => ['bar', 'lounge', 'pub', 'club', 'sports', 'wine'],
            'menu' => [
                'Beer' => [['Local lager 500ml', 5000, 'bar'], ['Premium lager', 6000, 'bar'], ['Cider', 7000, 'bar']],
                'Spirits' => [['Whisky single', 8000, 'bar'], ['Vodka single', 7000, 'bar'], ['Gin and tonic', 12000, 'bar']],
                'Soft drinks' => [['Soda 500ml', 2500, 'beverage'], ['Water 500ml', 1500, 'beverage'], ['Energy drink', 5000, 'beverage']],
                'Bites' => [['Goat muchomo', 20000], ['Chicken wings', 18000], ['Chips plain', 6000]],
            ],
        ],
        'fast_food' => [
            'label' => 'Fast food or takeaway',
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['fast', 'takeaway', 'take away', 'chips', 'burger', 'chicken', 'express'],
            'menu' => [
                'Burgers' => [['Beef burger', 15000], ['Chicken burger', 16000], ['Cheese burger', 17000]],
                'Chicken and chips' => [['Chips plain', 6000], ['Chips and quarter chicken', 18000], ['Chicken wings (6)', 15000]],
                'Pizza' => [['Margherita pizza', 30000], ['Chicken pizza', 35000]],
                'Drinks' => [['Soda 500ml', 2500, 'beverage'], ['Water 500ml', 1500, 'beverage'], ['Milkshake', 10000, 'beverage']],
            ],
        ],
        'fine_dining' => [
            'label' => 'Fine dining',
            'dine_in' => true,
            'tables' => 12,
            'keywords' => ['fine', 'bistro', 'brasserie', 'steakhouse', 'terrace', 'gourmet'],
            'menu' => [
                'Starters' => [['Soup of the day', 15000], ['Garden salad', 18000], ['Chicken wings', 20000]],
                'Mains' => [['Grilled tilapia', 45000], ['Beef fillet', 60000], ['Chicken curry', 38000], ['Vegetable pasta', 32000]],
                'Desserts' => [['Fruit salad', 12000], ['Chocolate cake', 15000], ['Ice cream', 10000]],
                'Wine and drinks' => [['House wine glass', 18000, 'bar'], ['Fresh juice', 8000, 'beverage'], ['Water 500ml', 2000, 'beverage'], ['Soda 500ml', 3000, 'beverage']],
            ],
        ],
        'pizzeria' => [
            'label' => 'Pizzeria',
            'dine_in' => true,
            'tables' => 6,
            'keywords' => ['pizza', 'pizzeria', 'italian', 'pasta'],
            'menu' => [
                'Pizza' => [['Margherita', 30000], ['Chicken BBQ', 38000], ['Beef and onion', 36000], ['Vegetarian', 32000]],
                'Pasta' => [['Spaghetti bolognese', 28000], ['Creamy chicken pasta', 30000]],
                'Sides' => [['Garlic bread', 10000], ['Chips plain', 7000], ['Chicken wings (6)', 18000]],
                'Drinks' => [['Soda 500ml', 2500, 'beverage'], ['Water 500ml', 1500, 'beverage'], ['Milkshake', 12000, 'beverage']],
            ],
        ],
        'street_food' => [
            'label' => 'Street food, kiosk or food truck',
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['kiosk', 'truck', 'street', 'stall', 'joint', 'stand', 'kibanda'],
            'menu' => [
                'Rolex and chapati' => [['Rolex', 5000], ['Chapati', 1500], ['Kikomando', 4000]],
                'Grill' => [['Meat skewer', 3000], ['Roast gonja', 2000], ['Roast maize', 1500]],
                'Snacks' => [['Samosa', 1000], ['Mandazi', 500], ['Chips plain', 5000]],
                'Drinks' => [['Soda 300ml', 1500, 'beverage'], ['Water 500ml', 1000, 'beverage']],
            ],
        ],
        'hotel' => [
            'label' => 'Hotel or guest house restaurant',
            'dine_in' => true,
            'tables' => 10,
            'keywords' => ['hotel', 'inn', 'lodge', 'resort', 'guest', 'motel', 'suites'],
            'menu' => [
                'Breakfast' => [['Full breakfast', 25000], ['Continental breakfast', 18000], ['Omelette', 10000]],
                'Lunch and dinner' => [['Chicken stew and rice', 28000], ['Beef stew and matooke', 25000], ['Grilled fish', 40000]],
                'Room service' => [['Club sandwich', 22000], ['Chips and chicken', 25000]],
                'Drinks' => [['Coffee', 6000, 'beverage'], ['Tea', 4000, 'beverage'], ['Soda 500ml', 3000, 'beverage'], ['Local lager 500ml', 6000, 'bar']],
            ],
        ],
        'bakery' => [
            'label' => 'Bakery or pastry shop',
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['bakery', 'bakers', 'bakehouse', 'bake', 'cakes', 'cake', 'pastry', 'bread', 'donut'],
            'menu' => [
                'Bread' => [['White bread loaf', 5000], ['Brown bread loaf', 5500], ['Bread rolls (6)', 4000]],
                'Cakes' => [['Slice of cake', 6000], ['Birthday cake (1kg)', 60000], ['Cupcake', 3000]],
                'Pastries' => [['Doughnut', 1500], ['Croissant', 5000], ['Meat pie', 4000]],
                'Drinks' => [['Soda 500ml', 2500, 'beverage'], ['Coffee', 5000, 'beverage'], ['Tea', 3000, 'beverage']],
            ],
        ],
        // Shops sell stocked products: no kitchen tickets, tables or waiters; one tap bills and takes payment.
        // Each product row: [name, selling price, buying price]. All of them are stored as gk_business_type "retail"
        // (what the till apps check); the exact kind is kept in gk_business_kind. The general shop comes last, so
        // "Mama Rose Pharmacy Shop" is guessed as a pharmacy.
        'pharmacy' => [
            'label' => 'Pharmacy or drug shop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['pharmacy', 'pharmaceutical', 'drug shop', 'drugshop', 'chemist', 'medical', 'medicine'],
            'menu' => [
                'Pain and fever' => [['Paracetamol strip', 1000, 600], ['Ibuprofen strip', 2000, 1200], ['Pain relief gel', 8000, 6000]],
                'First aid' => [['Plasters pack', 3000, 2000], ['Cotton wool 100g', 3500, 2500], ['Antiseptic 100ml', 6000, 4500], ['Bandage', 2000, 1200]],
                'Vitamins and stomach' => [['Vitamin C tablets', 5000, 3500], ['Oral rehydration salts', 1000, 600], ['Antacid tablets', 3000, 2000]],
                'Personal care' => [['Sanitary pads', 4000, 3200], ['Hand sanitizer', 5000, 3800], ['Face masks (10)', 5000, 3000], ['Toothpaste', 5000, 4000]],
            ],
        ],
        'hardware' => [
            'label' => 'Hardware or building materials shop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['hardware', 'building', 'cement', 'paints', 'plumbing', 'electricals', 'timber', 'tools'],
            'menu' => [
                'Building' => [['Cement 50kg', 36000, 33500], ['Iron sheet', 45000, 40000], ['Binding wire 1kg', 7000, 5800], ['Nails 1kg', 7000, 5500]],
                'Paint' => [['Emulsion paint 4 litres', 45000, 38000], ['Paint brush', 5000, 3500], ['Thinner 1 litre', 10000, 7500]],
                'Plumbing' => [['PVC pipe', 15000, 12000], ['Water tap', 18000, 13500], ['Thread tape', 1500, 800]],
                'Electrical' => [['LED bulb', 6000, 4000], ['Socket', 10000, 7500], ['Extension cable', 25000, 19000]],
            ],
        ],
        'boutique' => [
            'label' => 'Boutique, clothes or shoes shop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['boutique', 'fashion', 'clothing', 'clothes', 'wear', 'shoes', 'collection', 'collections', 'textiles', 'outfits'],
            'menu' => [
                'Women' => [['Dress', 65000, 45000], ['Blouse', 35000, 23000], ['Skirt', 35000, 23000]],
                'Men' => [['Shirt', 45000, 30000], ['Trousers', 55000, 38000], ['T-shirt', 25000, 16000]],
                'Shoes' => [['Sandals', 30000, 20000], ['Sneakers', 85000, 60000]],
                'Accessories' => [['Handbag', 60000, 42000], ['Belt', 20000, 12000], ['Socks', 5000, 3000]],
            ],
        ],
        'electronics' => [
            'label' => 'Phone or electronics shop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['electronics', 'phones', 'phone', 'computers', 'computer', 'gadgets', 'mobile', 'accessories'],
            'menu' => [
                'Phone accessories' => [['Phone charger', 20000, 13000], ['USB cable', 10000, 6000], ['Earphones', 15000, 9000], ['Screen protector', 10000, 5000], ['Phone cover', 15000, 8000]],
                'Power' => [['Power bank', 60000, 45000], ['Extension cable', 25000, 19000]],
                'Storage' => [['Flash disk 32GB', 25000, 18000], ['Memory card 32GB', 25000, 18000]],
                'Sound' => [['Bluetooth speaker', 60000, 44000], ['Radio', 45000, 34000]],
            ],
        ],
        'cosmetics' => [
            'label' => 'Cosmetics or beauty shop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['cosmetics', 'beauty', 'perfumes', 'perfume', 'makeup', 'skincare'],
            'menu' => [
                'Skin' => [['Body lotion', 15000, 11000], ['Petroleum jelly', 5000, 3800], ['Face cream', 25000, 18000]],
                'Hair' => [['Shampoo', 15000, 11000], ['Hair food', 8000, 6000], ['Braids pack', 8000, 5500]],
                'Fragrance' => [['Perfume', 45000, 32000], ['Deodorant', 12000, 9000]],
                'Make-up' => [['Lipstick', 15000, 9500], ['Face powder', 20000, 14000], ['Nail polish', 5000, 3000]],
            ],
        ],
        'agrovet' => [
            'label' => 'Agro-vet or farm supplies',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['agrovet', 'agro', 'agri', 'vet', 'veterinary', 'farm', 'farmers', 'seeds', 'feeds'],
            'menu' => [
                'Seeds' => [['Maize seed 2kg', 16000, 13000], ['Bean seed 1kg', 9000, 7000], ['Tomato seed packet', 6000, 4500]],
                'Fertiliser' => [['Fertiliser 1kg', 5000, 4000], ['Fertiliser 50kg bag', 180000, 165000]],
                'Animal feeds' => [['Layers mash 1kg', 2500, 2100], ['Chick mash 1kg', 2800, 2350], ['Dairy meal 1kg', 1800, 1450], ['Mineral lick 1kg', 6000, 4600]],
                'Tools' => [['Hand sprayer 16 litres', 90000, 72000], ['Hoe', 18000, 14000], ['Gumboots', 30000, 23000]],
            ],
        ],
        'stationery' => [
            'label' => 'Stationery or bookshop',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['stationery', 'stationers', 'stationary', 'books', 'bookshop', 'bookstore'],
            'menu' => [
                'Books' => [['Exercise book 96 pages', 1500, 1100], ['Counter book', 8000, 6000], ['Notebook A5', 5000, 3500]],
                'Writing' => [['Blue pen', 1000, 600], ['Pencil', 500, 300], ['Marker', 3000, 2000], ['Mathematical set', 7000, 5000]],
                'Paper' => [['Ream of paper A4', 25000, 21000], ['Manila paper', 1000, 650], ['Envelope A4', 500, 250]],
                'Office' => [['Stapler', 12000, 8500], ['Box file', 8000, 6000], ['Glue', 3000, 2000]],
            ],
        ],
        'wholesale' => [
            'label' => 'Wholesale or distributor',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['wholesale', 'wholesalers', 'distributors', 'distributor', 'depot', 'suppliers'],
            'menu' => [
                'Food (bulk)' => [['Sugar 50kg bag', 205000, 196000], ['Rice 50kg bag', 215000, 203000], ['Maize flour 10kg', 30000, 27500], ['Cooking oil 20 litres', 150000, 142000]],
                'Drinks (bulk)' => [['Soda crate', 27000, 24500], ['Water carton', 14000, 12000], ['Juice carton', 60000, 54000]],
                'Household (bulk)' => [['Bar soap carton', 75000, 69000], ['Washing powder carton', 90000, 83000], ['Toilet paper bale', 50000, 44500]],
            ],
        ],
        'retail' => [
            'label' => 'General shop or supermarket',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['shop', 'supermarket', 'mart', 'store', 'stores', 'retail', 'duka', 'minimarket', 'grocery', 'groceries', 'general', 'traders', 'enterprises'],
            'menu' => [
                'Groceries' => [['Sugar 1kg', 5000, 4300], ['Rice 1kg', 5500, 4600], ['Maize flour 1kg', 3500, 2900], ['Cooking oil 1 litre', 9000, 7800], ['Salt 500g', 1000, 700]],
                'Drinks' => [['Soda 500ml', 2000, 1500], ['Water 500ml', 1000, 650], ['Juice 1 litre', 6000, 4800]],
                'Household' => [['Bar soap', 4000, 3200], ['Washing powder 500g', 5000, 4100], ['Toilet paper 4 rolls', 6000, 4900]],
                'Small items' => [['Matches 10 boxes', 1000, 700], ['Candles 6 pack', 3000, 2300], ['Biscuits', 1000, 700]],
            ],
        ],
    ],

    /*
     * The questions the website asks a visitor (/start), so sign-up and setup fit them. "goal" is stored on the
     * company as gk_goal; "problems" shape the sign-up page. "for" limits a problem to some goals or to shops or food.
     * "paid" problems need features that are not on the free plan, so those visitors are offered the free trial.
     * Only promise here what the system does today.
     */
    'goals' => [
        'manage' => ['label' => 'Run my business', 'text' => 'Sales, stock, staff and profit in one place', 'icon' => '📊'],
        'online' => ['label' => 'Sell online', 'text' => 'My own order page, with orders on WhatsApp', 'icon' => '🛒'],
        'both' => ['label' => 'Both', 'text' => 'Run the business and take orders online', 'icon' => '🚀'],
    ],
    'problems' => [
        'losses' => ['label' => 'Stock or money goes missing', 'icon' => '🔍', 'goals' => ['manage', 'both'], 'paid' => true,
            'title' => 'See where your stock and money go',
            'points' => ['Every sale takes stock off by itself', 'Each worker has their own login, so you see who sold what', 'Count the drawer against the end-of-day report']],
        'profit' => ['label' => 'I don\'t know if I make a profit', 'icon' => '💰', 'goals' => ['manage', 'both'], 'paid' => true,
            'title' => 'Know your profit every day',
            'points' => ['Buying and selling prices side by side', 'Record rent, wages and other expenses', 'Profit and loss whenever you want it']],
        'slow' => ['label' => 'Serving and billing is slow', 'icon' => '⏱️', 'goals' => ['manage', 'both'],
            'title' => 'Serve more customers in less time',
            'points' => ['Tap or search, take payment, print the receipt', 'Cash, mobile money and card on one bill', 'Runs on a phone, tablet or computer']],
        'away' => ['label' => 'I can\'t follow it when I\'m away', 'icon' => '📱', 'goals' => ['manage', 'both'],
            'title' => 'Watch your business from your phone',
            'points' => ['Today\'s sales on your phone, wherever you are', 'See which worker made each sale', 'All branches under one login']],
        'credit' => ['label' => 'Customers take on credit and I forget', 'icon' => '📒', 'goals' => ['manage', 'both'],
            'title' => 'Never lose track of who owes you',
            'points' => ['Sell on credit to a named customer', 'See what each customer still owes', 'Record part payments as they come in']],
        'found' => ['label' => 'Customers can\'t find me online', 'icon' => '🌍', 'goals' => ['online', 'both'],
            'title' => 'Get your own page customers can order from',
            'points' => ['Your own link with your items, prices and photos', 'Your page can show up on Google', 'A QR poster to print for your counter']],
        'chats' => ['label' => 'Orders get lost in WhatsApp chats', 'icon' => '💬', 'goals' => ['online', 'both'],
            'title' => 'Every WhatsApp order, clear and in one list',
            'points' => ['Customers pick items and send a clear order', 'Each order also lands in your order list', 'Accept, get it ready and tell the customer in one tap']],
        'prices' => ['label' => 'I answer the same price questions all day', 'icon' => '🏷️', 'goals' => ['online', 'both'],
            'title' => 'Let your page answer "how much?"',
            'points' => ['Items and prices always up to date', 'Ready-made replies to paste into WhatsApp Business', 'Share one link instead of typing prices']],
        'starting' => ['label' => 'I\'m just starting', 'icon' => '🌱', 'goals' => ['manage', 'online', 'both'],
            'title' => 'Start on the right foot',
            'points' => ['Starter items you can edit, so you are not facing an empty screen', 'A checklist that shows you where to click', 'Free plan with no end date']],
    ],
];
