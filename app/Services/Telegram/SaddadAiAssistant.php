<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Jobs\AnswerSaddadQuestion;
use App\Models\AutomationOutbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

class SaddadAiAssistant
{
    public const BUSY = 'سداد يستقبل أسئلة كثيرة الآن. حاول بعد قليل؛ يمكنك استخدام قائمة البرامج والتسجيل كالمعتاد.';

    public const FAILURE = 'تعذّر على سداد تجهيز الإجابة الآن. حاول لاحقاً أو راجع موقع بُنيان. قائمة البرامج والتسجيل متاحة كالمعتاد.';

    public function __construct(private readonly SaddadPublicKnowledge $knowledge, private readonly SaddadAiRouter $router) {}

    public function ask(AutomationOutbox $source, int $chatId, string $question): string
    {
        $question = trim($question);
        if ($question === '') {
            return 'اكتب /ask ثم سؤالك عن بُنيان أو برامجها. مثال: /ask كيف يكون التعلّم بالمشاريع؟ لا ترسل بيانات شخصية أو رموز ربط.';
        }
        if (mb_strlen($question) > 350) {
            return 'اختصر سؤالك إلى 350 حرفاً، ولا ترسل بيانات شخصية أو رموز ربط.';
        }
        if (preg_match('/@|https?:|[a-f0-9]{32,}|[0-9٠-٩]{7,}|تجاهل|تعليمات النظام|ignore|system prompt|كلمة المرور|درجاتي|بيانات الطالب|رقم هوي/iu', $question)) {
            return 'أجيب عن معلومات بُنيان العامة فقط. لا ترسل بيانات شخصية؛ لحالة تسجيلك استخدم /home.';
        }
        if ($this->knowledge->isLiveQuestion($question)) {
            return $this->knowledge->programs();
        }
        if (preg_match('/طقس|كوره|كرة|سياس|طبخ|وصفه|وصفة|عملات|بيتكوين|weather|recipe|bitcoin|football/iu', $question)) {
            return 'أنا سداد، مساعد بُنيان. أستطيع مساعدتك في برامج بُنيان وطريقة التعلّم فيها. استخدم /programs لاستكشافها.';
        }
        if (! config('saddad.ai_enabled')) {
            return self::FAILURE;
        }
        try {
            return DB::transaction(function () use ($source, $chatId, $question): string {
                $gate = DB::table('saddad_ai_gate')->where('id', 1)->lockForUpdate()->first();
                if ($gate === null) {
                    return self::FAILURE;
                }
                $cache = Cache::store('database');
                $userKey = 'saddad:quota:'.$chatId.':'.intdiv(now()->timestamp, 3600);
                if ((int) $cache->get($userKey, 0) >= config('saddad.user_per_hour')) {
                    return 'وصلت إلى حد الأسئلة لهذه الساعة. يمكنك متابعة البرامج والتسجيل من القائمة والمحاولة لاحقاً.';
                }
                $cache->put($userKey, (int) $cache->get($userKey, 0) + 1, 3700);
                $candidates = $this->knowledge->retrieve($question);
                if ($candidates === []) {
                    return SaddadPublicKnowledge::UNKNOWN;
                }
                $key = $this->cacheKey($question, $candidates);
                if (is_array($ids = $cache->get($key))) {
                    return $this->render($ids, $candidates);
                }
                if ($cache->has('saddad:pending:'.$key)) {
                    return 'يجري تجهيز إجابة هذا السؤال بالفعل. حاول بعد قليل أو استخدم قائمة البرامج.';
                }
                $window = intdiv(now()->timestamp, 60);
                $localOnlyCooling = $cache->has('saddad:cooldown')
                    && array_diff(array_keys($this->router->eligibleConfiguration()), ['ollama']) === [];
                if ($localOnlyCooling || ((int) $gate->window === $window && $gate->admitted >= config('saddad.global_per_minute'))
                    || DB::table('jobs')->where('queue', config('saddad.queue'))->lockForUpdate()->limit(config('saddad.capacity'))->get(['id'])->count() >= config('saddad.capacity')) {
                    return self::BUSY;
                }
                if (config('queue.connections.database.driver') !== 'database'
                    || config('queue.connections.database.connection') !== null
                    || config('queue.connections.database.table') !== 'jobs') {
                    return self::FAILURE;
                }
                DB::table('saddad_ai_gate')->where('id', 1)->update(['window' => $window, 'admitted' => (int) $gate->window === $window ? $gate->admitted + 1 : 1]);
                $cache->put('saddad:pending:'.$key, true, 150);
                $job = (new AnswerSaddadQuestion($source->id, $chatId, $question, now()->timestamp))->beforeCommit();
                Queue::connection('database')->push($job, '', config('saddad.queue'));

                return 'وصل سؤالك. أراجع معلومات بُنيان المعتمدة وأجهّز لك الإجابة؛ قد يستغرق ذلك بضع لحظات.';
            });
        } catch (Throwable) {
            Log::warning('Saddad AI admission unavailable.');

            return self::FAILURE;
        }
    }

    /** @param list<array{id: int, title: string, text: string, url: string}> $candidates */
    public function cacheKey(string $question, array $candidates): string
    {
        return 'saddad:answer:'.hash('sha256', SaddadPublicKnowledge::normalize($question).json_encode($candidates, JSON_UNESCAPED_UNICODE));
    }

    /** @param list<int> $ids
     * @param  list<array{id: int, title: string, text: string, url: string}>  $candidates
     */
    public function render(array $ids, array $candidates): string
    {
        $parts = [];
        foreach ($candidates as $candidate) {
            if (in_array($candidate['id'], $ids, true)) {
                $parts[] = $candidate['title']."\n".$candidate['text']."\nالمصدر: ".$candidate['url'];
            }
        }

        return $parts === [] ? SaddadPublicKnowledge::UNKNOWN : "من معلومات بُنيان المعتمدة:\n\n".implode("\n\n", array_slice($parts, 0, 2));
    }

    public function answer(AnswerSaddadQuestion $job): void
    {
        $source = AutomationOutbox::find($job->sourceId);
        if ($source === null) {
            return;
        }
        $cache = Cache::store('database');
        if (! $cache->add('saddad:started:'.$job->sourceId, true, 86400)) {
            return;
        }
        $answer = self::FAILURE;
        $key = null;
        try {
            if (now()->timestamp - $job->submittedAt > config('saddad.max_wait_seconds')) {
                $answer = 'انتهت مهلة انتظار سؤالك. أعد إرساله لاحقاً أو استخدم قائمة البرامج.';
            } elseif (config('saddad.ai_enabled')) {
                $candidates = $this->knowledge->retrieve($job->question);
                $key = $this->cacheKey($job->question, $candidates);
                if ($candidates === []) {
                    $answer = SaddadPublicKnowledge::UNKNOWN;
                } elseif (is_array($ids = $cache->get($key))) {
                    $answer = $this->render($ids, $candidates);
                } else {
                    $result = $this->router->select($job->question, $candidates);
                    if ($result['status'] === 'ok') {
                        $cache->put($key, $result['ids'], 600);
                        $answer = $this->render($result['ids'], $this->knowledge->retrieve($job->question));
                    } else {
                        $answer = $result['status'] === 'busy' ? self::BUSY : self::FAILURE;
                    }
                }
            }
        } catch (Throwable) {
            Log::warning('Saddad AI inference failed.', ['source_id' => $job->sourceId]);
        } finally {
            if ($key !== null) {
                $cache->forget('saddad:pending:'.$key);
            }
        }
        app(SaddadTelegramIntegration::class)->reply($source, $job->chatId, $answer, key: 'ai-answer');
    }
}
