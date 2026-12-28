<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectArrayQuery
{
    /**
     * No page takes array filters, so a URL such as ?search[]=x is malformed.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $value) {
            abort_if(is_array($value), Response::HTTP_BAD_REQUEST, 'Parameter URL tidak valid.');
        }

        return $next($request);
    }
}
