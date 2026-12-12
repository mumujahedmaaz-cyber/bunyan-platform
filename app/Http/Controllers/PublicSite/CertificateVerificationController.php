<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\Credentials\CertificateAndReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CertificateVerificationController extends Controller
{
    public function __construct(
        private CertificateAndReviewService $credentialService,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $code = trim((string) $request->input('code', ''));
        if ($code !== '') {
            return redirect()->route('public.certificates.verify', ['verificationCode' => $code]);
        }

        return view('public.certificate-verify', [
            'payload' => null,
            'notFound' => false,
            'searchedCode' => null,
        ]);
    }

    public function show(string $verificationCode): View
    {
        try {
            $payload = $this->credentialService->getPublicVerificationPayload(trim($verificationCode));

            return view('public.certificate-verify', [
                'payload' => $payload,
                'notFound' => false,
                'searchedCode' => null,
            ]);
        } catch (ModelNotFoundException) {
            return view('public.certificate-verify', [
                'payload' => null,
                'notFound' => true,
                'searchedCode' => $verificationCode,
            ]);
        }
    }
}
