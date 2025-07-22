<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class CompletedWorkflows extends Value
{
    public $name = 'Completed Workflows';

    public function calculate(NovaRequest $request)
    {
        return $this->result(
            Workflow::where('status', 'completed')->count()
        );
    }

    public function uriKey()
    {
        return 'completed-workflows';
    }
} 