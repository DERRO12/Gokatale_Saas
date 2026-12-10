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
            'keywords' => ['bakery', 'bake', 'cake', 'pastry', 'bread', 'donut'],
            'menu' => [
                'Bread' => [['White bread loaf', 5000], ['Brown bread loaf', 5500], ['Bread rolls (6)', 4000]],
                'Cakes' => [['Slice of cake', 6000], ['Birthday cake (1kg)', 60000], ['Cupcake', 3000]],
                'Pastries' => [['Doughnut', 1500], ['Croissant', 5000], ['Meat pie', 4000]],
                'Drinks' => [['Soda 500ml', 2500, 'beverage'], ['Coffee', 5000, 'beverage'], ['Tea', 3000, 'beverage']],
            ],
        ],
        // Shops sell stocked products: no kitchen tickets, tables or waiters; one tap bills and takes payment.
        // Each product row: [name, selling price, buying price].
        'retail' => [
            'label' => 'Retail shop or supermarket',
            'retail' => true,
            'dine_in' => false,
            'tables' => 0,
            'keywords' => ['shop', 'supermarket', 'mart', 'store', 'stores', 'retail', 'wholesale', 'duka', 'minimarket', 'boutique', 'hardware', 'general'],
            'menu' => [
                'Groceries' => [['Sugar 1kg', 5000, 4300], ['Rice 1kg', 5500, 4600], ['Maize flour 1kg', 3500, 2900], ['Cooking oil 1 litre', 9000, 7800], ['Salt 500g', 1000, 700]],
                'Drinks' => [['Soda 500ml', 2000, 1500], ['Water 500ml', 1000, 650], ['Juice 1 litre', 6000, 4800]],
                'Household' => [['Bar soap', 4000, 3200], ['Washing powder 500g', 5000, 4100], ['Toilet paper 4 rolls', 6000, 4900]],
                'Small items' => [['Matches 10 boxes', 1000, 700], ['Candles 6 pack', 3000, 2300], ['Biscuits', 1000, 700]],
            ],
        ],
    ],
];
