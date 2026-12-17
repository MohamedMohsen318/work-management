<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClientAccountRequest;
use App\Models\Team;
use App\Services\Admin\ClientAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ClientAccountController extends Controller
{
    public function __construct(private ClientAccountService $clientAccounts) {}

    public function create(): View
    {
        return view('admin.clients.create', [
            'teams' => Team::query()->orderBy('name')->get(),
        ]);
    }

    public function store(ClientAccountRequest $request): RedirectResponse
    {
        $user = $this->clientAccounts->create($request->validated());

        return redirect()->route('users.index')
            ->with('success', __('client_accounts.created', ['name' => $user->name]));
    }
}
