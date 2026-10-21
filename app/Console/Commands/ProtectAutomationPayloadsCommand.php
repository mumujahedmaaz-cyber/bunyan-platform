<?php

namespace App\Console\Commands;

use App\Models\ApiIdempotencyKey;
use App\Models\AutomationOutbox;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('bunyan:protect-automation-payloads {--apply : Encrypt existing plaintext payloads; default is read-only detection}')]
#[Description('Detect or protect historical automation payloads without deleting event or delivery history.')]
class ProtectAutomationPayloadsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        foreach ([AutomationOutbox::class => 'payload_json', ApiIdempotencyKey::class => 'response_body_json'] as $modelClass => $column) {
            $query = $modelClass::query()->whereNotNull($column)
                ->whereRaw("JSON_CONTAINS_PATH({$column}, 'one', '$._bunyan_encrypted_v1') = 0");
            $this->info($modelClass.': '.$query->count().' unencrypted rows');

            if (! $this->option('apply')) {
                continue;
            }

            $query->select('id')->chunkById(100, function ($rows) use ($modelClass, $column): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($modelClass, $column, $row): void {
                        $locked = $modelClass::whereKey($row->id)->lockForUpdate()->first();
                        if ($locked === null || $locked->getRawOriginal($column) === null) {
                            return;
                        }

                        $raw = json_decode($locked->getRawOriginal($column), true, 512, JSON_THROW_ON_ERROR);
                        if (is_array($raw) && isset($raw['_bunyan_encrypted_v1'])) {
                            return;
                        }

                        $locked->setAttribute($column, $locked->getAttribute($column));
                        $locked->save();
                    });
                }
            });
        }

        return self::SUCCESS;
    }
}
