<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BootcampEnrollment;
use App\Models\DailyLog;
use App\Models\ProgramRun;
use App\Models\TaskSubmission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MentorController extends Controller
{
    public function index(Request $request): View
    {
        $runs = $request->user()->mentoredRuns()->orderBy('cohort_title')->paginate(20);

        return view('admin.mentor', compact('runs'));
    }

    public function show(ProgramRun $run): View
    {
        abort_unless($run->program_type === 'bootcamp', 404);

        $enrollments = BootcampEnrollment::with(['application.student', 'currentStage'])
            ->where('program_run_id', $run->id)->orderBy('id')->paginate(20, pageName: 'students');
        $submissions = TaskSubmission::with(['task', 'enrollment.application.student'])
            ->where('program_run_id', $run->id)->where('status', 'pending_review')
            ->latest('id')->paginate(15, pageName: 'submissions');
        $blockers = DailyLog::with('enrollment.application.student')
            ->where('program_run_id', $run->id)->where('has_blocker', true)
            ->whereIn('blocker_status', ['open', 'in_progress'])
            ->latest('id')->paginate(15, pageName: 'blockers');

        return view('admin.mentor', compact('run', 'enrollments', 'submissions', 'blockers'));
    }
}
