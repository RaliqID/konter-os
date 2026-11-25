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
];
