<?php

use App\Models\Person;

/*
 * Authentication (0.34): the person is the login. There are no accounts of their own, no passwords and no password
 * resets – Kasmin logs in with one-time links and codes by e-mail (App\Support\Auth\LoginLinks). The guard "web" uses
 * the session guard of Kasmin (App\Support\Auth\PersonGuard) and finds only people who may log in now
 * (App\Support\Auth\PersonProvider, App\Support\Auth\Logins). Both are registered in AppServiceProvider.
 */
return [

    'defaults' => [
        'guard' => 'web',
        'passwords' => null,
    ],

    'guards' => [
        'web' => [
            'driver' => 'kasmin-session',
            'provider' => 'people',
        ],
    ],

    'providers' => [
        'people' => [
            'driver' => 'kasmin-people',
            'model' => Person::class,
        ],
    ],

    'passwords' => [],

    'password_timeout' => 10800,

];
