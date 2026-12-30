<?php

namespace App\Http\Middleware;

use App\Helpers\Helper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An id sent as a list would be read as 0 or 1 and saved that way.
 */
class RefuseListsAsIds
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            foreach ($request->all() as $key => $value) {
                if (is_array($value) && str_ends_with((string) $key, '_id')) {
                    return response()->json(Helper::formatStandardApiResponse('error', null, [$key => [trans('validation.integer', ['attribute' => $key])]]));
                }
            }
        }

        return $next($request);
    }
}
