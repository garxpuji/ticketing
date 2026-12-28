<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\BillingInstance;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckTenantApiKey
{
    /**
     * Handle an incoming request.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-KEY') ?? $request->bearerToken();

        if (blank($apiKey)) {
            if ($request->has('api_key')) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'API Key must be provided securely via X-API-KEY or Authorization Bearer header, not via query string or body.',
                ], Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse([
                'success' => false,
                'message' => 'API Key is missing. Please provide X-API-KEY header.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $apiKey = (string) $apiKey;
        $keyHash = hash('sha256', $apiKey);
        $tenantCode = $request->header('X-Tenant-Code') ?? $request->input('tenant_code');

        // Not cached: a revoked key or deactivated tenant must be rejected immediately.
        $tenant = BillingInstance::query()
            ->where('is_active', true)
            ->whereIn('api_key', [$apiKey, $keyHash])
            ->when(is_string($tenantCode) && $tenantCode !== '', fn ($q) => $q->where('tenant_code', strtoupper($tenantCode)))
            ->first();

        // Database collations may ignore case, so confirm the exact key here.
        if (!$tenant || (!hash_equals($tenant->api_key, $apiKey) && !hash_equals($tenant->api_key, $keyHash))) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Invalid or inactive API Key.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Attach tenant object to request attributes
        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
