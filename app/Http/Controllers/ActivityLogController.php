<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function index()
    {
        $activities = Activity::with(['causer', 'subject'])
            ->latest()
            ->latest('id')
            ->paginate(20);

        return Inertia::render('ActivityLog/Index', [
            'activities' => $activities,
        ]);
    }
}
