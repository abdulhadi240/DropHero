<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class AverageWorkflowDuration extends Value
{
    public $name = 'Avg Workflow Duration (Hours)';

    public function calculate(NovaRequest $request)
    {
        $completedWorkflows = Workflow::where('status', 'completed')
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->get();

        if ($completedWorkflows->isEmpty()) {
            return $this->result(0)->format('0.0h');
        }

        $totalDuration = 0;
        $count = 0;

        foreach ($completedWorkflows as $workflow) {
            $duration = Carbon::parse($workflow->started_at)
                ->diffInHours(Carbon::parse($workflow->completed_at), true);
            $totalDuration += $duration;
            $count++;
        }

        $averageDuration = $count > 0 ? $totalDuration / $count : 0;
        
        return $this->result(round($averageDuration, 1))->format('0.0h');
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
        return 'average-workflow-duration';
    }
}
