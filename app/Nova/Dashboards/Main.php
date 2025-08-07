<?php

namespace App\Nova\Dashboards;

use App\Nova\Metrics\WorkflowSuccessRate;
use App\Nova\Metrics\DailyWorkflowVolume;
use App\Nova\Metrics\ActiveUsers;
use App\Nova\Metrics\AdDataCollectionRate;
use App\Nova\Metrics\WorkflowStatusDistribution;
use App\Nova\Metrics\OAuthConnectionStats;
use App\Nova\Metrics\AverageWorkflowDuration;
use App\Nova\Metrics\WorkflowDebugInfo;
use Laravel\Nova\Dashboards\Main as Dashboard;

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
            (new WorkflowSuccessRate)->width('1/3'),
            (new ActiveUsers)->width('1/3'),
            (new AverageWorkflowDuration)->width('1/3'),
            
            (new DailyWorkflowVolume)->width('1/2'),
            (new AdDataCollectionRate)->width('1/2'),
            
            (new WorkflowStatusDistribution)->width('1/2'),
            (new OAuthConnectionStats)->width('1/2'),
            
            (new WorkflowDebugInfo)->width('full'),
        ];
    }
}
