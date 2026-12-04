<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Exceptions\ApplicationAlreadyFinalizedException;
use App\Exceptions\InvalidAccessTokenException;
use App\Http\Controllers\Controller;
use App\Services\Admissions\SafeApplicationService;
use Illuminate\Contracts\View\View;

class ApplicationVerificationController extends Controller
{
    public function __construct(
        private SafeApplicationService $applicationService,
    ) {}

    public function verify(string $token): View
    {
        try {
            $application = $this->applicationService->verifyDraftAndCommit($token);

            return view('public.application-verified', [
                'status' => 'verified_success',
                'application' => $application,
            ]);
        } catch (ApplicationAlreadyFinalizedException $e) {
            return view('public.application-verified', [
                'status' => 'already_finalized',
                'application' => null,
            ]);
        } catch (InvalidAccessTokenException $e) {
            return view('public.application-verified', [
                'status' => 'invalid_or_expired_token',
                'application' => null,
            ]);
        }
    }
}
