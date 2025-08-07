<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Http\Requests\NovaRequest;

class WorkflowStatusDistribution extends Partition
{
    public $name = 'Workflow Status Distribution';

    public function calculate(NovaRequest $request)
    {
        return $this->count($request, Workflow::class, 'status');
    }

    public function ranges()
    {
        return [
            'TODAY' => 'Today',
            'MTD' => 'Month To Date',
            'QTD' => 'Quarter To Date',
            'YTD' => 'Year To Date',
        ];
    }

    public function uriKey()
    {
        return 'workflow-status-distribution';
    }
}
