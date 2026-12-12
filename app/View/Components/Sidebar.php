<?php

namespace App\View\Components;

use App\Enums\Role;
use App\Support\Navigation;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Sidebar menu filtered by the current user's role.
 */
class Sidebar extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $modules;

    public function __construct(Role $role)
    {
        $this->modules = Navigation::for($role);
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
