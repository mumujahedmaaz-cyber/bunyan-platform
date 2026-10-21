<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProgramRun;
use App\Services\Automation\TransactionalOutboxService;
use App\Services\Bootcamp\PointsLedgerService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Console\Command;

class PublishWeeklyLeaderboardsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bunyan:publish-weekly-leaderboards';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Compute and publish weekly leaderboard summaries to Telegram for active bootcamp cohorts.';

    public function __construct(
        private readonly PointsLedgerService $pointsService,
        private readonly TransactionalOutboxService $outboxService,
        private readonly AuditLoggerService $auditLogger
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $runs = ProgramRun::where('program_type', 'bootcamp')
            ->where('status', 'ongoing')
            ->get();

        if ($runs->isEmpty()) {
            $this->info('No ongoing bootcamp runs found.');

            return self::SUCCESS;
        }

        foreach ($runs as $run) {
            $leaderboard = $this->pointsService->getWeeklyLeaderboard($run, now(), 5);

            $textLines = [
                "🏆 **صدارة الأسبوع في معسكر: {$run->cohort_title}**",
                '──────────────',
            ];

            if ($leaderboard->isEmpty()) {
                $textLines[] = 'لا توجد نقاط مسجلة لهذا الأسبوع بعد.';
            } else {
                foreach ($leaderboard as $index => $item) {
                    $rank = $index + 1;
                    $name = $item['student_name'];
                    $pts = $item['weekly_points'];
                    $streak = $item['current_streak_days'];
                    $textLines[] = "{$rank}. {$name} — {$pts} نقطة (🔥 {$streak} يوم)";
                }
            }

            $textLines[] = '──────────────';
            $textLines[] = 'استمروا في العطاء والمثابرة اليومية! 💪';

            $formattedText = implode("\n", $textLines);

            $this->outboxService->enqueueEvent(
                eventType: 'publish_weekly_leaderboard_to_telegram',
                aggregateType: 'program_run',
                aggregateId: $run->id,
                payload: [
                    'program_run_id' => $run->id,
                    'telegram_group_id' => $run->telegram_group_id,
                    'leaderboard' => $leaderboard->toArray(),
                    'formatted_text' => $formattedText,
                    'telegram_text_ar' => $formattedText,
                ]
            );

            $this->auditLogger->log(
                actorType: 'system_automation',
                actorId: null,
                action: 'leaderboard.weekly_published',
                targetType: 'program_run',
                targetId: $run->id,
                oldValues: null,
                newValues: [
                    'top_count' => $leaderboard->count(),
                    'telegram_group_id' => $run->telegram_group_id,
                ],
                reason: 'Scheduled weekly leaderboard publication',
            );

            $this->info("Enqueued weekly leaderboard for run: {$run->run_code}");
        }

        return self::SUCCESS;
    }
}
