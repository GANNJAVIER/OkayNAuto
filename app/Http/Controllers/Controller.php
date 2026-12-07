<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * Placeholder response for write actions during the frontend-first phase.
     *
     * Every form posts to its real route; the controller answers with this
     * until the action is implemented against PostgreSQL.
     */
    protected function pending(?string $route = null, array $parameters = []): RedirectResponse
    {
        $redirect = $route ? redirect()->route($route, $parameters) : back();

        return $redirect->with('info', 'This action is not connected to the database yet.');
    }
}
