<?php

namespace App\View\Components;

use App\Support\Navigation;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Sidebar menu: only the links the signed-in account may open.
 */
class Sidebar extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $modules;

    public function __construct()
    {
        $this->modules = Navigation::visible();
    }

    /**
     * @param  string|array<int, string>  $pattern
     * @param  array<string, string>  $params  route parameters that must match too
     */
    public function isActive(string|array $pattern, array $params = []): bool
    {
        if (! request()->routeIs(...(array) $pattern)) {
            return false;
        }

        foreach ($params as $name => $value) {
            if ((string) request()->route($name) !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    public function render(): View
    {
        return view('components.sidebar');
    }
}
