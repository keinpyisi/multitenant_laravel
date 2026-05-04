<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Class TenantLayout
 *
 * Defines the Blade layout component for tenant-facing pages.
 * Used to wrap views with the tenant master layout (layouts.master).
 */
class BackendLayout extends Component
{
    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('tenant.Back.layouts.master');
    }
}
