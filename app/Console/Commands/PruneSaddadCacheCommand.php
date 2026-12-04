<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Signature('bunyan:saddad-prune')]
#[Description('Remove at most 1000 expired Saddad cache entries')]
class PruneSaddadCacheCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $prefix = Cache::store('database')->getStore()->getPrefix().'saddad:';
        $count = DB::connection(config('cache.stores.database.connection'))
            ->table(config('cache.stores.database.table', 'cache'))
            ->where('key', 'like', addcslashes($prefix, '\\%_').'%')
            ->where('expiration', '<=', now()->timestamp)->limit(1000)->delete();
        $this->info('Expired Saddad cache entries removed: '.$count);

        return self::SUCCESS;
    }
}
