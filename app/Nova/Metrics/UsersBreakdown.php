<?php

namespace App\Nova\Metrics;

use DateTimeInterface;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Metrics\PartitionResult;
use App\Models\User;
use Carbon\Carbon;

class UsersBreakdown extends Partition
{
    /**
     * Calculate the value of the metric.
     */
    public function calculate(NovaRequest $request): PartitionResult
    {
        $query = User::query();
        $now = Carbon::now();

        // Filter by time range
        if ($request->range === 'TODAY') {
            $query->whereDate('last_login_at', Carbon::today());
        } elseif ($request->range === 'MTD') {
            $query->whereYear('last_login_at', $now->year)
                  ->whereMonth('last_login_at', $now->month);
        } elseif ($request->range === 'QTD') {
            $query->whereBetween('last_login_at', [
                $now->copy()->startOfQuarter(),
                $now->copy()->endOfQuarter(),
            ]);
        } elseif ($request->range === 'YTD') {
            $query->whereYear('last_login_at', $now->year);
        } else {
            $query->where('last_login_at', '>=', $now->subDays(30));
        }

        $activeUsers = $query->count();
        $inactiveUsers = User::count() - $activeUsers;

        return $this->result([
            'Active' => $activeUsers,
            'Inactive' => $inactiveUsers,
        ]);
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
        return 'users-breakdown';
    }
}
