<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request and attach standard HTTP security headers.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');

        // HSTS (HTTP Strict Transport Security)
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        $viteHttpOrigin = '';
        $viteWsOrigin = '';

        // Allow Vite HMR dev server origin only in local development when `public/hot` is active.
        if (app()->environment('local') && is_file(public_path('hot'))) {
            $hotUrl = trim((string) file_get_contents(public_path('hot')));
            $parts = parse_url($hotUrl);
            $scheme = $parts['scheme'] ?? '';
            $host = $parts['host'] ?? '';
            $port = $parts['port'] ?? null;

            $isSafeDevHost = $host !== '' && (
                in_array($host, ['localhost', '127.0.0.1', '[::1]', $request->getHost()], true)
                || str_ends_with($host, '.test')
            );

            if (in_array($scheme, ['http', 'https'], true) && $isSafeDevHost && is_int($port)) {
                $viteHttpOrigin = " {$scheme}://{$host}:{$port}";
                $wsScheme = $scheme === 'https' ? 'wss' : 'ws';
                $viteWsOrigin = " {$wsScheme}://{$host}:{$port}";
            }
        }

        $csp = "default-src 'self'; "
            . "script-src 'self' 'unsafe-inline'{$viteHttpOrigin} https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://unpkg.com; "
            . "style-src 'self' 'unsafe-inline'{$viteHttpOrigin} https://cdnjs.cloudflare.com https://unpkg.com https://fonts.googleapis.com; "
            . "font-src 'self' data:{$viteHttpOrigin} https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
            . "img-src 'self' data: blob: https:; "
            . "connect-src 'self' https:{$viteHttpOrigin}{$viteWsOrigin}; "
            . "frame-ancestors 'self'; "
            . "form-action 'self';";

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
