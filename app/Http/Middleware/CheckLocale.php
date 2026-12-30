<?php

namespace App\Http\Middleware;

use App\Helpers\Helper;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckLocale
{
    public const LOCALE_PATTERN = '/^[a-z]{2,3}([-_][A-Za-z0-9]{2,4})?$/';

    private function warn_legacy_locale($language, $source)
    {
        if ($language != Helper::mapLegacyLocale($language)) {
            Log::warning("$source $language and should be updated to be ".Helper::mapLegacyLocale($language));
        }
    }

    /**
     * Handle the locale for the user, default to settings otherwise.
     *
     * @param  Request  $request
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {

        // Default app settings from config
        $language = config('app.locale');
        $this->warn_legacy_locale($language, 'APP_LOCALE in .env is set to');

        if ($settings = Setting::getSettings()) {

            // User's preference
            if (($request->user()) && ($request->user()->locale)) {
                $language = $request->user()->locale;
                $this->warn_legacy_locale($language, 'username '.$request->user()->username.' ('.$request->user()->id.') has a language');

                // App setting preference
            } elseif ($settings->locale != '') {
                $language = $settings->locale;
                $this->warn_legacy_locale($language, 'App Settings is set to');
            }

        }

        $language = Helper::mapLegacyLocale($language);
        // A stored value that is not a language code must not take every page down.
        app()->setLocale(preg_match(self::LOCALE_PATTERN, (string) $language) ? $language : config('app.fallback_locale'));

        return $next($request);
    }
}
