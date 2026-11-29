<?php

namespace App\Http\Middleware;

use App\Support\Lang;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;

class SetLocale
{
    /**
     * Resolve the active language for this request:
     *   1. session (set when the user clicks the switcher)
     *   2. long-lived cookie (survives logout / session expiry)
     *   3. default language (English)
     */
    public function handle(Request $request, Closure $next)
    {
        $default = config('languages.default', 'en');

        $locale = $request->hasSession() ? $request->session()->get('locale') : null;

        if (!Lang::isValid($locale)) {
            $locale = $request->cookie(config('languages.cookie', 'umsc_locale'));
        }

        if (!Lang::isValid($locale)) {
            $locale = Lang::isValid($default) ? $default : 'en';
        }

        // Keep the session in step (e.g. it was flushed on logout but the cookie survived)
        if ($request->hasSession() && $request->session()->get('locale') !== $locale) {
            $request->session()->put('locale', $locale);
        }

        App::setLocale($locale);

        try {
            Carbon::setLocale($locale);
        } catch (\Throwable $e) {
            // Carbon falls back to English
        }

        View::share('currentLocale', $locale);
        View::share('currentDir', config('languages.supported.' . $locale . '.dir', 'ltr'));

        return $next($request);
    }
}
