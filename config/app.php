<?php

// Hanya nilai yang berbeda dari bawaan Laravel; sisanya digabung otomatis
// dari konfigurasi bawaan framework.
return [
    'name' => env('APP_NAME', 'Bendahara IDN Solo'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta'),
    'locale' => 'id',
    'fallback_locale' => 'en',
    'faker_locale' => 'id_ID',
];
