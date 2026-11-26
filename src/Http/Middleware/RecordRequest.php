<?php

namespace D3Creative\BotsVsPeople\Http\Middleware;

use Closure;
use D3Creative\BotsVsPeople\Classification\Catalogue;
use D3Creative\BotsVsPeople\Classification\Classifier;
use D3Creative\BotsVsPeople\Ingest\Buffer;
use D3Creative\BotsVsPeople\Ingest\Exclusions;
use D3Creative\BotsVsPeople\Ingest\Hit;
use D3Creative\BotsVsPeople\Ingest\Paths;
use D3Creative\BotsVsPeople\Support\Visitor;
use D3Creative\BotsVsPeople\Verification\IpRanges;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records each front-end request in terminate(), after the response has
 * been sent, so it never slows a page down. Laravel calls terminate() on a
 * route's middleware even when an earlier middleware answered the request,
 * so pages served from Statamic's "half" static cache are counted too.
 *
 * Anything that goes wrong here is swallowed: counting traffic must never
 * break the site.
 */
class RecordRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (! self::recording()) {
                return;
            }

            $this->record($request, $response);
        } catch (\Throwable $e) {
            // Never let counting break a request.
        }
    }

    public static function configuredForMiddleware(): bool
    {
        return filter_var(config('bots-vs-people.enabled', true), FILTER_VALIDATE_BOOLEAN)
            && config('bots-vs-people.source', 'middleware') === 'middleware';
    }

    public static function recording(): bool
    {
        return self::configuredForMiddleware() && ! app()->runningInConsole();
    }

    /**
     * Whether browsers treat this origin as secure, and so send Sec-Fetch-*.
     */
    public static function secureContext(Request $request): bool
    {
        $host = strtolower($request->getHost());

        return $request->isSecure()
            || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.localhost');
    }

    protected function record(Request $request, Response $response): void
    {
        $path = Paths::normalise($request->getRequestUri());
        $userAgent = mb_substr((string) $request->userAgent(), 0, 500);
        $ip = (string) $request->ip();

        if (Exclusions::skip($path, $userAgent, $ip)) {
            return;
        }

        $now = now();
        $entry = Catalogue::match($userAgent);

        Buffer::append(new Hit(
            time: $now->getTimestamp(),
            method: $request->getMethod(),
            path: $path,
            status: $response->getStatusCode(),
            userAgent: $userAgent,
            visitor: Visitor::hash($ip, $userAgent, $now->toDateString()),
            browserSignals: $entry === null && Classifier::looksLikeBrowser($userAgent)
                ? Classifier::hasBrowserHeaders(
                    $userAgent,
                    $request->header('Accept-Language'),
                    $request->header('Sec-Fetch-Mode'),
                    self::secureContext($request),
                    $request->header('Accept'),
                )
                : null,
            inRanges: isset($entry['verify']) ? IpRanges::check($ip, $entry['verify']) : null,
        ));
    }
}
