<?php

namespace App\\Http\\Controllers;

use Illuminate\\Support\\Collection;
use Illuminate\\View\\View;

final class PublicPricingController
{
    public function __invoke(): View
    {
        // Legacy Plan records are retained for historical subscriptions and
        // compatibility. Public prices must come from the industry catalog,
        // not from selectable legacy packages.
        return view('public.site', [
            'page' => 'pricing',
            'plans' => new Collection,
        ]);
    }
}
