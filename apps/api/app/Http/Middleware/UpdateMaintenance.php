<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $directory = config('updates.directory');
        if (! config('updates.managed') || $request->is('up')) {
            return $next($request);
        }

        // The host takes the exclusive lock before it stops the API. Hold the
        // shared lock through webhook authentication, receipt and posting.
        $lock = @fopen($directory.'/requests.lock', 'r');
        if (! $lock || ! flock($lock, LOCK_SH | LOCK_NB)) {
            return $this->unavailable();
        }

        try {
            if (is_file($directory.'/closed')) {
                return $this->unavailable();
            }

            if (is_file($directory.'/draining')) {
                $settlement = $request->is('api/hooks/cpay')
                    || ($request->is('api/hooks/slotegrator')
                        && in_array($request->post('action'), ['balance', 'win', 'refund', 'rollback'], true));

                if (! $settlement) {
                    return $this->unavailable();
                }
            }

            return $next($request);
        } finally {
            fclose($lock);
        }
    }

    private function unavailable(): Response
    {
        return response()->json(['message' => 'Scheduled maintenance. Please retry.'], 503, [
            'Retry-After' => '60',
            'Cache-Control' => 'no-store',
        ]);
    }
}
