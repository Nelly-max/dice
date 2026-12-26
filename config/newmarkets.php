<?php

/*
|--------------------------------------------------------------------------
| The new markets' public pages (Web\Markets\*, views markets/*): open to
| everyone, no login needed. Keyed by the web link (smartmarket.co.ke/{link}).
|--------------------------------------------------------------------------
|   kind shop   Foods … Auto Parts: products from the market database (shared Shop module)
|               fitments: shop by car (Auto Parts: product_fitments, the cars each part fits)
|   kind fleet  Car Hire, Heavy Machines: fleet units + the cars / machines catalogue
| Customers contact the shop (call / WhatsApp) to order or hire.
*/

return [

    'conditions' => ['new' => 'New', 'ex_uk' => 'Ex-UK', 'ex_japan' => 'Ex-Japan', 'refurbished' => 'Refurbished', 'used' => 'Used'],

    'markets' => [
        'foods' => [
            'kind' => 'shop', 'connection' => 'foods', 'label' => 'Foods', 'icon' => 'fa-solid fa-utensils', 'emoji' => '🍽',
            'item' => 'dish', 'items' => 'dishes', 'menu' => true, 'tiers' => false,
            'addons' => true, 'conditions' => false, 'catalog' => false,
        ],
        'furniture' => [
            'kind' => 'shop', 'connection' => 'furniture', 'label' => 'Furniture', 'icon' => 'fa-solid fa-couch', 'emoji' => '🛋',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => true, 'catalog' => false,
        ],
        'builders-point' => [
            'kind' => 'shop', 'connection' => 'builders', 'label' => 'Builders Point', 'icon' => 'fa-solid fa-trowel-bricks', 'emoji' => '🧱',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => true,
            'addons' => false, 'conditions' => false, 'catalog' => true,
        ],
        'electricals' => [
            'kind' => 'shop', 'connection' => 'electricals', 'label' => 'Electricals', 'icon' => 'fa-solid fa-plug', 'emoji' => '🔌',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => true,
            'addons' => false, 'conditions' => false, 'catalog' => true,
        ],
        'kitchenware' => [
            'kind' => 'shop', 'connection' => 'kitchenware', 'label' => 'Kitchenware', 'icon' => 'fa-solid fa-kitchen-set', 'emoji' => '🍳',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => false, 'catalog' => true,
        ],
        'electronics' => [
            'kind' => 'shop', 'connection' => 'electronics', 'label' => 'Electronics', 'icon' => 'fa-solid fa-tv', 'emoji' => '📺',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => true, 'catalog' => true,
        ],
        'phones' => [
            'kind' => 'shop', 'connection' => 'phones', 'label' => 'Phones', 'icon' => 'fa-solid fa-mobile-screen', 'emoji' => '📱',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => true, 'catalog' => true,
        ],
        'computers' => [
            'kind' => 'shop', 'connection' => 'computers', 'label' => 'Computers', 'icon' => 'fa-solid fa-laptop', 'emoji' => '💻',
            'item' => 'product', 'items' => 'products', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => true, 'catalog' => true,
        ],
        'auto-parts' => [
            'kind' => 'shop', 'connection' => 'autoparts', 'label' => 'Auto Parts', 'icon' => 'fa-solid fa-gears', 'emoji' => '🔧',
            'item' => 'part', 'items' => 'parts', 'menu' => false, 'tiers' => false,
            'addons' => false, 'conditions' => true, 'catalog' => true, 'fitments' => true,
        ],
        'car-hire' => [
            'kind' => 'fleet', 'connection' => 'carhire', 'catalog_db' => 'cars', 'label' => 'Car Hire', 'icon' => 'fa-solid fa-car', 'emoji' => '🚗',
            'item' => 'car', 'items' => 'cars', 'usage' => 'Mileage', 'usage_unit' => 'km',
        ],
        'heavy-machines' => [
            'kind' => 'fleet', 'connection' => 'machinehire', 'catalog_db' => 'machines', 'label' => 'Heavy Machines', 'icon' => 'fa-solid fa-tractor', 'emoji' => '🚜',
            'item' => 'machine', 'items' => 'machines', 'usage' => 'Engine hours', 'usage_unit' => 'hours',
        ],
    ],
];
