<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Models\Application;
use App\Models\Certificate;
use App\Models\ProgramRun;
use App\Models\SiteMetric;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SiteMetricsService
{
    /**
     * Recalculate live counts for all 9 canonical site metrics.
     *
     * @return Collection<int, SiteMetric>
     */
    public function recalculateAllMetrics(?int $updatedByUserId = null): Collection
    {
        $liveValues = [
            'page_views_total' => (int) ProgramRun::sum('page_views_total'),
            'total_applications_submitted' => Application::count(),
            'unique_applicants_count' => Application::distinct('student_id')->count('student_id'),
            'total_accepted_seats' => Application::where('status', 'accepted')->count(),
            'unique_beneficiaries_count' => Application::where(function ($q): void {
                $q->where('status', 'accepted')
                    ->orWhere('attendance_status', 'confirmed_present');
            })->distinct('student_id')->count('student_id'),
            'bootcamp_graduates_count' => Certificate::where('certificate_type', 'bootcamp_completion')
                ->where('status', 'active')
                ->count(),
            'verified_workshop_attendances' => Application::where('attendance_status', 'confirmed_present')->count(),
            'completed_bootcamp_runs' => ProgramRun::where('program_type', 'bootcamp')
                ->where('status', 'completed')
                ->count(),
            'completed_workshop_runs' => ProgramRun::where('program_type', 'workshop')
                ->where('status', 'completed')
                ->count(),
        ];

        DB::transaction(function () use ($liveValues, $updatedByUserId): void {
            foreach ($liveValues as $metricKey => $val) {
                SiteMetric::where('metric_key', $metricKey)->update([
                    'cached_live_value' => $val,
                    'last_recalculated_at' => now(),
                    'updated_by' => $updatedByUserId,
                    'updated_at' => now(),
                ]);
            }
        });

        /** @var Collection<int, SiteMetric> $metrics */
        $metrics = SiteMetric::orderBy('display_order')->get();

        return $metrics;
    }

    /**
     * Fetch visible metrics for public display with display_total computed.
     *
     * @return Collection<int, SiteMetric>
     */
    public function getPublicHomeMetrics(): Collection
    {
        /** @var Collection<int, SiteMetric> $metrics */
        $metrics = SiteMetric::where('is_visible_on_home', true)
            ->orderBy('display_order')
            ->get();

        $metrics->each(function (SiteMetric $metric): void {
            $metric->display_total = (int) ($metric->historical_base_value + $metric->cached_live_value);
        });

        return $metrics;
    }
}
