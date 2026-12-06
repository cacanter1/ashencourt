<?php
// Copy this file to _ADMIN/_config/config.php and fill in your Hostinger details.
// (hPanel > Databases > MySQL Databases shows the DB name, user and host.)
return [
    'app_name' => 'Ellowyn',
    'base_url' => 'https://example.com', // no trailing slash; include subfolder if any
    'timezone' => 'America/New_York',

    'db' => [
        'host' => 'localhost',
        'name' => 'YOUR_DB_NAME',
        'user' => 'YOUR_DB_USER',
        'pass' => 'YOUR_DB_PASSWORD',
    ],

    // Login for admin.php. Make a hash with:  php -r "echo password_hash('YOUR-PASSWORD', PASSWORD_DEFAULT);"
    'admin' => [
        'user'      => 'admin',
        'pass_hash' => '',
    ],
];
