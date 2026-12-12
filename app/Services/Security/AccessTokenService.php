<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Exceptions\InvalidAccessTokenException;
use App\Models\AccessToken;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class AccessTokenService
{
    /** @var list<string> Purposes that are strictly single-use. */
    private const SINGLE_USE_PURPOSES = [
        'draft_email_verification',
        'telegram_link_onboarding',
        'telegram_relink',
        'student_verified_review',
    ];

    /**
     * Issue a new cryptographically secure access token.
     *
     * @return array{plain_token: string, model: AccessToken}
     */
    public function issueToken(
        string $purpose,
        DateTimeInterface $expiresAt,
        ?int $draftId = null,
        ?int $studentId = null,
        ?int $applicationId = null,
        ?int $maxUses = null,
    ): array {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        if (in_array($purpose, self::SINGLE_USE_PURPOSES, true)) {
            $maxUses = 1;
        }

        $accessToken = AccessToken::create([
            'token_hash' => $tokenHash,
            'purpose' => $purpose,
            'draft_id' => $draftId,
            'student_id' => $studentId,
            'application_id' => $applicationId,
            'max_uses' => $maxUses,
            'uses_count' => 0,
            'expires_at' => $expiresAt,
        ]);

        return ['plain_token' => $plainToken, 'model' => $accessToken];
    }

    /**
     * Consume an access token atomically with row-level locking.
     *
     * @throws InvalidAccessTokenException
     */
    public function consumeToken(string $plainToken, string $expectedPurpose): AccessToken
    {
        return DB::transaction(function () use ($plainToken, $expectedPurpose): AccessToken {
            $hash = hash('sha256', $plainToken);

            /** @var AccessToken|null $token */
            $token = AccessToken::where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($token === null || $token->purpose !== $expectedPurpose) {
                throw new InvalidAccessTokenException('not_found', 'Token not found or purpose mismatch.');
            }

            if ($token->revoked_at !== null) {
                throw new InvalidAccessTokenException('revoked', 'Token has been revoked.');
            }

            if (! $token->expires_at->isFuture()) {
                throw new InvalidAccessTokenException('expired', 'Token has expired.');
            }

            if ($token->max_uses !== null && $token->uses_count >= $token->max_uses) {
                throw new InvalidAccessTokenException('exhausted', 'Token has been fully consumed.');
            }

            $token->uses_count = $token->uses_count + 1;
            $token->first_used_at = $token->first_used_at ?? now();
            $token->last_used_at = now();
            $token->save();

            return $token;
        });
    }

    /**
     * Revoke all matching active tokens for a given target.
     */
    public function revokeTokensForTarget(
        string $purpose,
        ?int $studentId = null,
        ?int $applicationId = null,
        ?int $revokedByUserId = null,
        string $reason = 'Superseded or manually revoked',
    ): int {
        $query = AccessToken::where('purpose', $purpose)
            ->whereNull('revoked_at');

        if ($studentId !== null) {
            $query->where('student_id', $studentId);
        }

        if ($applicationId !== null) {
            $query->where('application_id', $applicationId);
        }

        return $query->update([
            'revoked_at' => now(),
            'revoked_by' => $revokedByUserId,
            'revoke_reason' => $reason,
        ]);
    }
}
