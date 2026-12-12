<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\Programs\WorkshopAttendanceService;
use Illuminate\Http\RedirectResponse;

class WorkshopAttendanceController extends Controller
{
    public function __construct(
        private WorkshopAttendanceService $attendanceService,
    ) {}

    public function redirect(string $token): RedirectResponse
    {
        $result = $this->attendanceService->openMeetingLink($token);
        $redirectUrl = $result['redirect_url'];

        // Strict Open Redirect Guard: must be non-empty and start with https://
        if (empty($redirectUrl) || ! str_starts_with($redirectUrl, 'https://')) {
            abort(422, 'Invalid or insecure meeting redirect URL.');
        }

        return redirect()->away($redirectUrl, 302, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
