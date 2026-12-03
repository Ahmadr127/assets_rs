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

    /**
     * Redirect ke route, opsional dengan flash message sukses.
     *
     * Publik karena controller kadang perlu redirect ad-hoc (mis. gagal baca
     * file) tanpa method response khusus.
     */
    public function redirectToRoute(string $route, mixed $parameters = [], ?string $message = null): RedirectResponse
    {
        $response = redirect()->route($route, $parameters);

        return $message === null ? $response : $response->with('success', $message);
    }

    public function backWithSuccess(string $message): RedirectResponse
    {
        return back()->with('success', $message);
    }

    public function backWithError(string $message): RedirectResponse
    {
        return back()->withErrors(['error' => $message]);
    }
}
