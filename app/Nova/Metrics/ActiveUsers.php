<?php

namespace App\Nova\Metrics;

use App\Models\User;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class ActiveUsers extends Value
{
    public $name = 'Active Users';

    public function calculate(NovaRequest $request)
    {
        $query = User::query();
        $now = Carbon::now();
        // Apply time range filtering based on last_login_at
        if ($request->range === 'TODAY') {
            $query->whereDate('last_login_at', Carbon::today());
        } elseif ($request->range === 'MTD') {
            $query->whereYear('last_login_at', Carbon::now()->year)
                  ->whereMonth('last_login_at', Carbon::now()->month);
        } elseif ($request->range === 'QTD') {
            $startOfQuarter = Carbon::now()->startOfQuarter();
            $endOfQuarter = Carbon::now()->endOfQuarter();
            $query->whereBetween('last_login_at', [$startOfQuarter, $endOfQuarter]);
        } elseif ($request->range === 'YTD') {
            $query->whereYear('last_login_at', Carbon::now()->year);
        } else {
            // Default: Last 30 days if no range specified
            $thirtyDaysAgo = Carbon::now()->subDays(30);
            $query->where('last_login_at', '>=', $thirtyDaysAgo);
        }
        
        return $this->result($query->count());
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
