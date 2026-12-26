<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'sqlite'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

           // 🔹 HUB DATABASE
        'hub' => [
            'driver' => 'mysql',
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'hub'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        // 🔹 FINANCE DATABASE
        'finance' => [
            'driver' => 'mysql',
            'host' => env('FINANCE_DB_HOST', '127.0.0.1'),
            'port' => env('FINANCE_DB_PORT', '3306'),
            'database' => env('FINANCE_DB_DATABASE', 'finance'),
            'username' => env('FINANCE_DB_USERNAME', 'root'),
            'password' => env('FINANCE_DB_PASSWORD', ''),
            'unix_socket' => env('FINANCE_DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

         // 🔹 CUSTOMER DATABASE
        'customer' => [
            'driver' => 'mysql',
            'host' => env('CUSTOMER_DB_HOST', '127.0.0.1'),
            'port' => env('CUSTOMER_DB_PORT', '3306'),
            'database' => env('CUSTOMER_DB_DATABASE', 'customer'),
            'username' => env('CUSTOMER_DB_USERNAME', 'root'),
            'password' => env('CUSTOMER_DB_PASSWORD', ''),
            'unix_socket' => env('CUSTOMER_DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

         // 🔹 PRODUCT VARIABLES DATABASE
        'product_variables' => [
            'driver' => 'mysql',
            'host' => env('PRODUCT_VARIABLES_DB_HOST', '127.0.0.1'),
            'port' => env('PRODUCT_VARIABLES_DB_PORT', '3306'),
            'database' => env('PRODUCT_VARIABLES_DB_DATABASE', 'product_variables'),
            'username' => env('PRODUCT_VARIABLES_DB_USERNAME', 'root'),
            'password' => env('PRODUCT_VARIABLES_DB_PASSWORD', ''),
            'unix_socket' => env('PRODUCT_VARIABLES_DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'homecity' => [
            'driver' => 'mysql',
            'host' => env('HOME_CITY_DB_HOST', '127.0.0.1'),
            'port' => env('HOME_CITY_DB_PORT', '3306'),
            'database' => env('HOME_CITY_DB_DATABASE', 'home_city'),
            'username' => env('HOME_CITY_DB_USERNAME', 'root'),
            'password' => env('HOME_CITY_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
        ],

        'cookinggas' => [
            'driver' => 'mysql',
            'host' => env('COOKINGGAS_DB_HOST', '127.0.0.1'),
            'port' => env('COOKINGGAS_DB_PORT', '3306'),
            'database' => env('COOKINGGAS_DB_DATABASE', 'cooking_gas'),
            'username' => env('COOKINGGAS_DB_USERNAME', 'root'),
            'password' => env('COOKINGGAS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'homemarket' => [
            'driver' => 'mysql',
            'host' => env('HOMEMARKET_DB_HOST', '127.0.0.1'),
            'port' => env('HOMEMARKET_DB_PORT', '3306'),
            'database' => env('HOMEMARKET_DB_DATABASE', 'home_market'),
            'username' => env('HOMEMARKET_DB_USERNAME', 'root'),
            'password' => env('HOMEMARKET_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'liquorhub' => [
            'driver' => 'mysql',
            'host' => env('LIQUORHUB_DB_HOST', '127.0.0.1'),
            'port' => env('LIQUORHUB_DB_PORT', '3306'),
            'database' => env('LIQUORHUB_DB_DATABASE', 'liquor_hub'),
            'username' => env('LIQUORHUB_DB_USERNAME', 'root'),
            'password' => env('LIQUORHUB_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        
        'farmmarket' => [
            'driver' => 'mysql',
            'host' => env('FARMMARKET_DB_HOST', '127.0.0.1'),
            'port' => env('FARMMARKET_DB_PORT', '3306'),
            'database' => env('FARMMARKET_DB_DATABASE', 'farm_market'),
            'username' => env('FARMMARKET_DB_USERNAME', 'root'),
            'password' => env('FARMMARKET_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],


        'glamroom' => [
            'driver' => 'mysql',
            'host' => env('GLAMROOM_DB_HOST', '127.0.0.1'),
            'port' => env('GLAMROOM_DB_PORT', '3306'),
            'database' => env('GLAMROOM_DB_DATABASE', 'glam_room'),
            'username' => env('GLAMROOM_DB_USERNAME', 'root'),
            'password' => env('GLAMROOM_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],
        
        'water' => [
            'driver' => 'mysql',
            'host' => env('WATER_DB_HOST', '127.0.0.1'),
            'port' => env('WATER_DB_PORT', '3306'),
            'database' => env('WATER_DB_DATABASE', 'water'),
            'username' => env('WATER_DB_USERNAME', 'root'),
            'password' => env('WATER_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'airbnb' => [
            'driver' => 'mysql',
            'host' => env('AIRBNB_DB_HOST', '127.0.0.1'),
            'port' => env('AIRBNB_DB_PORT', '3306'),
            'database' => env('AIRBNB_DB_DATABASE', 'air_bnb'),
            'username' => env('AIRBNB_DB_USERNAME', 'root'),
            'password' => env('AIRBNB_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        // New markets (read by the public pages, config/newmarkets.php)
        'cars' => [
            'driver' => 'mysql',
            'host' => env('CARS_DB_HOST', '127.0.0.1'),
            'port' => env('CARS_DB_PORT', '3306'),
            'database' => env('CARS_DB_DATABASE', 'cars'),
            'username' => env('CARS_DB_USERNAME', 'root'),
            'password' => env('CARS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'machines' => [
            'driver' => 'mysql',
            'host' => env('MACHINES_DB_HOST', '127.0.0.1'),
            'port' => env('MACHINES_DB_PORT', '3306'),
            'database' => env('MACHINES_DB_DATABASE', 'machines'),
            'username' => env('MACHINES_DB_USERNAME', 'root'),
            'password' => env('MACHINES_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'carhire' => [
            'driver' => 'mysql',
            'host' => env('CARHIRE_DB_HOST', '127.0.0.1'),
            'port' => env('CARHIRE_DB_PORT', '3306'),
            'database' => env('CARHIRE_DB_DATABASE', 'car_hire'),
            'username' => env('CARHIRE_DB_USERNAME', 'root'),
            'password' => env('CARHIRE_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'machinehire' => [
            'driver' => 'mysql',
            'host' => env('MACHINEHIRE_DB_HOST', '127.0.0.1'),
            'port' => env('MACHINEHIRE_DB_PORT', '3306'),
            'database' => env('MACHINEHIRE_DB_DATABASE', 'machine_hire'),
            'username' => env('MACHINEHIRE_DB_USERNAME', 'root'),
            'password' => env('MACHINEHIRE_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'foods' => [
            'driver' => 'mysql',
            'host' => env('FOODS_DB_HOST', '127.0.0.1'),
            'port' => env('FOODS_DB_PORT', '3306'),
            'database' => env('FOODS_DB_DATABASE', 'foods'),
            'username' => env('FOODS_DB_USERNAME', 'root'),
            'password' => env('FOODS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'furniture' => [
            'driver' => 'mysql',
            'host' => env('FURNITURE_DB_HOST', '127.0.0.1'),
            'port' => env('FURNITURE_DB_PORT', '3306'),
            'database' => env('FURNITURE_DB_DATABASE', 'furniture'),
            'username' => env('FURNITURE_DB_USERNAME', 'root'),
            'password' => env('FURNITURE_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'builders' => [
            'driver' => 'mysql',
            'host' => env('BUILDERS_DB_HOST', '127.0.0.1'),
            'port' => env('BUILDERS_DB_PORT', '3306'),
            'database' => env('BUILDERS_DB_DATABASE', 'builders_point'),
            'username' => env('BUILDERS_DB_USERNAME', 'root'),
            'password' => env('BUILDERS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'electricals' => [
            'driver' => 'mysql',
            'host' => env('ELECTRICALS_DB_HOST', '127.0.0.1'),
            'port' => env('ELECTRICALS_DB_PORT', '3306'),
            'database' => env('ELECTRICALS_DB_DATABASE', 'electricals'),
            'username' => env('ELECTRICALS_DB_USERNAME', 'root'),
            'password' => env('ELECTRICALS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'kitchenware' => [
            'driver' => 'mysql',
            'host' => env('KITCHENWARE_DB_HOST', '127.0.0.1'),
            'port' => env('KITCHENWARE_DB_PORT', '3306'),
            'database' => env('KITCHENWARE_DB_DATABASE', 'kitchenware'),
            'username' => env('KITCHENWARE_DB_USERNAME', 'root'),
            'password' => env('KITCHENWARE_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'electronics' => [
            'driver' => 'mysql',
            'host' => env('ELECTRONICS_DB_HOST', '127.0.0.1'),
            'port' => env('ELECTRONICS_DB_PORT', '3306'),
            'database' => env('ELECTRONICS_DB_DATABASE', 'electronics'),
            'username' => env('ELECTRONICS_DB_USERNAME', 'root'),
            'password' => env('ELECTRONICS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'phones' => [
            'driver' => 'mysql',
            'host' => env('PHONES_DB_HOST', '127.0.0.1'),
            'port' => env('PHONES_DB_PORT', '3306'),
            'database' => env('PHONES_DB_DATABASE', 'phones'),
            'username' => env('PHONES_DB_USERNAME', 'root'),
            'password' => env('PHONES_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'computers' => [
            'driver' => 'mysql',
            'host' => env('COMPUTERS_DB_HOST', '127.0.0.1'),
            'port' => env('COMPUTERS_DB_PORT', '3306'),
            'database' => env('COMPUTERS_DB_DATABASE', 'computers'),
            'username' => env('COMPUTERS_DB_USERNAME', 'root'),
            'password' => env('COMPUTERS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'autoparts' => [
            'driver' => 'mysql',
            'host' => env('AUTOPARTS_DB_HOST', '127.0.0.1'),
            'port' => env('AUTOPARTS_DB_PORT', '3306'),
            'database' => env('AUTOPARTS_DB_DATABASE', 'auto_parts'),
            'username' => env('AUTOPARTS_DB_USERNAME', 'root'),
            'password' => env('AUTOPARTS_DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
