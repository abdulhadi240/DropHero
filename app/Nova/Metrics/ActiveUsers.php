<?php

namespace App\Nova\Metrics;

use App\Models\User;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class ActiveUsers extends Value
{
    public $name = 'Active Users (30 Days)';

    public function calculate(NovaRequest $request)
    {
        $thirtyDaysAgo = Carbon::now()->subDays(30);
        
        return $this->result(
            User::where('last_login_at', '>=', $thirtyDaysAgo)->count()
        );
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
        return 'active-users';
    }
}
