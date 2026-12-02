<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Akun owner awal (Database\Seeders\OwnerAccountSeeder)
    |--------------------------------------------------------------------------
    | Nilai dibaca dari environment lewat config agar aman saat `config:cache`.
    | Password TIDAK PERNAH hardcode di repo. Kalau kosong, seeder menolak jalan
    | dan mencetak instruksi — lebih baik gagal jelas daripada akun default.
    */
    'owner' => [
        'email' => env('KONTER_OWNER_EMAIL', 'owner@konter.local'),
        'password' => env('KONTER_OWNER_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun & data demo (Database\Seeders\DemoDataSeeder)
    |--------------------------------------------------------------------------
    | Dipakai HANYA untuk mencoba fitur di lingkungan lokal/staging.
    | Seeder menolak berjalan saat APP_ENV=production, dan tenant demo terpisah
    | dari tenant pilot supaya angka demo tidak bercampur data nyata.
    | Ganti lewat KONTER_DEMO_PASSWORD kalau tidak ingin memakai nilai default.
    */
    'demo' => [
        'password' => env('KONTER_DEMO_PASSWORD', 'KonterDemo#2026'),
    ],
];
