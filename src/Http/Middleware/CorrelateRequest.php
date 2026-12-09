<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Support\Correlation;
use Symfony\Component\HttpFoundation\Response;

/**
 * `spotlight.correlate`: gives the request one correlation id, shared by
 * every event tracked while it runs, and echoes it in the response's
 * `X-Correlation-Id` header.
 *
 * An incoming `X-Correlation-Id` that is a valid uuid is kept, so a client
 * or an upstream service can tie its own logs to the events; any other value
 * is replaced, so nothing a client sends is stored unchecked. Spotlight's
 * routes run it; add it to the host's `web` and `api` groups to correlate
 * every request.
 */
final class CorrelateRequest
{
    public function __construct(
        private readonly Correlation $correlation,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $incoming = $request->headers->get(Correlation::HEADER);
        $id = is_string($incoming) && Str::isUuid($incoming) ? $incoming : (string) Str::uuid();

        $this->correlation->use($id);

        $response = $next($request);

        if ($response instanceof Response) {
            $response->headers->set(Correlation::HEADER, $id);
        }

        return $response;
    }
}
