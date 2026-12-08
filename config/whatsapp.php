<?php

return [
    // Ubah ke true di file .env kalau token Fonnte sudah diisi.
    'aktif' => (bool) env('WHATSAPP_AKTIF', false),
    'token' => env('FONNTE_TOKEN'),
];