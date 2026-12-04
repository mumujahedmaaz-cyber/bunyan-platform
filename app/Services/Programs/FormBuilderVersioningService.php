<?php

declare(strict_types=1);

namespace App\Services\Programs;

use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Services\Security\AuditLoggerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FormBuilderVersioningService
{
    private const ALLOWED_TYPES = [
        'short_text',
        'long_text',
        'url',
        'number',
        'single_select',
        'multi_select',
        'rating_1_5',
    ];

    public function __construct(
        private AuditLoggerService $auditLogger,
    ) {}

    /**
     * Validate question definitions and publish a new immutable form version for a program run.
     *
     * @param  array<int, array<string, mixed>>  $questions
     *
     * @throws InvalidArgumentException
     */
    public function publishNewVersion(ProgramRun $run, array $questions, int $actorUserId): ProgramFormVersion
    {
        if (empty($questions)) {
            throw new InvalidArgumentException('Form must contain at least one question definition.');
        }

        $normalizedQuestions = [];
        $seenUids = [];

        foreach ($questions as $index => $q) {
            $uid = (string) ($q['question_uid'] ?? '');
            if (! preg_match('/^[a-z0-9_]{3,64}$/', $uid)) {
                throw new InvalidArgumentException("Question #{$index} has invalid question_uid: '{$uid}'. Must match /^[a-z0-9_]{3,64}$/.");
            }

            if (isset($seenUids[$uid])) {
                throw new InvalidArgumentException("Duplicate question_uid: '{$uid}' in form questions.");
            }
            $seenUids[$uid] = true;

            $label = trim((string) ($q['label_ar'] ?? ($q['label'] ?? '')));
            if ($label === '' || mb_strlen($label) > 300) {
                throw new InvalidArgumentException("Question '{$uid}' must have a valid Arabic label (max 300 characters).");
            }

            $type = (string) ($q['type'] ?? '');
            if (! in_array($type, self::ALLOWED_TYPES, true)) {
                throw new InvalidArgumentException("Question '{$uid}' has unsupported type: '{$type}'.");
            }

            $required = (bool) ($q['required'] ?? false);
            $helpText = ! empty($q['help_text']) ? (string) $q['help_text'] : null;

            $options = null;
            if (in_array($type, ['single_select', 'multi_select'], true)) {
                $rawOptions = $q['options'] ?? [];
                if (! is_array($rawOptions) || empty($rawOptions)) {
                    throw new InvalidArgumentException("Question '{$uid}' of type '{$type}' requires a non-empty array of options.");
                }
                $options = array_values(array_map('strval', $rawOptions));
            }

            $questionDef = [
                'question_uid' => $uid,
                'label_ar' => $label,
                'label' => $label,
                'type' => $type,
                'required' => $required,
            ];

            if ($helpText !== null) {
                $questionDef['help_text'] = $helpText;
            }

            if ($options !== null) {
                $questionDef['options'] = $options;
            }

            $normalizedQuestions[] = $questionDef;
        }

        return DB::transaction(function () use ($run, $normalizedQuestions, $actorUserId): ProgramFormVersion {
            /** @var ProgramRun $lockedRun */
            $lockedRun = ProgramRun::where('id', $run->id)->lockForUpdate()->firstOrFail();

            $nextVersion = ((int) ProgramFormVersion::where('program_run_id', $lockedRun->id)->max('version_number')) + 1;

            $formVersion = ProgramFormVersion::create([
                'program_run_id' => $lockedRun->id,
                'version_number' => $nextVersion,
                'schema_snapshot_json' => ['questions' => $normalizedQuestions],
                'created_by' => $actorUserId,
            ]);

            $lockedRun->update(['active_form_version_id' => $formVersion->id]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: $actorUserId,
                action: 'program_run.form_version_published',
                targetType: 'program_run',
                targetId: $lockedRun->id,
                newValues: [
                    'version_number' => $nextVersion,
                    'form_version_id' => $formVersion->id,
                    'question_count' => count($normalizedQuestions),
                ],
            );

            return $formVersion;
        });
    }

    /**
     * Clone active form schema from a source program run into a target program run.
     */
    public function cloneFormFromRun(ProgramRun $targetRun, ProgramRun $sourceRun, int $actorUserId): ProgramFormVersion
    {
        $sourceRun->loadMissing('activeFormVersion');

        if (! $sourceRun->active_form_version_id || ! $sourceRun->activeFormVersion) {
            throw new InvalidArgumentException('Source program run does not have an active form version to clone.');
        }

        $questions = $sourceRun->activeFormVersion->schema_snapshot_json['questions'] ?? [];

        $formVersion = $this->publishNewVersion($targetRun, $questions, $actorUserId);

        $this->auditLogger->log(
            actorType: 'user',
            actorId: $actorUserId,
            action: 'program_run.form_version_cloned',
            targetType: 'program_run',
            targetId: $targetRun->id,
            newValues: [
                'source_run_id' => $sourceRun->id,
                'cloned_form_version_id' => $formVersion->id,
            ],
        );

        return $formVersion;
    }
}
