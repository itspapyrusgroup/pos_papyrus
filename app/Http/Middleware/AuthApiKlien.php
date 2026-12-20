<?php

namespace App\Http\Middleware;

use App\Models\ApiKlien;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Autentikasi token Bearer untuk aplikasi eksternal (/api/v1). */
class AuthApiKlien
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $klien = $token === '' ? null : ApiKlien::query()->where('token_hash', ApiKlien::hash($token))->first();

        if (!$klien || !$klien->bolehDipakai()) {
            return new JsonResponse(['message' => 'Token tidak valid, nonaktif, atau kedaluwarsa.'], 401);
        }

        // Tulis penanda pemakaian paling sering sekali per menit agar tidak membebani database.
        if (!$klien->terakhir_dipakai_pada || $klien->terakhir_dipakai_pada->lt(now()->subMinute())) {
            $klien->forceFill(['terakhir_dipakai_pada' => now(), 'terakhir_dipakai_ip' => $request->ip()])->saveQuietly();
        }

        $request->attributes->set('api_klien', $klien);

        return $next($request);
    }
}
