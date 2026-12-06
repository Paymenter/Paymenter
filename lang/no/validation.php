<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attribute må godtas.',
    'accepted_if' => 'Feltet :attribute må aksepteres når :other er :value.',
    'active_url' => ':attribute må være en gyldig URL.',
    'after' => ':attribute må være en dato etter :date.',
    'after_or_equal' => ':attribute må være en dato etter eller lik :date.',
    'alpha' => ':attribute kan kun inneholde bokstaver.',
    'alpha_dash' => ':attribute kan kun inneholde bokstaver, tall, bindestreker og understreker.',
    'alpha_num' => ':attribute kan kun inneholde bokstaver og tall.',
    'array' => ':attribute må være en liste.',
    'ascii' => 'Attributt-feltet :attribute kan bare inneholde alfabetiske tegn og symboler.',
    'before' => ':attribute må være en dato før :date.',
    'before_or_equal' => ':attribute må være en dato før eller lik :date.',
    'between' => [
        'array' => ':attribute må ha mellom :min og :max elementer.',
        'file' => ':attribute feltet må være mellom :min og :max kilobytes.',
        'numeric' => ':attribute må være mellom :min og :max.',
        'string' => ':attribute feltet må være mellom :min og :max tegn.',
    ],
    'boolean' => ':attribute må være sann eller usann.',
    'can' => ':attribute inneholder en uautorisert verdi.',
    'confirmed' => 'Bekreftelsen av :attribute stemmer ikke.',
    'current_password' => 'Passordet er feil.',
    'date' => ':attribute må være en gyldig dato.',
    'date_equals' => ':attribute må være en dato lik :date.',
    'date_format' => ':attribute må samsvare med formatet :format.',
    'decimal' => ':attribute må ha :decimal desimaler.',
    'declined' => ':attribute må avslås.',
    'declined_if' => ':attribute må avslås når :other er :value.',
    'different' => ':attribute og :other må være forskjellige.',
    'digits' => ':attribute må være :digits sifre.',
    'digits_between' => ':attribute må være mellom :min og :max sifre.',
    'dimensions' => ':attribute har ugyldige bildedimensjoner.',
    'distinct' => ':attribute har en duplisert verdi.',
    'doesnt_end_with' => ':attribute må ikke slutte med en av følgende: :values.',
    'doesnt_start_with' => ':attribute må ikke starte med en av følgende: :values.',
    'email' => ':attribute må være en gyldig e-postadresse.',
    'ends_with' => ':attribute må slutte med en av følgende: :values.',
    'enum' => 'Valgt :attribute er ugyldig.',
    'exists' => 'Valgt :attribute er ugyldig.',
    'extensions' => ':attribute må ha en av følgende utvidelser: :values.',
    'file' => ':attribute må være en fil.',
    'filled' => ':attribute må ha en verdi.',
    'gt' => [
        'array' => ':attribute må inneholde flere enn :value elementer.',
        'file' => ':attribute må være større enn :value kilobyte.',
        'numeric' => ':attribute må være større enn :value.',
        'string' => ':attribute må være lengre enn :value tegn.',
    ],
    'gte' => [
        'array' => ':attribute må ha :value elementer eller flere.',
        'file' => ':attribute må være større enn eller lik :value kilobyte.',
        'numeric' => ':attribute må være større enn eller lik :value.',
        'string' => ':attribute må være større eller lik :value tegn.',
    ],
    'hex_color' => ':attribute må være en gyldig heksadesimalfarge.',
    'image' => ':attribute må være et bilde.',
    'in' => 'Den valgte :attribute er ugyldig.',
    'in_array' => ':attribute må finnes i :other.',
    'integer' => ':attribute må være et heltall.',
    'ip' => ':attribute må være en gyldig IP-adresse.',
    'ipv4' => ':attribute må være en gyldig IPv4-adresse.',
    'ipv6' => ':attribute må være en gyldig IPv6-adresse.',
    'json' => ':attribute må være en gyldig JSON streng.',
    'list' => ':attribute må være en liste.',
    'lowercase' => ':attribute må være små bokstaver.',
    'lt' => [
        'array' => ':attribute må ha færre enn :value elementer.',
        'file' => ':attribute må være mindre enn :value kilobytes.',
        'numeric' => ':attribute må være mindre enn :value.',
        'string' => ':attribute må være mindre enn :value tegn.',
    ],
    'lte' => [
        'array' => ':attribute må ikke inneholde flere enn :value elementer.',
        'file' => ':attribute må være mindre enn eller lik :value kilobytes.',
        'numeric' => ':attribute må være mindre enn eller lik :value.',
        'string' => ':attribute må være mindre enn eller lik :value tegn.',
    ],
    'mac_address' => ':attribute må være en gyldig MAC adresse.',
    'max' => [
        'array' => ':attribute må ikke inneholde flere enn :max elementer.',
        'file' => ':attribute må ikke være større enn :max kilobytes.',
        'numeric' => ':attribute må ikke være større enn :max.',
        'string' => ':attribute må ikke være lengre enn :max tegn.',
    ],
    'max_digits' => ':attribute må ikke inneholde flere enn :max sifre.',
    'mimes' => ':attribute må være en fil av typen: :values.',
    'mimetypes' => ':attribute må være en fil av typen: :values.',
    'min' => [
        'array' => ':attribute må ha minst :min elementer.',
        'file' => ':attribute må være minst :min kilobytes.',
        'numeric' => ':attribute må være minst :min.',
        'string' => ':attribute må være minst :min tegn.',
    ],
    'min_digits' => ':attribute må ha minst :min sifre.',
    'missing' => ':attribute må ikke være med.',
    'missing_if' => ':attribute må ikke være med når :other er :value.',
    'missing_unless' => ':attribute må ikke være med, med mindre :other er :value.',
    'missing_with' => ':attribute må ikke være med når :values er tilstede.',
    'missing_with_all' => ':attribute må ikke være med når :values er tilstede.',
    'multiple_of' => ':attribute må være et multiplum av :value.',
    'not_in' => 'Valgt :attribute er ugyldig.',
    'not_regex' => ':attribute har ugyldig format.',
    'numeric' => ':attribute må være et tall.',
    'password' => [
        'letters' => ':attribute må inneholde minst én bokstav.',
        'mixed' => ':attribute må inneholde minst én stor og én liten bokstav.',
        'numbers' => ':attribute må inneholde minst ett tall.',
        'symbols' => ':attribute må inneholde minst ett symbol.',
        'uncompromised' => ':attribute har dukket opp i en datalekkasje. Velg et annet :attributt.',
    ],
    'present' => ':attribute må være tilstede.',
    'present_if' => ':attribute må være tilstede når :other er :value.',
    'present_unless' => ':attribute må være tilstede med mindre :other er :value.',
    'present_with' => ':attribute må være tilstede når :values er tilstede.',
    'present_with_all' => ':attribute må være til stede når :values er tilstede.',
    'prohibited' => ':attribute er forbudt.',
    'prohibited_if' => ':attribute er forbudt når :other er :value.',
    'prohibited_unless' => ':attribute er forbudt med mindre :other er i :values.',
    'prohibits' => ':attribute forbyr at :other er tilstede.',
    'regex' => ':attribute har ugyldig format.',
    'required' => ':attribute er påkrevd.',
    'required_array_keys' => ':attribute må inneholde oppføringer for: :values.',
    'required_if' => ':attribute er påkrevd når :other er :value.',
    'required_if_accepted' => ':attribute er påkrevd når :other er godtatt.',
    'required_unless' => ':attribute er påkrevd med mindre :other er i :values.',
    'required_with' => ':attribute er påkrevd når :values er tilstede.',
    'required_with_all' => ':attribute er påkrevd når :values er tilstede.',
    'required_without' => ':attribute er påkrevd når :values ikke er tilstede.',
    'required_without_all' => ':attribute er påkrevd når ingen av :values er tilstede.',
    'same' => ':attribute må samsvare med :other.',
    'size' => [
        'array' => ':attribute må inneholde :size elementer.',
        'file' => ':attribute må være :size kilobytes.',
        'numeric' => ':attribute må være :size.',
        'string' => ':attribute må være :size tegn.',
    ],
    'starts_with' => ':attribute må starte med en av følgende: :values.',
    'string' => ':attribute må være en tekst.',
    'timezone' => ':attribute må være en gyldig tidssone.',
    'unique' => ':attribute er allerede brukt.',
    'uploaded' => 'Opplasting av :attribute mislyktes.',
    'uppercase' => ':attribute må være store bokstaver.',
    'url' => ':attribute må være en gyldig URL.',
    'ulid' => ':attribute må være en gyldig ULID.',
    'uuid' => ':attribute må være en gyldig UUID.',
    'captcha_required' => 'CAPTCHA er påkrevd.',
    'captcha_failed' => 'CAPTCHA kunne ikke verifiseres.',
    'captcha_invalid' => 'CAPTCHA var ugyldig.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'egendefinert-melding',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [],

];
