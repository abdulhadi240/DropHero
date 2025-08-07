<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class WorkflowDebugInfo extends Value
{
    public $name = 'Debug: Workflow Data Analysis';

    public function calculate(NovaRequest $request)
    {
        $query = Workflow::query();
        
        // Apply time range filtering
        if ($request->range === 'TODAY') {
            $query->whereDate('created_at', Carbon::today());
        } elseif ($request->range === 'MTD') {
            $query->whereYear('created_at', Carbon::now()->year)
                  ->whereMonth('created_at', Carbon::now()->month);
        } elseif ($request->range === 'QTD') {
            $startOfQuarter = Carbon::now()->startOfQuarter();
            $endOfQuarter = Carbon::now()->endOfQuarter();
            $query->whereBetween('created_at', [$startOfQuarter, $endOfQuarter]);
        } elseif ($request->range === 'YTD') {
            $query->whereYear('created_at', Carbon::now()->year);
        }
        
        $totalWorkflows = $query->count();
        $completedWorkflows = (clone $query)->where('status', 'completed')->count();
        $processingWorkflows = (clone $query)->where('status', 'processing')->count();
        $failedWorkflows = (clone $query)->where('status', 'failed')->count();
        $pendingWorkflows = (clone $query)->where('status', 'pending')->count();
        $contentGeneratedWorkflows = (clone $query)->where('status', 'content_generated')->count();
        
        $finalizedWorkflows = $completedWorkflows + $failedWorkflows;
        
        $debugInfo = "Total: {$totalWorkflows}, Completed: {$completedWorkflows}, Failed: {$failedWorkflows}, Processing: {$processingWorkflows}, Pending: {$pendingWorkflows}, Content Generated: {$contentGeneratedWorkflows}, Finalized: {$finalizedWorkflows}";
        
        return $this->result($debugInfo);
    }

    public function uriKey()
    {
        return 'workflow-debug-info';
    }
}
