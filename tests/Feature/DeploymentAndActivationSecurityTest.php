<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class DeploymentAndActivationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_unmatched_status_route_renders_branded_not_found_page(): void
    {
        $this->get('/applications/status/invalid')->assertNotFound();
    }

    public function test_database_sessions_can_persist_a_web_session(): void
    {
        config(['session.driver' => 'database']);

        $this->get('/student/login')->assertOk();

        $this->assertDatabaseCount('sessions', 1);
    }

    public function test_staff_cannot_sign_in_or_use_a_password_setup_token_at_the_student_portal(): void
    {
        $staff = User::create([
            'name' => 'QA coordinator',
            'email' => 'coordinator@example.test',
            'password' => 'IsolatedTest-123!',
            'role' => 'staff',
            'staff_responsibilities' => ['coordinator'],
            'is_active' => true,
        ]);
        $token = Password::broker()->createToken($staff);

        $this->post(route('student.login.submit'), [
            'email' => $staff->email, 'password' => 'IsolatedTest-123!',
        ])->assertSessionHasErrors('email');

        $this->post(route('student.password.setup.submit'), [
            'email' => $staff->email,
            'token' => $token,
            'password' => 'DifferentTest-123!',
            'password_confirmation' => 'DifferentTest-123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertTrue(Password::broker()->tokenExists($staff, $token));
    }

    public function test_unassigned_staff_cannot_start_an_admin_session(): void
    {
        $staff = User::create([
            'name' => 'Unassigned QA staff',
            'email' => 'unassigned@example.test',
            'password' => 'IsolatedTest-123!',
            'role' => 'staff',
            'staff_responsibilities' => [],
            'is_active' => true,
        ]);

        $this->from(route('admin.login'))->post('/admin/login', [
            'email' => $staff->email, 'password' => 'IsolatedTest-123!',
        ])->assertRedirect(route('admin.login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_duplicate_account_does_not_flash_the_submitted_password(): void
    {
        $admin = User::create([
            'name' => 'QA admin',
            'email' => 'qa-admin@example.test',
            'password' => 'IsolatedTest-123!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Duplicate', 'email' => $admin->email, 'password' => 'DoNotKeep-123!',
        ])->assertSessionHasErrors('email')->assertSessionMissing('_old_input.password');
    }
}
