<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Reports\EmployeeWork;
use Illuminate\View\View;

class EmployeeWorkController extends Controller
{
    public function show(User $user, EmployeeWork $work): View
    {
        $this->authorize('viewReports', User::class);
        $this->authorize('viewAchievement', $user);

        return view('employees.work', ['user' => $user->load('team'), 'work' => $work->for($user)]);
    }
}
