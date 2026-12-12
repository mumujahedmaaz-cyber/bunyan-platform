<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Exceptions\VerificationRateLimitException;
use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Services\Admissions\SafeApplicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProgramRunController extends Controller
{
    public function __construct(
        private SafeApplicationService $applicationService,
    ) {}

    public function show(string $programSlug, string $runCode, Request $request): Response
    {
        /** @var Program $program */
        $program = Program::where('slug', $programSlug)
            ->where('is_published_on_catalog', true)
            ->firstOrFail();

        /** @var ProgramRun $run */
        $run = ProgramRun::with(['activeFormVersion', 'program'])
            ->where('program_id', $program->id)
            ->where('run_code', $runCode)
            ->where('status', '!=', 'draft')
            ->firstOrFail();

        ProgramRun::where('id', $run->id)->increment('page_views_total');
        $run->refresh();

        $query = $request->query();
        $refRaw = is_string($query['ref'] ?? null) ? $query['ref'] : '';
        $trafficSource = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $refRaw) ?? '', 0, 100);

        $reviews = Review::with('student:id,full_name')
            ->where('program_run_id', $run->id)
            ->where('moderation_status', 'approved')
            ->latest()
            ->get();

        $reviewToken = is_string($query['token'] ?? null) && strlen($query['token']) <= 255
            ? $query['token']
            : null;

        $response = response()->view('public.program-run', compact('program', 'run', 'trafficSource', 'reviews', 'reviewToken'));

        return array_key_exists('token', $query)
            ? $response->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            : $response;
    }

    public function submitApplicationDraft(string $programSlug, string $runCode, Request $request): RedirectResponse
    {
        /** @var Program $program */
        $program = Program::where('slug', $programSlug)
            ->where('is_published_on_catalog', true)
            ->firstOrFail();

        /** @var ProgramRun $run */
        $run = ProgramRun::with('activeFormVersion')
            ->where('program_id', $program->id)
            ->where('run_code', $runCode)
            ->where('status', '!=', 'draft')
            ->firstOrFail();

        $validated = $request->validate([
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'telegram_username' => 'nullable|string|max:100',
            'github_url' => 'nullable|url:http,https|max:255',
            'linkedin_url' => 'nullable|url:http,https|max:255',
            'traffic_source' => 'nullable|string|max:100',
            'privacy_consent' => 'required|accepted',
            'adult_confirmation' => 'required|accepted',
            'answers' => 'sometimes|array',
        ]);

        $applicantData = [
            'full_name' => $validated['full_name'],
            'adult_confirmation' => true,
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'telegram_username' => $validated['telegram_username'] ?? null,
            'github_url' => $validated['github_url'] ?? null,
            'linkedin_url' => $validated['linkedin_url'] ?? null,
        ];

        try {
            $this->applicationService->submitDraft(
                programRun: $run,
                applicantData: $applicantData,
                answers: $validated['answers'] ?? [],
                trafficSource: $validated['traffic_source'] ?? null,
                submitterIp: $request->ip(),
            );
        } catch (VerificationRateLimitException $e) {
            return back()->withInput()->withErrors([
                'email' => 'تم تجاوز حد إرسال روابط التحقق مؤقتًا. يرجى الانتظار قليلاً قبل المحاولة مجدداً.',
            ]);
        }

        ProgramRun::where('id', $run->id)->increment('form_starts_total');

        return back()->with(
            'success_message',
            'طلبك بانتظار تأكيد البريد. افتح رسالة بنيان واضغط على رابط التأكيد لتثبيت طلبك.'
        );
    }
}
