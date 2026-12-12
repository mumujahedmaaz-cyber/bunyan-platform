<?php

declare(strict_types=1);

namespace App\Services\Programs;

use App\Models\Application;
use App\Services\Security\AccessTokenService;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class WorkshopAttendanceService
{
    private const ALLOWED_EVIDENCE_SOURCES = [
        'live_check_in_code',
        'platform_duration_log',
        'manual_moderator_verify',
    ];

    public function __construct(
        private AccessTokenService $tokenService,
        private AuditLoggerService $auditLogger,
    ) {}

    /**
     * Record opening of the workshop meeting link via access token.
     * Crucially does NOT confirm attendance.
     *
     * @return array{application: Application, redirect_url: ?string}
     */
    public function openMeetingLink(string $plainToken): array
    {
        return DB::transaction(function () use ($plainToken): array {
            $token = $this->tokenService->consumeToken($plainToken, 'workshop_meeting_entry');

            if (! $token->application_id) {
                throw new RuntimeException('Token is not associated with an application.');
            }

            /** @var Application $app */
            $app = Application::with('programRun')
                ->where('id', $token->application_id)
                ->lockForUpdate()
                ->firstOrFail();

            $app->meeting_link_opened_at = $app->meeting_link_opened_at ?? now();
            $app->meeting_link_open_count++;
            $app->save();

            return [
                'application' => $app->refresh(),
                'redirect_url' => $app->programRun?->live_meeting_url,
            ];
        });
    }

    /**
     * Confirm attendance for an application using valid evidence.
     */
    public function confirmAttendance(
        Application $app,
        string $evidenceSource,
        ?int $confirmedByUserId = null,
    ): Application {
        if (! in_array($evidenceSource, self::ALLOWED_EVIDENCE_SOURCES, true)) {
            throw new InvalidArgumentException("Invalid attendance evidence source: {$evidenceSource}");
        }

        return DB::transaction(function () use ($app, $evidenceSource, $confirmedByUserId): Application {
            /** @var Application $lockedApp */
            $lockedApp = Application::where('id', $app->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'attendance_status' => $lockedApp->attendance_status,
                'attendance_evidence_source' => $lockedApp->attendance_evidence_source,
                'attendance_confirmed_by' => $lockedApp->attendance_confirmed_by,
                'attendance_confirmed_at' => $lockedApp->attendance_confirmed_at?->toISOString(),
            ];

            $lockedApp->attendance_status = 'confirmed_present';
            $lockedApp->attendance_evidence_source = $evidenceSource;
            $lockedApp->attendance_confirmed_by = $confirmedByUserId;
            $lockedApp->attendance_confirmed_at = now();
            $lockedApp->save();

            $newValues = [
                'attendance_status' => 'confirmed_present',
                'attendance_evidence_source' => $evidenceSource,
                'attendance_confirmed_by' => $confirmedByUserId,
                'attendance_confirmed_at' => $lockedApp->attendance_confirmed_at?->toISOString(),
            ];

            $this->auditLogger->log(
                actorType: $confirmedByUserId !== null ? 'user' : 'system_automation',
                actorId: $confirmedByUserId,
                action: 'attendance.confirmed',
                targetType: 'application',
                targetId: $lockedApp->id,
                oldValues: $oldValues,
                newValues: $newValues,
            );

            return $lockedApp->refresh();
        });
    }
}
