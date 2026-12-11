<?php

return [
    // Super admins must sign in with a code from an authenticator app, like Qorvilo.
    // Turn off only for local development: PLATFORM_REQUIRE_2FA=false
    'require_2fa' => (bool) env('PLATFORM_REQUIRE_2FA', true),

    // How long "Open as this shop" lasts before the shop session ends by itself.
    'impersonation_hours' => 2,
];
