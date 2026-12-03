<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\View\View;

class DashboardResponse extends WebResponse
{
    /**
     * @param  array<string, int>  $statistics
     */
    public function index(User $user, array $statistics): View
    {
        return $this->view('dashboard', compact('user', 'statistics'));
    }
}
