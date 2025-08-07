<?php

namespace App\Nova\Metrics;

use App\Models\Workflow;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class WorkflowStatusDistribution extends Partition
{
    public $name = 'Workflow Status Distribution';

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
        
        return $this->count($request, $query, 'status');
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
