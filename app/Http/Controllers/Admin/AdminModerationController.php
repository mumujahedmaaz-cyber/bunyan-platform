<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Inquiry;
use App\Models\Review;
use App\Models\User;
use App\Services\Credentials\CertificateAndReviewService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminModerationController extends Controller
{
    // ──────────────────────────────────────────────────────────────────
    // Reviews
    // ──────────────────────────────────────────────────────────────────

    public function reviewsIndex(Request $request): View
    {
        $query = Review::with(['student', 'programRun.program', 'moderator']);

        if ($request->filled('status')) {
            $query->where('moderation_status', $request->query('status'));
        }

        $reviews = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.moderation.reviews', compact('reviews'));
    }

    public function reviewsUpdate(
        Request $request,
        Review $review,
        AuditLoggerService $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'moderation_status' => 'required|string|in:pending,approved,rejected,hidden',
            'is_featured_on_home' => 'sometimes|boolean',
        ]);

        $oldValues = [
            'moderation_status' => $review->moderation_status,
            'is_featured_on_home' => $review->is_featured_on_home,
        ];

        $review->moderation_status = $validated['moderation_status'];
        if ($request->has('is_featured_on_home')) {
            $review->is_featured_on_home = $request->boolean('is_featured_on_home');
        }
        $review->moderated_by = (int) Auth::id();
        $review->moderated_at = now();
        $review->save();

        $auditLogger->log(
            actorType: 'user',
            actorId: (int) Auth::id(),
            action: 'review.moderated',
            targetType: 'review',
            targetId: $review->id,
            oldValues: $oldValues,
            newValues: [
                'moderation_status' => $review->moderation_status,
                'is_featured_on_home' => $review->is_featured_on_home,
            ],
        );

        return back()->with('success_message', 'تم تحديث حالة التقييم بنجاح.');
    }

    public function reviewsDestroy(Review $review, AuditLoggerService $auditLogger): RedirectResponse
    {
        DB::transaction(function () use ($review, $auditLogger): void {
            $auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'review.deleted',
                targetType: 'review',
                targetId: $review->id,
                oldValues: ['student_id' => $review->student_id, 'rating' => $review->rating],
                reason: 'Deleted review from moderation panel',
            );

            $review->delete();
        });

        return back()->with('success_message', 'تم حذف التقييم بنجاح.');
    }

    // ──────────────────────────────────────────────────────────────────
    // Certificates
    // ──────────────────────────────────────────────────────────────────

    public function certificatesIndex(Request $request): View
    {
        $query = Certificate::with(['student', 'programRun.program', 'issuer', 'revoker']);

        if (in_array($request->query('status'), ['active', 'revoked'], true)) {
            $query->where('status', $request->query('status'));
        }

        $certificates = $query
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin.moderation.certificates', compact('certificates'));
    }

    public function certificatesRevoke(
        Request $request,
        Certificate $certificate,
        CertificateAndReviewService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'revocation_reason' => 'required|string|max:1000',
        ]);

        $service->revokeCertificate(
            cert: $certificate,
            revokedByUserId: (int) Auth::id(),
            reason: $validated['revocation_reason'],
        );

        return back()->with('success_message', "تم سحب وإلغاء الشهادة {$certificate->verification_code} بنجاح.");
    }

    public function certificatesReissue(
        Request $request,
        Certificate $certificate,
        CertificateAndReviewService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'corrected_recipient_name' => 'nullable|string|max:150',
        ]);

        try {
            $newCert = $service->reissueCertificate(
                revokedCert: $certificate,
                issuedByUserId: (int) Auth::id(),
                correctedRecipientName: $validated['corrected_recipient_name'] ?? null,
            );
        } catch (\LogicException $e) {
            return back()->withErrors(['reissue_error' => $e->getMessage()]);
        }

        return back()->with('success_message', "تمت إعادة إصدار الشهادة بنجاح برمز جديد: {$newCert->verification_code}");
    }

    // ──────────────────────────────────────────────────────────────────
    // Inquiries
    // ──────────────────────────────────────────────────────────────────

    public function inquiriesIndex(Request $request): View
    {
        $query = Inquiry::with('assignee');

        $filters = $request->validate([
            'type' => ['nullable', 'in:volunteer,mentor,sponsor'],
            'status' => ['nullable', 'in:new,under_review,archived'],
            'assignee' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! empty($filters['type'])) {
            $query->where('inquiry_type', $filters['type']);
        }
        if (! empty($filters['status'])) {
            $query->whereIn('status', match ($filters['status']) {
                'new' => ['new'],
                'under_review' => ['under_review', 'contacted'],
                'archived' => ['archived', 'accepted_onboarded', 'declined'],
            });
        }
        if (! empty($filters['assignee'])) {
            $query->where('assigned_to', $filters['assignee']);
        }

        $inquiries = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $assignees = User::where('is_active', true)->whereNull('deactivated_at')->orderBy('name')->get()
            ->filter(fn (User $user) => $user->isAdmin() || $user->hasStaffResponsibility('coordinator'));

        return view('admin.moderation.inquiries', compact('inquiries', 'assignees'));
    }

    public function inquiriesUpdate(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|string|in:new,under_review,contacted,accepted_onboarded,declined,archived',
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deactivated_at'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $user = User::find($value);
                    if (! $user || (! $user->isAdmin() && ! $user->hasStaffResponsibility('coordinator'))) {
                        $fail('اختر مسؤول منصة أو منسّق برامج لمتابعة الطلب.');
                    }
                },
            ],
            'internal_notes' => 'nullable|string',
        ]);

        $inquiry->update([
            'status' => $validated['status'],
            'assigned_to' => ! empty($validated['assigned_to']) ? (int) $validated['assigned_to'] : null,
            'internal_notes' => $validated['internal_notes'] ?? null,
        ]);

        return back()->with('success_message', "تم تحديث حالة طلب التواصل #{$inquiry->id} بنجاح.");
    }

    public function inquiriesDestroy(Inquiry $inquiry, AuditLoggerService $auditLogger): RedirectResponse
    {
        $inquiryId = $inquiry->id;

        DB::transaction(function () use ($inquiry, $auditLogger): void {
            $auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'inquiry.deleted',
                targetType: 'inquiry',
                targetId: $inquiry->id,
                oldValues: ['inquiry_type' => $inquiry->inquiry_type],
                reason: 'Deleted inquiry from moderation panel',
            );

            $inquiry->delete();
        });

        return back()->with('success_message', "تم حذف طلب التواصل #{$inquiryId} بنجاح.");
    }
}
