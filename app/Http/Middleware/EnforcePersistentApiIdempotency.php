<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Casts\EncryptedJson;
use App\Models\ApiIdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnforcePersistentApiIdempotency
{
    private const STATE_CHANGING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Handle incoming request with persistent database-backed idempotency.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), self::STATE_CHANGING_METHODS, true)) {
            return $next($request);
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        if (! $idempotencyKey) {
            return response()->json(['error' => 'Missing Idempotency-Key header'], 400);
        }

        $clientId = $request->header('X-Client-Id', 'default');
        $requestHash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        // Atomically inspect/lock the idempotency record.
        $earlyResponse = null;
        $recordId = null;
        $currentLeaseToken = null;

        DB::transaction(function () use ($clientId, $idempotencyKey, $requestHash, $request, &$earlyResponse, &$recordId, &$currentLeaseToken): void {
            /** @var ApiIdempotencyKey|null $row */
            $row = ApiIdempotencyKey::where('client_identifier', $clientId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $leaseLockedUntil = now()->addSeconds(60);
            $leaseToken = (string) Str::uuid();

            // 1. Existing expired key: renew lifecycle with fresh execution lease
            if ($row !== null && ! $row->expires_at->isFuture()) {
                $row->update([
                    'status' => 'in_progress',
                    'request_hash' => $requestHash,
                    'endpoint_path' => $request->path(),
                    'response_status_code' => null,
                    'response_body_json' => null,
                    'locked_until' => $leaseLockedUntil,
                    'lease_token' => $leaseToken,
                    'expires_at' => now()->addDays(30),
                ]);

                $recordId = $row->id;
                $currentLeaseToken = $leaseToken;

                return;
            }

            // 2. Active (unexpired) existing record
            if ($row !== null && $row->expires_at->isFuture()) {
                if ($row->request_hash !== $requestHash) {
                    $earlyResponse = response()->json(
                        ['error' => 'Idempotency key reused with different payload'],
                        422
                    );

                    return;
                }

                if ($row->status === 'completed') {
                    $earlyResponse = response()->json(
                        $row->response_body_json,
                        $row->response_status_code ?? 200
                    )->header('X-Idempotent-Replay', 'true');

                    return;
                }

                if ($row->status === 'in_progress' && $row->locked_until->isFuture()) {
                    $earlyResponse = response()->json(
                        ['error' => 'Request currently in progress'],
                        409
                    )->header('Retry-After', '5');

                    return;
                }

                // Retry failed or expired lock
                $row->update([
                    'status' => 'in_progress',
                    'request_hash' => $requestHash,
                    'endpoint_path' => $request->path(),
                    'locked_until' => $leaseLockedUntil,
                    'lease_token' => $leaseToken,
                    'expires_at' => now()->addDays(30),
                ]);

                $recordId = $row->id;
                $currentLeaseToken = $leaseToken;

                return;
            }

            // 3. New record insertion
            if ($row === null) {
                try {
                    $newRow = ApiIdempotencyKey::create([
                        'client_identifier' => $clientId,
                        'idempotency_key' => $idempotencyKey,
                        'endpoint_path' => $request->path(),
                        'request_hash' => $requestHash,
                        'status' => 'in_progress',
                        'locked_until' => $leaseLockedUntil,
                        'lease_token' => $leaseToken,
                        'expires_at' => now()->addDays(30),
                    ]);

                    $recordId = $newRow->id;
                    $currentLeaseToken = $leaseToken;
                } catch (QueryException $e) {
                    // Unique constraint race condition: lock and resolve existing row
                    $row = ApiIdempotencyKey::where('client_identifier', $clientId)
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($row->request_hash !== $requestHash) {
                        $earlyResponse = response()->json(
                            ['error' => 'Idempotency key reused with different payload'],
                            422
                        );

                        return;
                    }

                    if ($row->status === 'completed') {
                        $earlyResponse = response()->json(
                            $row->response_body_json,
                            $row->response_status_code ?? 200
                        )->header('X-Idempotent-Replay', 'true');

                        return;
                    }

                    $earlyResponse = response()->json(
                        ['error' => 'Request currently in progress'],
                        409
                    )->header('Retry-After', '5');
                }
            }
        });

        if ($earlyResponse !== null) {
            return $earlyResponse;
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            if ($recordId !== null && $currentLeaseToken !== null) {
                // Ensure lease ownership before updating
                ApiIdempotencyKey::where('id', $recordId)
                    ->where('lease_token', $currentLeaseToken)
                    ->update([
                        'status' => 'failed_retryable',
                        'locked_until' => now(),
                        'updated_at' => now(),
                    ]);
            }

            throw $e;
        }

        if ($recordId !== null && $currentLeaseToken !== null) {
            $statusCode = $response->getStatusCode();
            if ($statusCode >= 200 && $statusCode < 500) {
                // Successful or client responses (2xx, 3xx, 4xx) are completed results
                $decoded = json_decode((string) $response->getContent(), true);
                ApiIdempotencyKey::where('id', $recordId)
                    ->where('lease_token', $currentLeaseToken)
                    ->update([
                        'status' => 'completed',
                        'response_status_code' => $statusCode,
                        'response_body_json' => (new EncryptedJson)->set(new ApiIdempotencyKey, 'response_body_json', $decoded, []),
                        'updated_at' => now(),
                    ]);
            } elseif ($statusCode >= 500) {
                // Server failures are retryable
                ApiIdempotencyKey::where('id', $recordId)
                    ->where('lease_token', $currentLeaseToken)
                    ->update([
                        'status' => 'failed_retryable',
                        'locked_until' => now(),
                        'updated_at' => now(),
                    ]);
            }
        }

        return $response;
    }
}
