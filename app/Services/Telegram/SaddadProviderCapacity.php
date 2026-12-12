<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaddadProviderCapacity
{
    /**
     * All four rows are locked in stable order. Reservations survive worker death;
     * neither keys nor request text are stored, and quota reservations are never refunded.
     *
     * @param  array<string, array<string, mixed>>  $providers
     * @param  list<string>  $excluded
     * @return array{provider: string, lease: string}|null
     */
    public function reserve(array $providers, array $excluded, int $tokens): ?array
    {
        return DB::transaction(function () use ($providers, $excluded, $tokens): ?array {
            $rows = DB::table('saddad_ai_providers')->orderBy('name')->lockForUpdate()->get();
            if ($rows->count() !== 4) {
                throw new \RuntimeException('Provider capacity unavailable.');
            }
            $now = now()->timestamp;
            $states = [];
            $active = 0;
            foreach ($rows as $row) {
                $state = json_decode($row->state, true, 16, JSON_THROW_ON_ERROR);
                $state['leases'] = array_filter($state['leases'] ?? [], fn (array $lease): bool => $lease['until'] > $now);
                $state['hints'] = array_filter($state['hints'] ?? [], fn (array $hint): bool => $hint['until'] > $now);
                $active += count($state['leases']);
                $states[$row->name] = $state;
            }
            if ($active >= min(3, (int) config('saddad.capacity'))) {
                return null;
            }
            foreach ($providers as $name => $config) {
                if (in_array($name, $excluded, true)) {
                    continue;
                }
                $state = $states[$name];
                if (($state['cooldown_until'] ?? 0) > $now || count($state['leases']) >= min($name === 'ollama' ? 1 : 3, (int) $config['concurrency'])) {
                    continue;
                }
                $state = $this->windows($state, $config, $now);
                if ($state['minute_requests'] >= $config['rpm'] || $state['day_requests'] >= $config['rpd']
                    || $config['tpm'] < $state['minute_tokens'] + $tokens || $config['tpd'] < $state['day_tokens'] + $tokens) {
                    continue;
                }
                foreach ($state['hints'] as $dimension => $hint) {
                    if ($hint['remaining'] < ($dimension === 'tokens' ? $tokens : 1)) {
                        continue 2;
                    }
                }
                foreach ($state['hints'] as $dimension => &$hint) {
                    $hint['remaining'] -= $dimension === 'tokens' ? $tokens : 1;
                }
                unset($hint);
                $lease = (string) Str::uuid();
                $state['leases'][$lease] = ['until' => $now + 180, 'tokens' => $tokens];
                $state['minute_events'][] = ['at' => $now, 'tokens' => $tokens];
                $state['minute_until'] = $now + 60;
                if ($config['day_reset'] === 'rolling') {
                    $state['day_events'][] = ['at' => $now, 'tokens' => $tokens];
                }
                $state['minute_requests']++;
                $state['day_requests']++;
                $state['minute_tokens'] += $tokens;
                $state['day_tokens'] += $tokens;
                $this->save($name, $state);

                return ['provider' => $name, 'lease' => $lease];
            }

            return null;
        });
    }

    /** @param array<string, mixed> $state
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function windows(array $state, array $config, int $now): array
    {
        $state['minute_events'] = array_values(array_filter($state['minute_events'] ?? [], fn (array $event): bool => $event['at'] > $now - 60));
        $olderActive = array_filter($state['leases'], fn (array $lease): bool => $now - 60 >= $lease['until'] - 180);
        $state['minute_until'] = $now + 60;
        $state['minute_requests'] = count($state['minute_events']) + count($olderActive);
        $state['minute_tokens'] = array_sum(array_column($state['minute_events'], 'tokens')) + array_sum(array_column($olderActive, 'tokens'));
        if ($config['day_reset'] === 'rolling') {
            $state['day_events'] = array_values(array_filter($state['day_events'] ?? [], fn (array $event): bool => $event['at'] > $now - 86400));
            $state['day_until'] = $state['day_events'] === [] ? $now + 86400 : min(array_column($state['day_events'], 'at')) + 86400;
            $state['day_requests'] = count($state['day_events']);
            $state['day_tokens'] = array_sum(array_column($state['day_events'], 'tokens'));
        } elseif (($state['day_until'] ?? 0) <= $now) {
            $state['day_until'] = now()->timezone($config['day_reset'])->addDay()->startOfDay()->timestamp;
            $state['day_requests'] = count($state['leases']);
            $state['day_tokens'] = array_sum(array_column($state['leases'], 'tokens'));
        }

        return $state;
    }

    /** @param list<array{dimension: string, remaining: int, until: int}> $hints */
    public function finish(string $name, string $lease, int $cooldownUntil = 0, array $hints = [], bool $ambiguous = false): void
    {
        DB::transaction(function () use ($name, $lease, $cooldownUntil, $hints, $ambiguous): void {
            $row = DB::table('saddad_ai_providers')->where('name', $name)->lockForUpdate()->firstOrFail();
            $state = json_decode($row->state, true, 16, JSON_THROW_ON_ERROR);
            if (! isset($state['leases'][$lease])) {
                return;
            }
            if (! $ambiguous) {
                unset($state['leases'][$lease]);
            }
            $state['cooldown_until'] = max($state['cooldown_until'] ?? 0, $cooldownUntil);
            foreach ($hints as $hint) {
                $dimension = $hint['dimension'];
                $remaining = max(0, $hint['remaining'] - ($dimension === 'tokens'
                    ? array_sum(array_column($state['leases'], 'tokens')) : count($state['leases'])));
                $existing = $state['hints'][$dimension] ?? null;
                if ($existing !== null && $existing['until'] > now()->timestamp) {
                    $remaining = min($remaining, $existing['remaining']);
                }
                $state['hints'][$dimension] = ['remaining' => $remaining,
                    'until' => max($hint['until'], $existing['until'] ?? 0)];
            }
            $this->save($name, $state);
        });
    }

    public function dayReset(string $name): int
    {
        $row = DB::table('saddad_ai_providers')->where('name', $name)->firstOrFail();
        $state = json_decode($row->state, true, 16, JSON_THROW_ON_ERROR);

        if (($state['day_until'] ?? 0) > now()->timestamp) {
            return $state['day_until'];
        }
        $reset = config('saddad.providers.'.$name.'.day_reset', 'rolling');

        return $reset === 'rolling' ? now()->timestamp + 86400 : now()->timezone($reset)->addDay()->startOfDay()->timestamp;
    }

    /** @return list<array{provider: string, active: int, minute_requests: int, day_requests: int, minute_tokens: int, day_tokens: int, cooldown_until: int}> */
    public function status(): array
    {
        return DB::table('saddad_ai_providers')->orderBy('name')->get()->map(function (object $row): array {
            $state = json_decode($row->state, true, 16, JSON_THROW_ON_ERROR);
            $state['leases'] = array_filter($state['leases'] ?? [], fn (array $lease): bool => $lease['until'] > now()->timestamp);
            $state = $this->windows($state, config('saddad.providers.'.$row->name), now()->timestamp);

            return ['provider' => $row->name,
                'active' => count(array_filter($state['leases'] ?? [], fn (array $lease): bool => $lease['until'] > now()->timestamp)),
                'minute_requests' => $state['minute_requests'],
                'day_requests' => $state['day_requests'],
                'minute_tokens' => $state['minute_tokens'],
                'day_tokens' => $state['day_tokens'],
                'cooldown_until' => $state['cooldown_until'] ?? 0];
        })->all();
    }

    /** @param array<string, mixed> $state */
    private function save(string $name, array $state): void
    {
        DB::table('saddad_ai_providers')->where('name', $name)->update(['state' => json_encode($state, JSON_THROW_ON_ERROR)]);
    }
}
