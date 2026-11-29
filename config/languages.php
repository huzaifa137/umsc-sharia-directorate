<?php

/*
|--------------------------------------------------------------------------
| Supported Site Languages
|--------------------------------------------------------------------------
|
| Used by the language switcher, the SetLocale middleware and the
| HtmlTranslator. To add a language later: add an entry here, then add
| resources/lang/<code>.json (flat "English text" => "translation" map).
|
| English is the source language: every view is written in English and the
| HtmlTranslator swaps in the dictionary translation when another language
| is active. Text that is not in the dictionary stays in English; it never
| shows a key, an underscore or a placeholder.
|
*/

return [

    // Language used when the visitor has not chosen one yet.
    'default' => env('DEFAULT_LOCALE', 'en'),

    // Long-lived cookie that remembers the visitor's choice, so it survives
    // logout / session expiry / browser restarts.
    'cookie' => 'umsc_locale',

    // Cookie lifetime in minutes (1 year).
    'cookie_minutes' => 60 * 24 * 365,

    // Pages whose wording must never be rewritten: the printable / previewed
    // certificates are official documents issued in a fixed form. Matched with
    // $request->is(). (The public verification pages ARE translated.)
    'translate_except' => [
        'language/*',
        'certificates/bulk-print',
        'certificates/*/*/preview',
        'certificate/view/*',
        'consultancy/*/print',
    ],

    // English strings that public/js/*.js renders itself. They never appear in the
    // page HTML, so the HtmlTranslator cannot see them; the translated versions are
    // handed to the browser as window.UMSC_T_MAP and used via UMSC_T('English text').
    // The list lives in resources/lang/js-strings.json.
    'js_strings' => json_decode((string) @file_get_contents(resource_path('lang/js-strings.json')), true) ?: [],

    'supported' => [
        'en' => [
            'name'   => 'English',
            'native' => 'English',
            'short'  => 'EN',
            'dir'    => 'ltr',
        ],
        'ar' => [
            'name'   => 'Arabic',
            'native' => 'العربية',
            'short'  => 'ع',
            'dir'    => 'rtl',
        ],
        'sw' => [
            'name'   => 'Swahili',
            'native' => 'Kiswahili',
            'short'  => 'SW',
            'dir'    => 'ltr',
        ],
    ],
];
