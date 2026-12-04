<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Models\KnowledgeBaseItem;
use App\Models\Program;
use App\Models\ProgramRun;
use Illuminate\Database\Eloquent\Builder;

class SaddadPublicKnowledge
{
    public const UNKNOWN = 'لا تتوفر لديّ معلومات رسمية كافية للإجابة بدقة. راجع صفحة البرنامج أو تواصل مع فريق بُنيان عبر الموقع.';

    public function about(): string
    {
        return 'بُنيان مجتمع يتعلّم ويَبني. طوّر مهاراتك التقنية بالتطبيق عبر معسكرات متعمقة وورش عملية تجمعك بخبراء ومتعلمين. اكتشف البرامج وشروط كل دفعة من الموقع الرسمي: '.route('public.home');
    }

    public function programs(): string
    {
        $runs = ProgramRun::query()->select(['id', 'program_id', 'run_code', 'cohort_title', 'status', 'registration_starts_at', 'registration_ends_at'])
            ->with('program:id,slug,title,short_description')->where('status', '!=', 'draft')
            ->whereHas('program', fn (Builder $query) => $query->where('is_published_on_catalog', true))
            ->orderByDesc('id')->limit(8)->get();
        $parts = ['البرامج والورش المنشورة — حالة التسجيل الآن:'];
        foreach ($runs as $run) {
            $state = $run->registrationIsOpen() ? 'التسجيل مفتوح' : 'التسجيل مغلق حالياً';
            $dates = '';
            foreach (['registration_starts_at' => 'بداية التسجيل', 'registration_ends_at' => 'نهاية التسجيل'] as $field => $label) {
                if ($run->{$field} !== null) {
                    $dates .= "\n{$label}: ".$run->{$field}->timezone('Asia/Riyadh')->format('Y-m-d H:i').' (توقيت الرياض)';
                }
            }
            $part = $run->program->title.' — '.$run->cohort_title."\n".$state.$dates."\n".
                mb_substr(strip_tags($run->program->short_description), 0, 160)."\n".
                route('public.runs.show', ['programSlug' => $run->program->slug, 'runCode' => $run->run_code]);
            if (mb_strlen(implode("\n\n", $parts).$part) > 3400) {
                break;
            }
            $parts[] = $part;
        }

        return count($parts) === 1 ? 'لا توجد برامج أو ورش منشورة حالياً. تابع موقع بُنيان: '.route('public.home')
            : implode("\n\n", $parts)."\n\nشروط القبول ومخرجات التعلّم والشهادات حسب التفاصيل المنشورة في صفحة كل برنامج؛ ما لم يُذكر رسمياً لا أستطيع تأكيده. هذه قائمة مختصرة من أحدث الدفعات؛ جميع البرامج: ".route('public.home');
    }

    public function isLiveQuestion(string $question): bool
    {
        return (bool) preg_match('/تسجيل|التقديم|مفتوح|مغلق|موعد|مواعيد|متاح|شروط|متطلبات|شهاد|متى|يبدأ|تبدأ|ينتهي|آخر موعد|رسوم|تكلف|قبول|certificate|deadline|registration|requirements|when|fees/iu', $question);
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']));

        return trim(preg_replace('/[^\p{L}\p{N}\s]+|[\x{064B}-\x{065F}\x{0640}]/u', ' ', $text) ?? '');
    }

    /** @return list<array{id: int, title: string, text: string, url: string}> */
    public function retrieve(string $question): array
    {
        $stop = ['بنيان', 'سداد', 'كيف', 'ماذا', 'ماهي', 'اريد', 'يمكن', 'التي', 'الذي', 'علي', 'هذا', 'هذه', 'عند', 'about', 'what', 'does', 'with', 'اشرح', 'ممكن'];
        $tokens = array_slice(array_values(array_filter(array_unique(preg_split('/\s+/u', self::normalize($question)) ?: []),
            fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, $stop, true))), 0, 6);
        if ($tokens === []) {
            return [];
        }
        $items = KnowledgeBaseItem::query()->where('status', 'approved_published')->whereNotNull('approved_by')
            ->where('visibility_scope', 'public_bot_and_web')
            ->where('last_reviewed_at', '>=', now()->subDays(180))
            ->where(fn (Builder $query) => $query->whereNull('program_id')->orWhereHas('program', fn (Builder $p) => $p->where('is_published_on_catalog', true)))
            ->where(fn (Builder $query) => $query->whereNull('program_run_id')->orWhereHas('programRun', fn (Builder $r) => $r->where('status', '!=', 'draft')))
            ->select(['id', 'question_or_title', 'source_reference_url'])->selectRaw('SUBSTR(answer_markdown, 1, 6000) AS answer_markdown')
            ->latest('id')->limit(100)->get();
        $matches = [];
        foreach ($items as $item) {
            $text = trim(strip_tags($item->answer_markdown));
            $text = $this->bestExcerpt($text, $tokens);
            $score = 0;
            foreach ($tokens as $token) {
                $score += str_contains(self::normalize($item->question_or_title), $token) ? 3 : 0;
                $score += str_contains(self::normalize($text), $token) ? 1 : 0;
            }
            if ($score === 0 || $text === '') {
                continue;
            }
            $matches[] = ['id' => $item->id, 'title' => $item->question_or_title, 'text' => mb_substr($text, 0, 600),
                'url' => $item->source_reference_url ?? route('public.home'), 'score' => $score];
        }
        $programs = Program::where('is_published_on_catalog', true)->select(['id', 'slug', 'title', 'short_description'])
            ->selectRaw('SUBSTR(full_content, 1, 6000) AS full_content')->latest('id')->limit(30)->get();
        foreach ($programs as $program) {
            $text = $this->bestExcerpt(strip_tags($program->short_description."\n".$program->full_content), $tokens);
            $score = 0;
            foreach ($tokens as $token) {
                $score += str_contains(self::normalize($program->title), $token) ? 3 : 0;
                $score += str_contains(self::normalize($text), $token) ? 1 : 0;
            }
            if ($score > 0) {
                $matches[] = ['id' => -$program->id, 'title' => $program->title, 'text' => $text, 'url' => route('public.home').'#programs', 'score' => $score];
            }
        }
        usort($matches, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_map(function (array $match): array {
            unset($match['score']);

            return $match;
        }, array_slice($matches, 0, 3));
    }

    /** @param list<string> $tokens */
    private function bestExcerpt(string $text, array $tokens): string
    {
        $best = '';
        $bestScore = -1;
        foreach (mb_str_split($text, 600) as $chunk) {
            $score = 0;
            foreach ($tokens as $token) {
                $score += substr_count(self::normalize($chunk), $token);
            }
            if ($score > $bestScore) {
                $best = $chunk;
                $bestScore = $score;
            }
        }

        return trim($best);
    }
}
