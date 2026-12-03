<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

abstract class WebResponse
{
    protected function view(string $view, array $data = []): View
    {
        return view($view, $data);
    }

    protected function redirectToRoute(string $route, mixed $parameters = [], ?string $message = null): RedirectResponse
    {
        $response = redirect()->route($route, $parameters);

        return $message === null ? $response : $response->with('success', $message);
    }
}
