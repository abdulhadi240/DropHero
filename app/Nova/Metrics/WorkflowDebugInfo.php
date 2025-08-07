<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class WorkflowDebugInfo extends Value
{
    public $name = 'Debug: Total vs Completed';

    public function calculate(NovaRequest $request)
    {
        $totalWorkflows = Workflow::count();
        $completedWorkflows = Workflow::where('status', 'completed')->count();
        $processingWorkflows = Workflow::where('status', 'processing')->count();
        $failedWorkflows = Workflow::where('status', 'failed')->count();
        
        $debugInfo = "Total: {$totalWorkflows}, Completed: {$completedWorkflows}, Processing: {$processingWorkflows}, Failed: {$failedWorkflows}";
        
        return $this->result($debugInfo);
    }

    public function uriKey()
    {
        return 'workflow-debug-info';
    }
}
