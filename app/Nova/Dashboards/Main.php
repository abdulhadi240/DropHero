<?php

namespace App\Nova\Dashboards;

use Laravel\Nova\Dashboards\Main as Dashboard;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Metrics\Trend;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Fields\Text;
use App\Nova\Metrics\TotalUsers;
use App\Nova\Metrics\ActiveWorkflows;
use App\Nova\Metrics\CompletedWorkflows;
use App\Nova\Metrics\TotalFbAdData;
use App\Nova\Metrics\WorkflowsPerDay;

class Main extends Dashboard
{
    /**
     * Get the cards for the dashboard.
     *
     * @return array<int, \Laravel\Nova\Card>
     */
    public function cards(): array
    {
        return [
            new TotalUsers,
            new ActiveWorkflows,
            new CompletedWorkflows,
            new TotalFbAdData,
            new WorkflowsPerDay,
        ];
    }
}
