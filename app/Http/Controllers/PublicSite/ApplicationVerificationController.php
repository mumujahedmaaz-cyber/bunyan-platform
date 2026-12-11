<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Exceptions\ApplicationAlreadyFinalizedException;
use App\Exceptions\InvalidAccessTokenException;
use App\Http\Controllers\Controller;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Security\AccessTokenService;
use Illuminate\Http\Response;

class ApplicationVerificationController extends Controller
{
    public function __construct(
        private SafeApplicationService $applicationService,
    ) {}

    public function verify(string $token, AccessTokenService $tokens): Response
    {
        try {
            $application = $this->applicationService->verifyDraftAndCommit($token);

            $access = $tokens->issueToken(
                purpose: 'application_status',
                expiresAt: now()->addDays(7),
                applicationId: $application->id,
            );

            $data = [
                'status' => 'verified_success',
                'application' => $application,
                'statusToken' => $access['plain_token'],
            ];
        } catch (ApplicationAlreadyFinalizedException) {
            $data = ['status' => 'already_finalized', 'application' => null];
        } catch (InvalidAccessTokenException) {
            $data = ['status' => 'invalid_or_expired_token', 'application' => null];
        }

        return response()->view('public.application-verified', $data)
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
