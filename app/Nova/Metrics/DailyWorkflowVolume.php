<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Trend;
use Laravel\Nova\Http\Requests\NovaRequest;

class DailyWorkflowVolume extends Trend
{
    public $name = 'Daily Workflow Volume';

    public function calculate(NovaRequest $request)
    {
        // return $this->countByDays($request, Workflow::class);
        return $this->countByDays($request, Workflow::class)
            ->showLatestValue();
    }

    public function ranges()
    {
        return [
            7 => 'Last 7 Days',
            30 => 'Last 30 Days',
            60 => 'Last 60 Days',
            90 => 'Last 90 Days',
        ];
    }

    public function uriKey()
    {
        return 'daily-workflow-volume';
    }
}
