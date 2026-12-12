<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Exceptions\DuplicateReviewException;
use App\Exceptions\IneligibleReviewerException;
use App\Exceptions\InvalidAccessTokenException;
use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Services\Credentials\CertificateAndReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicInteractionController extends Controller
{
    public function __construct(
        private CertificateAndReviewService $credentialService,
    ) {}

    public function requestReviewToken(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'program_run_id' => 'nullable|integer',
        ]);

        try {
            $this->credentialService->requestReviewToken(
                email: $validated['email'],
                programRunId: isset($validated['program_run_id']) ? (int) $validated['program_run_id'] : null,
            );
        } catch (IneligibleReviewerException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'نعتذر، كتابة التقييمات مخصصة حصرياً لخريجي المعسكرات والحاضرين الموثقين للورش التدريبية لضمان مصداقية التقييمات.'], 403);
            }

            return back()->withInput($request->except('review_token'))->withErrors([
                'review_error' => 'نعتذر، كتابة التقييمات مخصصة حصرياً لخريجي المعسكرات والحاضرين الموثقين للورش التدريبية لضمان مصداقية التقييمات.',
            ]);
        } catch (DuplicateReviewException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'لقد قمت بإرسال تقييم مسبقاً لهذا البرنامج.'], 409);
            }

            return back()->withInput($request->except('review_token'))->withErrors([
                'review_error' => 'لقد قمت بإرسال تقييم مسبقاً لهذا البرنامج.',
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'تم إرسال رمز كتابة التقييم إلى بريدك الإلكتروني.'], 200);
        }

        return back()->with('review_token_sent', 'تم إرسال رمز كتابة التقييم إلى بريدك الإلكتروني بنجاح.');
    }

    public function submitReview(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'review_token' => 'required|string|max:255',
            'program_run_id' => 'nullable|integer',
            'rating' => 'required|integer|between:1,5',
            'comment' => 'required|string|min:10|max:1000',
        ]);

        try {
            $this->credentialService->submitVerifiedReview(
                plainToken: $validated['review_token'],
                programRunId: isset($validated['program_run_id']) ? (int) $validated['program_run_id'] : null,
                rating: (int) $validated['rating'],
                comment: $validated['comment'],
            );
        } catch (InvalidAccessTokenException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'رمز التحقق من الهوية غير صالح أو منتهي الصلاحية أو تم استخدامه مسبقاً.'], 422);
            }

            return back()->withInput($request->except('review_token'))->withErrors([
                'review_error' => 'رمز التحقق من الهوية غير صالح أو منتهي الصلاحية أو تم استخدامه مسبقاً.',
            ]);
        } catch (IneligibleReviewerException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'نعتذر، كتابة التقييمات مخصصة حصرياً لخريجي المعسكرات والحاضرين الموثقين للورش التدريبية لضمان مصداقية التقييمات.'], 403);
            }

            return back()->withInput($request->except('review_token'))->withErrors([
                'review_error' => 'نعتذر، كتابة التقييمات مخصصة حصرياً لخريجي المعسكرات والحاضرين الموثقين للورش التدريبية لضمان مصداقية التقييمات.',
            ]);
        } catch (DuplicateReviewException $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'لقد قمت بإرسال تقييم مسبقاً لهذا البرنامج.'], 409);
            }

            return back()->withInput($request->except('review_token'))->withErrors([
                'review_error' => 'لقد قمت بإرسال تقييم مسبقاً لهذا البرنامج.',
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'شكرًا لك! تم إرسال تقييمك الموثق بنجاح وسيتم اعتماده ونشره بعد المراجعة.'], 201);
        }

        return back()->with('review_success', 'شكرًا لك! تم إرسال تقييمك الموثق بنجاح وسيتم اعتماده ونشره بعد المراجعة.');
    }

    public function submitInquiry(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'inquiry_type' => 'required|string|in:volunteer,mentor,sponsor',
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:255',
            'phone_or_telegram' => 'nullable|string|max:100',
            'organization_name' => 'nullable|string|max:150',
            'role_or_specialty' => 'nullable|string|max:150',
            'weekly_availability_hours' => 'nullable|integer|min:1|max:60',
            'portfolio_or_linkedin_url' => 'nullable|url:http,https|max:500',
            'message_or_proposal' => 'required|string|max:2000',
        ]);

        Inquiry::create([
            'inquiry_type' => $validated['inquiry_type'],
            'full_name' => $validated['full_name'],
            'email' => $validated['email'],
            'phone_or_telegram' => $validated['phone_or_telegram'] ?? '',
            'organization_name' => $validated['organization_name'] ?? null,
            'role_or_specialty' => $validated['role_or_specialty'] ?? null,
            'weekly_availability_hours' => isset($validated['weekly_availability_hours']) ? (int) $validated['weekly_availability_hours'] : null,
            'portfolio_or_linkedin_url' => $validated['portfolio_or_linkedin_url'] ?? null,
            'message_or_proposal' => $validated['message_or_proposal'],
            'status' => 'new',
        ]);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'تم استلام طلبك بنجاح. سيتواصل فريق بنيان معك قريبًا.'], 201);
        }

        return back()->with('inquiry_success', 'شكرًا لتواصلك معنا! تم استلام طلبك بنجاح وسيقوم فريق بنيان بالتواصل معك قريبًا.');
    }
}
