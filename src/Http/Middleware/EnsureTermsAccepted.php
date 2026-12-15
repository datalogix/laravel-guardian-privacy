<?php

namespace Datalogix\GuardianPrivacy\Http\Middleware;

use Closure;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * For the routes of the application (`getTermsMiddleware()`), as the pages of the fortress have the `accept-terms`
 * requirement: sends a logged-in user who hasn't accepted the current version of the terms to accept them, from
 * any page but the ones to leave, the data export and the account deletion.
 */
class EnsureTermsAccepted
{
    /**
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ?string $fortressId = null)
    {
        $fortress = $fortressId !== null ? Guardian::getFortress($fortressId) : Guardian::getCurrentOrDefaultFortress();
        $plugin = PrivacyPlugin::tryFor($fortress);
        $user = $fortress->auth()->user();

        if (! $plugin instanceof PrivacyPlugin || ! $user instanceof Model || ! $plugin->needsToAcceptTerms($user) || $this->isReachable($request, $plugin)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->to($plugin->getAcceptTermsUrl());
    }

    protected function isReachable(Request $request, PrivacyPlugin $plugin): bool
    {
        $current = $request->url();

        foreach (array_filter([$plugin->getAcceptTermsUrl(), $plugin->getDataExportUrl(), $plugin->getDeleteAccountUrl()]) as $url) {
            if ($current === $url || Str::startsWith($current, $url.'/')) {
                return true;
            }
        }

        return false;
    }
}
