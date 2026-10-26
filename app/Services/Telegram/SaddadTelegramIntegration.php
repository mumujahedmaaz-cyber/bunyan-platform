<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Exceptions\InvalidAccessTokenException;
use App\Exceptions\TelegramApiException;
use App\Models\Application;
use App\Models\AutomationOutbox;
use App\Models\ProgramRun;
use App\Models\Student;
use App\Services\Automation\TransactionalOutboxService;

class SaddadTelegramIntegration
{
    public const UPDATE = 'telegram_bot_update';

    public const CALL = 'telegram_bot_call';

    public const INVITE = 'generate_single_use_group_invite';

    public const EVENT_TYPES = [self::UPDATE, self::CALL, self::INVITE];

    public function __construct(
        private readonly SaddadTelegramBotService $bot,
        private readonly TransactionalOutboxService $outbox,
    ) {}

    /** @return array<string, mixed>|null */
    public function normalizeUpdate(#[\SensitiveParameter] array $update): ?array
    {
        $updateId = $update['update_id'] ?? null;
        if (! is_int($updateId) || $updateId < 0) {
            return null;
        }
        $kind = isset($update['chat_join_request']) ? 'chat_join_request' : (isset($update['callback_query']) ? 'callback_query' : 'message');
        $value = $update[$kind] ?? null;
        if (! is_array($value)) {
            return null;
        }
        $sender = $value['from'] ?? [];
        $userId = $sender['id'] ?? null;
        if (! is_int($userId) || $userId <= 0 || $userId > 4503599627370495 || ($sender['is_bot'] ?? null) !== false) {
            return null;
        }
        $chat = $kind === 'callback_query' ? ($value['message']['chat'] ?? []) : ($value['chat'] ?? []);
        if ($kind === 'chat_join_request') {
            if (! in_array($chat['type'] ?? null, ['group', 'supergroup'], true) || ! is_int($chat['id'] ?? null) || $chat['id'] >= 0) {
                return null;
            }
            $link = $value['invite_link']['invite_link'] ?? null;

            return is_string($link) && strlen($link) <= 512 ? [
                'update_id' => $updateId, 'kind' => $kind, 'user_id' => $userId,
                'group_id' => $chat['id'], 'invite_link' => $link,
                'invite_name' => is_string($value['invite_link']['name'] ?? null) ? mb_substr($value['invite_link']['name'], 0, 32) : '',
            ] : null;
        }
        if (($chat['type'] ?? null) !== 'private' || ($chat['id'] ?? null) !== $userId) {
            return null;
        }
        $text = $kind === 'callback_query' ? ($value['data'] ?? '') : ($value['text'] ?? '');
        if (! is_string($text) || mb_strlen($text) > 4096) {
            return null;
        }
        $callbackId = $value['id'] ?? null;
        if ($kind === 'callback_query' && (! is_string($callbackId) || strlen($callbackId) > 256)) {
            return null;
        }
        $username = $sender['username'] ?? null;

        return [
            'update_id' => $updateId, 'kind' => $kind, 'user_id' => $userId,
            'text' => trim($text), 'callback_id' => $kind === 'callback_query' ? $callbackId : null,
            'username' => is_string($username) && preg_match('/\A[A-Za-z0-9_]{1,32}\z/', $username) ? $username : null,
        ];
    }

    public static function eventId(string $identity): string
    {
        $botId = explode(':', (string) config('services.telegram.bot_token'))[0];
        $hash = substr(hash('sha256', 'bunyan:telegram:'.$botId.':'.$identity), 0, 32);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'.substr($hash, 16, 4).'-'.substr($hash, 20);
    }

    /** @param array<string, mixed> $update */
    public function receive(#[\SensitiveParameter] array $update): AutomationOutbox
    {
        return AutomationOutbox::firstOrCreate(['event_id' => self::eventId('update:'.$update['update_id'])], [
            'event_type' => self::UPDATE, 'aggregate_type' => 'telegram_update', 'aggregate_id' => $update['update_id'],
            'payload_json' => $update, 'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'max_attempts' => 5,
        ]);
    }

    public function handleUpdate(AutomationOutbox $event): void
    {
        $update = $event->payload_json;
        $userId = $update['user_id'];
        if ($update['kind'] === 'chat_join_request') {
            $this->handleJoinRequest($event, $update);

            return;
        }
        if ($update['kind'] === 'callback_query') {
            $this->queueCall($event, 'callback-answer', 'answerCallbackQuery', ['callback_query_id' => $update['callback_id']]);
            $command = match ($update['text']) {
                'saddad:home' => '/home', 'saddad:help' => '/help', 'saddad:invite' => '/invite',
                'saddad:about' => '/about', 'saddad:programs' => '/programs', 'saddad:ask' => '/ask', default => '/unknown',
            };
        } else {
            $command = $update['text'];
        }
        if (preg_match('/\A\/([a-zA-Z]+)(?:@([A-Za-z0-9_]+))?(?:\s+(.*))?\z/s', $command, $matches)) {
            $mention = $matches[2] ?? '';
            if ($mention !== '' && strcasecmp($mention, (string) config('services.telegram.bot_username')) !== 0) {
                return;
            }
            $verb = strtolower($matches[1]);
            $argument = trim($matches[3] ?? '');
        } else {
            $verb = 'unknown';
            $argument = '';
            if (config('saddad.ai_enabled') && ! str_starts_with($command, '/')) {
                $verb = 'ask';
                $argument = $command;
            }
        }
        if ($verb === 'start' && $argument !== '') {
            if (! preg_match('/\A[a-f0-9]{64}\z/', $argument)) {
                $this->reply($event, $userId, 'رمز الربط غير صالح. استخدم رابط القبول المرسل إلى بريدك الإلكتروني.');

                return;
            }
            try {
                $this->bot->linkStudentOnboarding($argument, $userId, $update['username']);
            } catch (InvalidAccessTokenException $exception) {
                $message = match ($exception->reasonCode) {
                    'expired' => 'انتهت صلاحية رمز الربط. تواصل مع إدارة بُنيان للحصول على رابط جديد.',
                    'exhausted' => 'استُخدم رمز الربط من قبل. استخدم /home إذا كان حسابك مربوطاً، أو تواصل مع الإدارة.',
                    'identity_already_linked' => 'الحساب مربوط بهوية تيليجرام أخرى. تواصل مع الإدارة لاستخدام إجراء إعادة الربط الآمن.',
                    'not_eligible' => 'لا يمكن إتمام الربط لهذا الطلب حالياً. راجع حالة القبول مع الإدارة.',
                    default => 'رمز الربط غير صالح أو أُلغي. استخدم رابط القبول المرسل إلى بريدك الإلكتروني.',
                };
                $this->reply($event, $userId, $message);

                return;
            }
            $this->home($event, $userId, 'تم ربط حسابك ببُنيان بنجاح.');

            return;
        }
        match ($verb) {
            'start' => $this->home($event, $userId, 'مرحباً بك في سداد، مساعدك في بُنيان.'),
            'home' => $this->home($event, $userId),
            'help' => $this->reply($event, $userId, "أوامر سداد:\n/about — عن بُنيان\n/programs — البرامج والورش ومواعيد التسجيل\n/ask ثم سؤالك — اسأل سداد عن بُنيان\n/start — الترحيب وربط الحساب عبر رابط القبول\n/home — حالة التسجيل والبرنامج\n/invite — طلب دعوة مجموعتك المصرح بها\n/help — المساعدة\nلا ترسل بيانات شخصية إلى المساعد ولا تشارك رمز الربط مع أي شخص."),
            'invite' => $this->requestInvites($event, $userId),
            'about' => $this->reply($event, $userId, app(SaddadPublicKnowledge::class)->about()),
            'programs' => $this->reply($event, $userId, app(SaddadPublicKnowledge::class)->programs()),
            'ask' => $this->reply($event, $userId, app(SaddadAiAssistant::class)->ask($event, $userId, $argument)),
            default => $this->reply($event, $userId, 'لم أتعرف على هذا الأمر. استخدم /help لعرض الأوامر أو /home للعودة إلى القائمة.'),
        };
    }

    private function home(AutomationOutbox $event, int $userId, string $introduction = ''): void
    {
        $student = Student::where('telegram_chat_id', $userId)->where('is_bot_blocked', false)->first();
        if ($student === null) {
            $this->reply($event, $userId, $introduction."\nمرحباً بك في بُنيان. استكشف البرامج والورش وشروط التسجيل من القائمة، أو اسأل سداد عن بُنيان.\nللطالب المقبول: حسابك غير مربوط بعد؛ افتح رابط الربط في رسالة القبول.");

            return;
        }
        $payload = $this->bot->buildHomePayloadForChatId($userId);
        $dashboard = $payload['student_dashboard'] ?? null;
        $text = trim($introduction."\nمرحباً ".$student->full_name.".\nحسابك مربوط ببُنيان.");
        if (is_array($dashboard)) {
            $status = match ($dashboard['academic_status']) {
                'active' => 'نشط', 'graduated' => 'متخرج', 'eliminated' => 'مستبعد', 'withdrawn' => 'منسحب', default => 'قيد المراجعة',
            };
            $text .= "\nالبرنامج: {$dashboard['program_title']}\nالدفعة: {$dashboard['cohort_title']}\nحالة التسجيل: {$status}\nالمرحلة: {$dashboard['stage_number']} — {$dashboard['stage_title']}\nالنقاط: {$dashboard['cached_total_points']}";
        } else {
            $application = $student->applications()->with('programRun.program')->latest('id')->first();
            if ($application !== null) {
                $status = match ($application->status) {
                    'accepted' => 'مقبول', 'waitlisted' => 'قائمة الانتظار', 'rejected' => 'معتذر له', 'withdrawn' => 'منسحب', default => 'قيد المراجعة',
                };
                $text .= "\nالبرنامج: {$application->programRun?->program?->title}\nالدفعة: {$application->programRun?->cohort_title}\nحالة الطلب: {$status}";
            }
            $text .= "\nلا يوجد التحاق نشط بمعسكر حالياً.";
        }
        $this->reply($event, $userId, $text, $student->id);
    }

    private function requestInvites(AutomationOutbox $event, int $userId): void
    {
        $student = Student::where('telegram_chat_id', $userId)->where('is_bot_blocked', false)->first();
        if ($student === null) {
            $this->home($event, $userId);

            return;
        }
        $applications = $student->applications()->with(['programRun', 'enrollment'])->where('status', 'accepted')->latest('id')->get();
        $queued = false;
        foreach ($applications as $application) {
            if ($this->bot->isOnboardingEligible($application) && $application->programRun->telegram_group_id !== null) {
                $this->outbox->enqueueEvent(self::INVITE, 'application', $application->id, [
                    'telegram_chat_id' => $userId, 'student_id' => $student->id,
                    'telegram_group_id' => $application->programRun->telegram_group_id,
                ]);
                $queued = true;
            }
        }
        $this->reply($event, $userId, $queued ? 'جارٍ تجهيز دعوة مجموعتك. ستصلك هنا عند جاهزيتها.' : 'لا توجد مجموعة متاحة لحالة تسجيلك الحالية. تواصل مع إدارة البرنامج.', $student->id);
    }

    public function prepareInvite(AutomationOutbox $event): void
    {
        $payload = $event->payload_json;
        $userId = (int) ($payload['telegram_chat_id'] ?? 0);
        $application = Application::with(['programRun', 'student', 'enrollment'])->find($event->aggregate_id);
        if ($application === null || $application->student?->telegram_chat_id !== $userId || $application->student?->is_bot_blocked
            || ! $this->bot->isOnboardingEligible($application)) {
            return;
        }
        $groupId = $application->programRun->telegram_group_id;
        if ($groupId === null || $groupId >= 0) {
            $this->reply($event, $userId, 'تم ربط حسابك. دعوة المجموعة غير متاحة بعد؛ تواصل مع إدارة البرنامج.', $application->student_id);

            return;
        }
        $this->queueCall($event, 'create-invite', 'createChatInviteLink', [
            'chat_id' => $groupId, 'name' => 'bunyan-'.$event->id,
            'expire_date' => now()->addDay()->timestamp, 'creates_join_request' => true,
        ], ['application_id' => $application->id, 'student_id' => $application->student_id, 'user_id' => $userId, 'group_id' => $groupId]);
    }

    private function handleJoinRequest(AutomationOutbox $event, array $update): void
    {
        if (! ProgramRun::where('telegram_group_id', $update['group_id'])->exists()) {
            return;
        }
        if (! preg_match('/\Abunyan-([0-9]{1,19})\z/', $update['invite_name'], $matches)) {
            return;
        }
        $source = AutomationOutbox::whereKey($matches[1])->where('event_type', self::INVITE)->first();
        $invite = $source !== null ? AutomationOutbox::where('event_id', self::eventId($source->event_id.':create-invite'))
            ->where('event_type', self::CALL)->where('status', 'completed')->first() : null;
        $payload = $invite?->payload_json ?? [];
        if (($payload['method'] ?? null) !== 'createChatInviteLink'
            || ($payload['parameters']['chat_id'] ?? null) !== $update['group_id']
            || ! isset($payload['invite_link']) || ! hash_equals($payload['invite_link'], $update['invite_link'])) {
            return;
        }
        $application = $this->bot->authorizedGroupApplication($update['user_id'], $update['group_id']);
        $allowed = $application !== null && $invite->aggregate_id === $application->id
            && ($payload['authorization']['user_id'] ?? null) === $update['user_id']
            && ($payload['parameters']['expire_date'] ?? 0) > now()->timestamp;
        $method = $allowed ? 'approveChatJoinRequest' : 'declineChatJoinRequest';
        $this->queueCall($event, 'join-decision', $method, ['chat_id' => $update['group_id'], 'user_id' => $update['user_id']], $allowed ? [
            'application_id' => $application->id, 'student_id' => $application->student_id,
            'user_id' => $update['user_id'], 'group_id' => $update['group_id'], 'invite_link' => $update['invite_link'],
        ] : []);
    }

    /** @return array<string, mixed> */
    public function callPayload(AutomationOutbox $event): array
    {
        $payload = $event->payload_json;
        $authorization = $payload['authorization'] ?? [];
        if (isset($authorization['student_id'])) {
            $student = Student::whereKey($authorization['student_id'])->where('telegram_chat_id', $authorization['user_id'])->where('is_bot_blocked', false)->first();
            if ($student === null) {
                return [];
            }
        }
        if (isset($authorization['application_id'])) {
            $application = $this->bot->authorizedGroupApplication($authorization['user_id'], $authorization['group_id']);
            if ($application?->id !== $authorization['application_id']) {
                return [];
            }
        }

        return $payload;
    }

    public function recordResult(AutomationOutbox $event, array|bool $result): void
    {
        $payload = $event->payload_json;
        $authorization = $payload['authorization'] ?? [];
        if ($payload['method'] === 'sendMessage' && (! is_array($result) || ! is_int($result['message_id'] ?? null))) {
            throw new TelegramApiException(ambiguous: true);
        }
        if ($payload['method'] === 'createChatInviteLink') {
            $url = is_array($result) ? ($result['invite_link'] ?? null) : null;
            if (! is_string($url) || ! preg_match('~\Ahttps://t\.me/\+[A-Za-z0-9_-]+\z~', $url)) {
                throw new TelegramApiException(ambiguous: true);
            }
            $event->update(['payload_json' => array_replace($payload, ['invite_link' => $url])]);
            $this->queueCall($event, 'send-invite', 'sendMessage', [
                'chat_id' => $authorization['user_id'], 'text' => 'دعوة مجموعتك في بُنيان. أرسل طلب الانضمام؛ سيتحقق سداد من حسابك قبل الموافقة. تنتهي الدعوة خلال 24 ساعة.',
                'reply_markup' => ['inline_keyboard' => [[['text' => 'طلب الانضمام للمجموعة', 'url' => $url]]]],
                'protect_content' => true,
            ], $authorization);
        } elseif ($payload['method'] === 'approveChatJoinRequest') {
            Application::whereKey($authorization['application_id'])->whereNull('joined_telegram_group_at')->update(['joined_telegram_group_at' => now()]);
            $this->queueCall($event, 'revoke-invite', 'revokeChatInviteLink', [
                'chat_id' => $authorization['group_id'], 'invite_link' => $authorization['invite_link'],
            ]);
        }
    }

    public function recordFailure(AutomationOutbox $event): void
    {
        $payload = $event->payload_json;
        $authorization = $payload['authorization'] ?? [];
        if (($payload['method'] ?? null) === 'createChatInviteLink' && isset($authorization['user_id'], $authorization['student_id'])) {
            $this->reply($event, $authorization['user_id'], 'تعذر تأكيد تجهيز دعوة المجموعة. حسابك ما زال مربوطاً؛ تواصل مع إدارة البرنامج ثم استخدم /invite عند حل المشكلة.', $authorization['student_id']);
        }
    }

    public function reply(AutomationOutbox $event, int $userId, string $text, ?int $studentId = null, string $key = 'reply'): void
    {
        $keyboard = [
            [['text' => 'الرئيسية وحالة التسجيل', 'callback_data' => 'saddad:home'], ['text' => 'المساعدة', 'callback_data' => 'saddad:help']],
            [['text' => 'عن بُنيان', 'callback_data' => 'saddad:about'], ['text' => 'البرامج والتسجيل', 'callback_data' => 'saddad:programs']],
            [['text' => 'اسأل سداد AI', 'callback_data' => 'saddad:ask']],
            [['text' => 'موقع بُنيان', 'url' => rtrim((string) config('app.url'), '/')]],
        ];
        if ($studentId !== null) {
            $keyboard[] = [['text' => 'دعوة مجموعتي', 'callback_data' => 'saddad:invite']];
        }
        $this->queueCall($event, $key, 'sendMessage', [
            'chat_id' => $userId, 'text' => mb_substr($text, 0, 4000), 'protect_content' => true,
            'reply_markup' => ['inline_keyboard' => $keyboard],
        ], $studentId !== null ? ['student_id' => $studentId, 'user_id' => $userId] : []);
    }

    private function queueCall(AutomationOutbox $source, string $key, string $method, array $parameters, array $authorization = []): void
    {
        AutomationOutbox::firstOrCreate(['event_id' => self::eventId($source->event_id.':'.$key)], [
            'event_type' => self::CALL,
            'aggregate_type' => isset($authorization['application_id']) ? 'application' : 'telegram_update',
            'aggregate_id' => $authorization['application_id'] ?? $source->aggregate_id,
            'payload_json' => ['method' => $method, 'parameters' => $parameters, 'authorization' => $authorization],
            'status' => 'pending', 'available_at' => now(), 'attempts' => 0, 'max_attempts' => 5,
        ]);
    }
}
