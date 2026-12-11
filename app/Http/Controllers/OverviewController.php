<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\OverviewService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(Request $request, OverviewService $overview): View
    {
        $scope = UserRole::tryFrom((string) $request->query('role'));

        return view('overview', [
            'summary' => $overview->summary($request->user(), $scope),
            'scope' => $scope,
        ]);
    }
}
