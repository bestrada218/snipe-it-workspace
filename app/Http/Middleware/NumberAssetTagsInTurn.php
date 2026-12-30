<?php

namespace App\Http\Middleware;

use App\Services\AssetTagSequence;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saves that write an asset tag run one after another. Without it, two saves at
 * the same time choose the same number or both pass the uniqueness check, and a
 * create that runs in a transaction cannot see the tag the other one just took.
 *
 * When the wait is too long the save goes ahead.
 */
class NumberAssetTagsInTurn
{
    private const HOLD_SECONDS = 60;

    private const IMPORT_HOLD_SECONDS = 300;

    private const WAIT_SECONDS = 20;

    private const CREATES = ['hardware.store', 'api.assets.store', 'hardware.batch.store', 'hardware.csv.store'];

    private const EDITS = ['hardware.update', 'api.assets.update'];

    public function handle(Request $request, Closure $next): Response
    {
        $writesTags = $request->routeIs(self::CREATES)
            || ($request->routeIs(self::EDITS) && $request->hasAny(['asset_tag', 'asset_tags']))
            || AssetTagSequence::assignsFreeNumber();
        if ($request->isMethodSafe() || ! $writesTags) {
            return $next($request);
        }

        // A file of up to a thousand rows keeps its turn while it saves.
        $hold = $request->routeIs('hardware.csv.store') ? self::IMPORT_HOLD_SECONDS : self::HOLD_SECONDS;
        $turn = Cache::lock('asset-tag-numbering', $hold)->betweenBlockedAttemptsSleepFor(50);

        try {
            $turn->block(self::WAIT_SECONDS);
        } catch (LockTimeoutException) {
            return $next($request);
        }

        try {
            return $next($request);
        } finally {
            $turn->release();
        }
    }
}
