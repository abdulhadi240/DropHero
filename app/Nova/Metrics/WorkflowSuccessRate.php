<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class WorkflowSuccessRate extends Value
{
    public $name = 'Workflow Success Rate';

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
        
        // Count workflows that have reached a final state (completed or failed)
        $finalizedWorkflows = (clone $query)->whereIn('status', ['completed', 'failed'])->count();
        $completedWorkflows = (clone $query)->where('status', 'completed')->count();
        
        if ($totalWorkflows === 0) {
            return $this->result(0)->format('0%');
        }
        
        // Calculate success rate based on completed workflows vs total finalized workflows
        if ($finalizedWorkflows === 0) {
            return $this->result(0)->format('0%');
        }
        
        $successRate = round(($completedWorkflows / $finalizedWorkflows) * 100, 1);
        
        // Ensure the rate doesn't exceed 100%
        $successRate = min($successRate, 100);
        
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
