<?php

namespace App\Http\Controllers;

use App\Http\Responses\DashboardResponse;
use App\Services\DashboardService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $service,
        private readonly DashboardResponse $response,
    ) {}

    public function index(): View
    {
        return $this->response->index(Auth::user(), $this->service->statistics());
    }
}
