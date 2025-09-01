<?php

namespace App\Nova\Metrics;

use DateTimeInterface;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Metrics\PartitionResult;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

class SubscriptionBreakdown extends Partition
{
    /**
     * Calculate the value of the metric.
     */
    public function calculate(NovaRequest $request): PartitionResult
    {
        $firstSubscriptions = Subscription::select('billable_id', DB::raw('MIN(id) as first_id'))
            ->groupBy('billable_id')->pluck('first_id')->toArray();

        $fresh = Subscription::whereIn('id', $firstSubscriptions)->count();
        $renewed = Subscription::count() - $fresh;

        return $this->result([
            'Fresh' => $fresh,
            'Renewed' => $renewed,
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
        return 'subscription-breakdown';
    }
}
