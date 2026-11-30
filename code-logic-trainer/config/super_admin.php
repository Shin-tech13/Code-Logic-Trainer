<?php

return [
    'email' => env('SUPER_ADMIN_EMAIL'),
    'name' => env('SUPER_ADMIN_NAME'),
    'password' => env('SUPER_ADMIN_PASSWORD'),
    'recovery_email' => env('SUPER_ADMIN_RECOVERY_EMAIL'),
    'reset_2fa' => env('SUPER_ADMIN_RESET_2FA', false),
];
