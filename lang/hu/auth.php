<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'Ezek az adatok nem egyeznek az adatbázisunkban szereplőkkel.',
    'password' => 'A megadott jelszó helytelen.',
    'throttle' => 'Túl sok bejelentkezési kísérlet. Kérlek, próbáld újra :seconds másodperc múlva.',

    'sign_in' => 'Belépés',
    'sign_in_title' => 'Jelentkezz be a fiókodba',
    'or_sign_in_with' => 'Vagy jelentkezz be ezzel',
    'forgot_password' => 'Elfelejtetted a jelszavadat?',
    'remember_me' => 'Emlékezz rám',
    'dont_have_account' => 'Nincs még fiókod?',
    'already_have_account' => 'Van már fiókod?',

    'sign_up' => 'Regisztráció',
    'sign_up_title' => 'Fiók létrehozása',

    'logout' => 'Kijelentkezés',

    'input' => [
        'email' => 'Email',
        'email_label' => 'Email cím',
        'password' => 'Jelszó',
    ],

    'oauth' => [
        'unverified_discord_account' => 'A Discord fiókod nem hitelesített.',
        'unverified_google_account' => 'A Google-fiókod nincs hitelesítve.',
        'account_not_registered' => 'Nem regisztráltál ezen az oldalon.',
        'authorization_request' => 'Hozzáférési kérelem',
        'requesting_permission' => 'hozzáférést kér a fiókodhoz.',
        'scopes_title' => 'Az alkalmazás a következőkre lesz jogosult:',
        'authorize' => 'Engedélyezés',
    ],

    'reset_password' => 'Jelszó visszaállítása',

    'verify_2fa' => 'Kétlépcsős azonosítás',
    'verify' => 'Hitelesítés',
    'sign_in_with_passkey' => 'Belépés azonosítókulccsal',
    'passkey_signing_in' => 'Várakozás az azonosítókulcsra…',
    'confirm_password_title' => 'Erősítsd meg a jelszavad',
    'confirm_password_description' => 'A biztonságod érdekében erősítsd meg a jelszavad az azonosítókulcsok kezelése előtt.',
    'confirm_password' => 'Jelszó megerősítése',

    'verification' => [
        'notice' => 'Erősítsd meg az e-mail címed',
        'sent' => 'Egy új megerősítő linket küldtünk az e-mail címedre.',
        'check_your_email' => 'Mielőtt folytatnád, nézd meg az e-mailjeidet, és keresd meg a megerősítő linket, amit küldtünk.',
        'not_received' => 'Ha nem kaptál megerősítő e-mailt, itt kérhetsz egy másikat.',
        'request_another' => 'Megerősítő e-mail újraküldése',
    ],
];
