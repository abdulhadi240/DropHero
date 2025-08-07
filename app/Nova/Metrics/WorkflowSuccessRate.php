<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class WorkflowSuccessRate extends Value
{
    public $name = 'Workflow Success Rate';

    public function calculate(NovaRequest $request)
    {
        $totalWorkflows = Workflow::count();
        $completedWorkflows = Workflow::where('status', 'completed')->count();
        
        if ($totalWorkflows === 0) {
            return $this->result(0)->format('0%');
        }
        
        $successRate = round(($completedWorkflows / $totalWorkflows) * 100, 1);
        return $this->result($successRate)->format('0.0%');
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
        return 'workflow-success-rate';
    }
}
