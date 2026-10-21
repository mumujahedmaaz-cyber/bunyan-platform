<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Security\AuditLoggerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ProvisionAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bunyan:provision-admin
                            {--email= : Email address of the administrator}
                            {--name= : Full name of the administrator}
                            {--password= : Plaintext password (randomly generated if omitted)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision or update an active administrator account with unique credentials.';

    public function __construct(
        private readonly AuditLoggerService $auditLogger
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Enter admin email address:');
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid email address is required.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: $this->ask('Enter admin full name:', 'مدير منصة بنيان');

        $password = $this->option('password');
        $generated = false;
        if (! $password) {
            $password = Str::password(24, letters: true, numbers: true, symbols: true, spaces: false);
            $generated = true;
        }

        $user = User::updateOrCreate(
            ['email' => strtolower(trim((string) $email))],
            [
                'name' => trim((string) $name),
                'password' => Hash::make($password),
                'role' => 'super_admin',
                'is_active' => true,
                'deactivated_at' => null,
            ]
        );

        $this->auditLogger->log(
            actorType: 'system_automation',
            actorId: null,
            action: 'user.provisioned_super_admin',
            targetType: 'user',
            targetId: $user->id,
            oldValues: null,
            newValues: ['email' => $user->email, 'role' => 'super_admin'],
            reason: 'Provisioned administrator via artisan console command'
        );

        $this->info("Administrator account [{$user->email}] successfully provisioned.");
        if ($generated) {
            $this->warn("Generated temporary password: {$password}");
            $this->line('Please copy and store this password securely; it will not be displayed again.');
        }

        return self::SUCCESS;
    }
}
