<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\ProgramRun;
use App\Models\Review;
use App\Services\Analytics\SiteMetricsService;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __construct(
        private SiteMetricsService $metricsService,
    ) {}

    public function index(): View
    {
        $metrics = $this->metricsService->getPublicHomeMetrics();

        $catalogPrograms = Program::with(['runs' => function ($query): void {
            $query->whereIn('status', ['registration_open', 'ongoing'])
                ->orderBy('registration_starts_at', 'asc');
        }])
            ->where('is_published_on_catalog', true)
            ->get();

        $recordedWorkshops = ProgramRun::with('program')
            ->where('program_type', 'workshop')
            ->where('status', 'completed')
            ->whereNotNull('recorded_video_url')
            ->orderByDesc('ends_at')
            ->take(8)
            ->get();

        $featuredReviews = Review::with([
            'student:id,full_name',
            'programRun:id,cohort_title',
        ])
            ->where('moderation_status', 'approved')
            ->where('is_featured_on_home', true)
            ->latest()
            ->take(12)
            ->get();

        return view('public.home', compact('metrics', 'catalogPrograms', 'recordedWorkshops', 'featuredReviews'));
    }
}
