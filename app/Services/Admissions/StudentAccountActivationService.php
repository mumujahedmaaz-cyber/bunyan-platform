<?php

declare(strict_types=1);

namespace App\Services\Admissions;

use App\Models\Student;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StudentAccountActivationService
{
    /**
     * Ensure the accepted/enrolled student has a linked `student` user account
     * and email them a one-time link to set their own password and sign in.
     */
    public function provisionAndSendActivationLink(Student $student, ?string $bootcampTitle = null): User
    {
        $normalizedEmail = mb_strtolower(trim($student->email));

        $user = $student->user;
        if ($user === null) {
            $user = User::where('email_normalized', $normalizedEmail)->first();
        }

        if ($user === null) {
            $user = User::create([
                'name' => $student->full_name,
                'email' => $normalizedEmail,
                'password' => Hash::make(Str::password(32)),
                'role' => 'student',
                'telegram_chat_id' => $student->telegram_chat_id,
                'is_active' => true,
            ]);
        }

        if (! $user->isStudent() || $user->deactivated_at !== null) {
            throw new \DomainException('This account is not eligible for student activation.');
        }

        if ($student->user_id !== $user->id) {
            $student->update(['user_id' => $user->id]);
        }

        $token = Password::broker()->createToken($user);
        $activationUrl = route('student.password.setup', [
            'token' => $token,
            'email' => $user->email,
        ]);

        $html = view('emails.student-account-activation', [
            'studentName' => $student->full_name,
            'bootcampTitle' => $bootcampTitle,
            'activationUrl' => $activationUrl,
        ])->render();

        Mail::html($html, function (Message $message) use ($user): void {
            $fromAddress = config('mail.from.address');
            $fromName = config('mail.from.name');
            if (is_string($fromAddress) && $fromAddress !== '') {
                $message->from($fromAddress, is_string($fromName) ? $fromName : null);
            }

            $message->to($user->email, $user->name)
                ->subject('تفعيل حسابك في منصة بنيان وتعيين كلمة المرور');
        });

        return $user;
    }
}
