<?php

namespace App\Nova\Metrics;

use App\Models\User;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class TotalUsers extends Value
{
    public $name = 'Total Users';

    public function calculate(NovaRequest $request)
    {
        return $this->result(User::count());
    }

    public function uriKey()
    {
        return 'total-users';
    }
} 