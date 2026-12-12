<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;

/**
 * Registration is invite-only (D-2): an admin creates client accounts at admin.clients.create.
 * Both actions answer 404 so nobody can create an account here. Once the two register routes are
 * removed from routes/web.php by the project owner, this controller can be deleted.
 */
class RegisterController extends Controller
{
    public function create(): never
    {
        abort(404);
    }

    public function store(): never
    {
        abort(404);
    }
}
