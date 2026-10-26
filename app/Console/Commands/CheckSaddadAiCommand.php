<?php

namespace App\Console\Commands;

use App\Services\Telegram\SaddadAiRouter;
use App\Services\Telegram\SaddadProviderCapacity;
use App\Services\Telegram\SaddadPublicKnowledge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

#[Signature('bunyan:saddad-check {--probe : Run one bounded inference without student data} {--router : Check enabled router configuration without API calls} {--provider= : Probe only this explicitly enabled provider}')]
#[Description('Check the private Saddad endpoint and isolated database queue before activation')]
class CheckSaddadAiCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($this->option('router') || $this->option('provider')) {
            $router = app(SaddadAiRouter::class);
            $names = array_keys($router->eligibleConfiguration());
            $this->info('Eligible configuration: '.implode(', ', $names));
            if (! $this->option('provider')) {
                try {
                    $this->table(['Provider', 'Active', 'Minute requests', 'Day requests', 'Minute tokens reserved', 'Day tokens reserved', 'Cooldown until (UTC epoch)'],
                        app(SaddadProviderCapacity::class)->status());
                } catch (\Throwable) {
                    $this->error('Local provider state unavailable; check the reviewed migration and database connection.');

                    return self::FAILURE;
                }
                $this->warn('Local state only; remote quotas and live credentials were not probed. AI remains controlled by SADDAD_AI_ENABLED.');

                return $names === [] ? self::FAILURE : self::SUCCESS;
            }
            $name = (string) $this->option('provider');
            if (! $this->option('probe') || ! in_array($name, $names, true)) {
                $this->error('Select an eligible provider and explicitly pass --probe.');

                return self::FAILURE;
            }
            try {
                $result = $router->select('ما بُنيان؟', [['id' => 1, 'title' => 'عن بُنيان',
                    'text' => app(SaddadPublicKnowledge::class)->about(), 'url' => route('public.home')]], $name, true);
                if ($result['status'] !== 'ok' || $result['ids'] !== [1]) {
                    throw new \RuntimeException;
                }
                $this->info('Provider probe passed: '.$name);

                return self::SUCCESS;
            } catch (\Throwable) {
                $this->error('Provider probe failed or capacity unavailable.');

                return self::FAILURE;
            }
        }
        if (config('saddad.ollama_url') !== 'http://saddad-ai:11434'
            || config('queue.connections.database.driver') !== 'database'
            || config('queue.connections.database.connection') !== null
            || config('queue.connections.database.table') !== 'jobs'
            || config('queue.connections.database.retry_after') <= 40) {
            $this->error('Invalid private endpoint or database queue configuration.');

            return self::FAILURE;
        }
        try {
            if (DB::table('saddad_ai_gate')->where('id', 1)->count() !== 1) {
                throw new \RuntimeException;
            }
            $version = Http::connectTimeout(2)->timeout(5)->withoutRedirecting()->withOptions(['proxy' => ''])
                ->get(config('saddad.ollama_url').'/api/version')->throw()->json('version');
            if (! is_string($version) || ! preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version)) {
                throw new \RuntimeException;
            }
            $this->info('Ollama version: '.$version);
            if (! $this->option('probe')) {
                $this->warn('Network and queue checked only. Run with --probe before enabling AI.');

                return self::SUCCESS;
            }
            $result = app(SaddadAiRouter::class)->select('أعد قائمة source_ids فارغة لغياب المصادر.', [], 'ollama', true);
            if ($result['status'] !== 'ok' || $result['ids'] !== []) {
                throw new \RuntimeException;
            }
            $this->info('Bounded qwen3:1.7b chat with think=false passed. Verify Docker ports, volume, worker and concurrency settings before activation.');

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Saddad readiness failed. Verify the actual Ollama version, model and private Docker configuration.');

            return self::FAILURE;
        }
    }
}
