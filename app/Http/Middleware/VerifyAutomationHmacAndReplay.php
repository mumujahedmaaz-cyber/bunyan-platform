<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class VerifyAutomationHmacAndReplay
{
    /**
     * Handle an incoming request and enforce Bearer token, HMAC signature, timestamp window, and nonce uniqueness.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = (string) config('services.automation.token');
        $bearerToken = (string) $request->bearerToken();

        if ($configuredToken === '' || ! hash_equals($configuredToken, $bearerToken)) {
            return response()->json(['error' => 'Unauthorized: Invalid service token'], 401);
        }

        $clientId = $request->header('X-Client-Id');
        $timestamp = $request->header('X-Request-Timestamp');
        $nonce = $request->header('X-Request-Nonce');
        $signature = $request->header('X-Signature');
        $idempotencyKey = $request->header('Idempotency-Key', '');
        $sigVersion = $request->header('X-Signature-Version');

        if (! $clientId || ! $timestamp || ! $nonce || ! $signature) {
            return response()->json(['error' => 'Missing required security headers'], 401);
        }

        if ($sigVersion !== 'v2') {
            return response()->json(['error' => 'Unauthorized: Signature version v2 is required'], 401);
        }

        if (! ctype_digit((string) $timestamp) || strlen($clientId) > 100 || strlen($nonce) > 190 || strlen($idempotencyKey) > 190) {
            return response()->json(['error' => 'Invalid security headers'], 400);
        }

        $tolerance = (int) config('services.automation.timestamp_tolerance_seconds', 300);
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return response()->json(['error' => 'Unauthorized: Expired Timestamp'], 401);
        }

        $secret = (string) config('services.automation.hmac_secret');
        if ($secret === '') {
            return response()->json(['error' => 'Unauthorized: Service HMAC secret not configured'], 401);
        }

        $path = $request->path();
        $method = $request->method();
        $content = $request->getContent();

        $payloadToSign = "v2.{$clientId}.{$timestamp}.{$nonce}.{$idempotencyKey}.{$method}.{$path}.{$content}";
        $validSignature = hash_equals(hash_hmac('sha256', $payloadToSign, $secret), (string) $signature);

        if (! $validSignature) {
            return response()->json(['error' => 'Unauthorized: Invalid signature'], 401);
        }

        DB::table('automation_request_nonces')->where('expires_at', '<=', now())->limit(100)->delete();
        $reserved = DB::table('automation_request_nonces')->insertOrIgnore([
            'nonce_hash' => hash('sha256', $nonce),
            'expires_at' => now()->addSeconds(max(1, $tolerance * 2)),
        ]);

        if ($reserved === 0) {
            return response()->json(['error' => 'Unauthorized: Nonce Replayed'], 401);
        }

        return $next($request);
    }
}
