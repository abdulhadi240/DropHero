<?php

namespace App\Nova\Dashboards;

use App\Nova\Metrics\WorkflowBreakdown;
use App\Nova\Metrics\DailyWorkflowVolume;
use App\Nova\Metrics\SubscriptionBreakdown;
use App\Nova\Metrics\DailySubscriptionVolume;
use App\Nova\Metrics\UsersBreakdown;
use App\Nova\Metrics\DailyUsersVolume;
use App\Nova\Metrics\CustomerMessages;

use App\Nova\Metrics\WorkflowSuccessRate;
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
            (new WorkflowBreakdown)->width('1/2')->height('1/2'),
            (new DailyWorkflowVolume)->width('1/2'),
           
            (new SubscriptionBreakdown)->width('1/2'),
            (new DailySubscriptionVolume)->width('1/2'),

            (new UsersBreakdown)->width('1/2'),
            (new DailyUsersVolume)->width('1/2'),

            (new CustomerMessages)->width('full'),
        ];
    }
}
