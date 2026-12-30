<?php

namespace App\Http\Middleware;

use App\Services\AssetTagSequence;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forms that receive the next free tag number are saved one after another.
 * Without it, two saves at the same time choose the same number, and a create
 * that runs in a transaction cannot see the number the other one just took.
 *
 * When the wait is too long the save goes ahead: the reservation table still
 * prevents repeated numbers.
 */
class NumberAssetTagsInTurn
{
    private const HOLD_SECONDS = 60;

    private const WAIT_SECONDS = 20;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || ! (AssetTagSequence::assignsFreeNumber() || $request->routeIs('hardware.batch.store'))) {
            return $next($request);
        }

        $turn = Cache::lock('asset-tag-numbering', self::HOLD_SECONDS)->betweenBlockedAttemptsSleepFor(50);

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
