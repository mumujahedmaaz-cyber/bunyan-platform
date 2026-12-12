<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\ProgramRun;
use Illuminate\Contracts\View\View;

class WorkshopArchiveController extends Controller
{
    public function __invoke(): View
    {
        $recordings = ProgramRun::publicWorkshopRecordings()->paginate(12);

        return view('public.workshop-archive', compact('recordings'));
    }
}
