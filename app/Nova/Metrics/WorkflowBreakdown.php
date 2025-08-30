<?php

namespace App\Nova\Metrics;

use DateTimeInterface;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Metrics\PartitionResult;
use App\Models\Workflow;

class WorkflowBreakdown extends Partition
{
    /**
     * Calculate the value of the metric.
     */
    public function calculate(NovaRequest $request): PartitionResult
    {
        $types = Workflow::select('type')->distinct()->pluck('type');

        $data = [];

        foreach ($types as $type) {
            $query = Workflow::where('type', $type);

            // Count completed workflows (published)
            $completed = (clone $query)->where('status', 'published')->count();

            // Count not completed workflows
            $notCompleted = $query->count() - $completed;

            // Clean type name: replace underscores with spaces and capitalize words
            $cleanType = ucwords(str_replace('_', ' ', $type));

            $data["{$cleanType} - Completed"] = $completed;
            $data["{$cleanType} - Not Completed"] = $notCompleted;
        }

        return $this->result($data);
    }

    /**
     * Determine the amount of time the results of the metric should be cached.
     */
    public function cacheFor(): DateTimeInterface|null
    {
        // return now()->addMinutes(5);

        return null;
    }

    /**
     * Get the URI key for the metric.
     */
    public function uriKey(): string
    {
        return 'workflow-breakdown';
    }
}
