<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Exceptions\InvalidAccessTokenException;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ApplicationDraft;
use App\Services\Admissions\SafeApplicationService;
use App\Services\Security\AccessTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ApplicationStatusController extends Controller
{
    public function index(AccessTokenService $tokens): Response
    {
        return $this->show(null, $tokens);
    }

    public function show(?string $token, AccessTokenService $tokens): Response
    {
        $application = null;
        $invalid = false;
        if ($token !== null) {
            try {
                $access = $tokens->consumeToken($token, 'application_status');
                $application = Application::with('programRun')->find($access->application_id);
                $invalid = $application === null;
            } catch (InvalidAccessTokenException) {
                $invalid = true;
            }
        }

        return response()->view('public.application-status', compact('application', 'invalid'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function resend(Request $request, SafeApplicationService $applications, AccessTokenService $tokens): RedirectResponse
    {
        $email = mb_strtolower(trim($request->validate(['email' => 'required|email|max:255'])['email']));
        $key = 'application-status:'.hash('sha256', $email);

        RateLimiter::attempt($key, 3, function () use ($email, $applications, $tokens): void {
            $drafts = ApplicationDraft::where('submitted_email_normalized', $email)
                ->whereIn('status', ['pending_verification', 'converted_to_application'])
                ->latest('id')->get()->unique('program_run_id')->take(5);
            $links = [];

            foreach ($drafts as $draft) {
                if ($draft->status === 'pending_verification') {
                    if ($draft->last_verification_sent_at === null || $draft->last_verification_sent_at->lt(now()->subMinute())) {
                        $applications->resendVerification($draft);
                    }
                    continue;
                }

                if ($draft->converted_application_id !== null) {
                    $token = $tokens->issueToken(
                        purpose: 'application_status',
                        expiresAt: now()->addDays(7),
                        applicationId: $draft->converted_application_id,
                    );
                    $links[] = rtrim((string) config('app.url'), '/').route(
                        'public.applications.status.token', ['token' => $token['plain_token']], absolute: false,
                    );
                }
            }

            if ($links !== []) {
                try {
                    Mail::raw("روابط متابعة طلباتك على منصة بُنيان، صالحة لمدة سبعة أيام.\n\n".implode("\n\n", $links),
                        fn (Message $message) => $message->to($email)->subject('متابعة طلباتك | بُنيان'));
                } catch (TransportExceptionInterface $exception) {
                    report($exception);
                }
            }
        }, 3600);

        return redirect()->route('public.applications.status')
            ->with('success_message', 'إذا كان عندك طلب بهذا البريد، راجع صندوق الوارد والرسائل غير المرغوب فيها.');
    }
}
