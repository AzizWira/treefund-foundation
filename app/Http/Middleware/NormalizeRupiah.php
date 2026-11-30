<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeRupiah
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach (['price', 'amount', 'allocated_amount'] as $field) {
            $value = $request->input($field);
            if (is_string($value) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $value)) {
                $request->merge([$field => str_replace('.', '', $value)]);
            }
        }

        return $next($request);
    }
}
