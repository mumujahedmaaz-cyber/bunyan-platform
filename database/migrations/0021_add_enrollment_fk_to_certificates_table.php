<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
ALTER TABLE certificates
ADD CONSTRAINT fk_cert_enrollment_exact_match
FOREIGN KEY (enrollment_id, program_run_id, application_id)
REFERENCES bootcamp_enrollments(id, program_run_id, application_id)
ON DELETE RESTRICT ON UPDATE RESTRICT
SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE certificates DROP FOREIGN KEY fk_cert_enrollment_exact_match');
    }
};
