<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class ActiveWorkflows extends Value
{
    public $name = 'Active Workflows';

    public function calculate(NovaRequest $request)
    {
        return $this->result(
            Workflow::whereIn('status', ['processing', 'content_generated'])->count()
        );
    }

    public function uriKey()
    {
        return 'active-workflows';
    }
} 