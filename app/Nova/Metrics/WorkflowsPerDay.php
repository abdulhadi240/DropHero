<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Trend;
use Laravel\Nova\Http\Requests\NovaRequest;

class WorkflowsPerDay extends Trend
{
    public $name = 'Workflows Created Per Day';

    public function calculate(NovaRequest $request)
    {
        return $this->countByDays($request, Workflow::class);
    }

    public function uriKey()
    {
        return 'workflows-per-day';
    }
} 