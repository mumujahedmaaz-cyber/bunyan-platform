<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Models\KnowledgeBaseItem;
use Illuminate\Support\Collection;

class KnowledgeBaseService
{
    /**
     * Capture a knowledge draft from Telegram by a mentor or documentation lead.
     */
    public function captureDraftFromTelegram(
        int $documentedByUserId,
        string $questionOrTitle,
        string $answerMarkdown,
        ?int $programId = null,
        ?int $programRunId = null,
        ?string $sourceUrl = null
    ): KnowledgeBaseItem {
        return KnowledgeBaseItem::create([
            'program_id' => $programId,
            'program_run_id' => $programRunId,
            'category' => 'technical_qa',
            'question_or_title' => $questionOrTitle,
            'answer_markdown' => $answerMarkdown,
            'source_reference_url' => $sourceUrl,
            'visibility_scope' => 'internal_staff_only',
            'status' => 'draft_from_telegram',
            'version_number' => 1,
            'owner_user_id' => $documentedByUserId,
            'documented_by' => $documentedByUserId,
        ]);
    }

    /**
     * Approve and publish a knowledge item to bot and web scopes.
     */
    public function approveAndPublish(
        KnowledgeBaseItem $item,
        int $approverUserId,
        string $visibilityScope = 'public_bot_and_web'
    ): KnowledgeBaseItem {
        $item->update([
            'status' => 'approved_published',
            'visibility_scope' => $visibilityScope,
            'approved_by' => $approverUserId,
            'last_reviewed_at' => now(),
        ]);

        return $item->fresh();
    }

    /**
     * Search approved published knowledge items matching query and user visibility scope.
     *
     * @return Collection<int, KnowledgeBaseItem>
     */
    public function searchPublished(
        string $query,
        bool $includeEnrolledScope = false,
        ?int $programId = null
    ): Collection {
        $allowedScopes = $includeEnrolledScope
            ? ['public_bot_and_web', 'enrolled_students_only']
            : ['public_bot_and_web'];

        $q = KnowledgeBaseItem::query()
            ->where('status', 'approved_published')
            ->whereIn('visibility_scope', $allowedScopes);

        if ($programId !== null) {
            $q->where(function ($sub) use ($programId): void {
                $sub->whereNull('program_id')
                    ->orWhere('program_id', $programId);
            });
        }

        $cleanQuery = trim($query);
        if ($cleanQuery !== '') {
            $q->where(function ($sub) use ($cleanQuery): void {
                $sub->where('question_or_title', 'like', "%{$cleanQuery}%")
                    ->orWhere('answer_markdown', 'like', "%{$cleanQuery}%");
            });
        }

        return $q->orderBy('id', 'desc')->get();
    }
}
