<?php

/*
| Sign-in with a third-party account.
|
| A provider appears on the sign-in pages only when its client id and secret are present in the
| environment (see config/services.php), so nothing is enabled by default and an unconfigured
| host shows the password form alone. The callback path is fixed:
|
|     APP_URL + /auth/{key}/callback
|
| That exact string is what has to be registered on the provider's console. OAUTH-SETUP.md lists
| the three values for the live host.
*/

return [

    'providers' => [

        'google' => [
            // Socialite driver, and the key read from services.google.
            'driver' => 'google',
            'label' => 'Google',
            // Non-sensitive scopes only: sign-in needs the address and the profile, nothing else.
            'scopes' => ['openid', 'profile', 'email'],
        ],

        'linkedin' => [
            // OpenID Connect. The old r_liteprofile / r_emailaddress driver is retired at LinkedIn,
            // so a new app can only use this one.
            'driver' => 'linkedin-openid',
            'label' => 'LinkedIn',
            'scopes' => ['openid', 'profile', 'email'],
        ],

        'github' => [
            'driver' => 'github',
            'label' => 'GitHub',
            // user:email is what lets us read the primary address, and only when it is verified.
            'scopes' => ['user:email'],
        ],

    ],

];
