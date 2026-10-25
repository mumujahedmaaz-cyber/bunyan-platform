<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connection = DB::connection();
        $previousLockWait = (int) $connection->selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        $connection->statement('SET SESSION lock_wait_timeout = 15');

        try {
            $connection->statement(<<<'SQL'
ALTER TABLE notification_deliveries
    ADD COLUMN provider_request_json LONGTEXT NULL,
    ADD COLUMN provider_first_attempt_at TIMESTAMP NULL DEFAULT NULL,
    ALGORITHM=INSTANT
SQL);
        } finally {
            $connection->statement('SET SESSION lock_wait_timeout = '.$previousLockWait);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('notification_deliveries')->whereNotNull('provider_request_json')
            ->orWhereNotNull('provider_first_attempt_at')->exists()) {
            throw new RuntimeException('Cannot remove email deduplication evidence after provider attempts. Disable the consumer and roll back code while retaining these columns.');
        }

        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->dropColumn(['provider_request_json', 'provider_first_attempt_at']);
        });
    }
};
