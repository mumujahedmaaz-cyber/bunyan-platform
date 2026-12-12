<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AutomationOutbox;
use App\Models\NotificationDelivery;
use App\Models\Application;
use App\Models\DailyLog;
use App\Models\ProgramRun;
use App\Models\TaskSubmission;
use App\Models\SiteMetric;
use App\Services\Analytics\SiteMetricsService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminOverviewController extends Controller
{
    public function __construct(
        private SiteMetricsService $metricsService,
        private AuditLoggerService $auditLogger,
    ) {}

    public function index(): View
    {
        $metrics = SiteMetric::orderBy('display_order')->get();

        $outboxSummary = [
            'pending' => AutomationOutbox::where('status', 'pending')->count(),
            'processing' => AutomationOutbox::where('status', 'processing')->count(),
            'failed_permanent' => AutomationOutbox::where('status', 'failed_permanent')->count(),
            'notification_failed' => NotificationDelivery::whereIn('status', ['failed_retryable', 'failed_permanent', 'bounced'])->count(),
            'notification_ambiguous' => NotificationDelivery::where('status', 'ambiguous_needs_review')->count(),
        ];

        $applications = Application::where('status', 'under_review')
            ->selectRaw('program_run_id, count(*) as total')->groupBy('program_run_id')->pluck('total', 'program_run_id');
        $submissions = TaskSubmission::where('status', 'pending_review')
            ->selectRaw('program_run_id, count(*) as total')->groupBy('program_run_id')->pluck('total', 'program_run_id');
        $blockers = DailyLog::where('has_blocker', true)->whereIn('blocker_status', ['open', 'in_progress'])
            ->selectRaw('program_run_id, count(*) as total')->groupBy('program_run_id')->pluck('total', 'program_run_id');
        $workRuns = ProgramRun::whereKey($applications->keys()->merge($submissions->keys())->merge($blockers->keys())->unique()->all())
            ->orderBy('cohort_title')->get(['id', 'cohort_title', 'program_type']);

        return view('admin.overview', compact('metrics', 'outboxSummary', 'workRuns', 'applications', 'submissions', 'blockers'));
    }

    public function recalculateMetrics(): RedirectResponse
    {
        $this->metricsService->recalculateAllMetrics((int) Auth::id());

        return back()->with('success_message', 'تمت إعادة احتساب كافة المؤشرات المباشرة بنجاح.');
    }

    public function updateMetric(Request $request, SiteMetric $metric): RedirectResponse
    {
        // User Input Manipulation: Normalize leading zeros (e.g. '041' -> 41), Eastern Arabic digits (٠-٩), commas, and spaces
        if ($request->has('historical_base_value')) {
            $request->merge([
                'historical_base_value' => $this->normalizeIntegerInput($request->input('historical_base_value')),
            ]);
        }

        if ($request->has('display_order')) {
            $request->merge([
                'display_order' => $this->normalizeIntegerInput($request->input('display_order')),
            ]);
        }

        $validated = $request->validate([
            'historical_base_value' => 'required|integer|min:0',
            'is_visible_on_home' => 'required|boolean',
            'display_order' => 'required|integer|min:1|max:100',
        ], [
            'historical_base_value.required' => 'حقل الأساس التاريخي مطلوب.',
            'historical_base_value.integer' => 'حقل الأساس التاريخي يجب أن يكون رقماً صحيحاً (مثال: 0 أو 41).',
            'historical_base_value.min' => 'حقل الأساس التاريخي لا يمكن أن يكون سالباً.',
            'is_visible_on_home.required' => 'يرجى تحديد حالة العرض في الصفحة الرئيسية.',
            'is_visible_on_home.boolean' => 'قيمة خيار الظهور غير صحيحة.',
            'display_order.required' => 'حقل الترتيب مطلوب.',
            'display_order.integer' => 'حقل الترتيب يجب أن يكون رقماً صحيحاً.',
            'display_order.min' => 'الترتيب يجب أن يكون 1 على الأقل.',
            'display_order.max' => 'الترتيب لا يمكن أن يتجاوز 100.',
        ]);

        $oldValues = [
            'historical_base_value' => $metric->historical_base_value,
            'is_visible_on_home' => $metric->is_visible_on_home,
            'display_order' => $metric->display_order,
        ];

        $metric->update([
            'historical_base_value' => (int) $validated['historical_base_value'],
            'is_visible_on_home' => (bool) $validated['is_visible_on_home'],
            'display_order' => (int) $validated['display_order'],
            'updated_by' => Auth::id(),
        ]);

        $this->auditLogger->log(
            actorType: 'user',
            actorId: (int) Auth::id(),
            action: 'site_metric.updated',
            targetType: 'site_metric',
            targetId: $metric->id,
            oldValues: $oldValues,
            newValues: $validated,
        );

        return back()->with('success_message', "تم تحديث المؤشر '{$metric->label_ar}' بنجاح.");
    }

    /**
     * Normalize user numeric input: converts Arabic/Persian digits, removes spaces/commas, and normalizes leading zeros.
     */
    private function normalizeIntegerInput(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $str = trim((string) $value);

        // Convert Eastern Arabic numerals (٠-٩) and Persian numerals (۰-۹) to standard digits (0-9)
        $arabicEastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $standard = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $str = str_replace($arabicEastern, $standard, $str);
        $str = str_replace($persian, $standard, $str);
        $str = str_replace([',', ' '], '', $str);

        // If the string is a valid integer representation (including with leading zeros like "041" or "00"), cast to int
        if (preg_match('/^-?\d+$/', $str)) {
            return (int) $str;
        }

        return $value;
    }
}
