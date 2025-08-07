<?php

namespace App\Nova\Metrics;

use App\Models\FbAdData;
use Laravel\Nova\Metrics\Trend;
use Laravel\Nova\Http\Requests\NovaRequest;

class AdDataCollectionRate extends Trend
{
    public $name = 'Ad Data Collection Rate';

    public function calculate(NovaRequest $request)
    {
        return $this->countByDays($request, FbAdData::class);
    }

    public function ranges()
    {
        return [
            7 => 'Last 7 Days',
            30 => 'Last 30 Days',
            60 => 'Last 60 Days',
            90 => 'Last 90 Days',
        ];
    }

    public function uriKey()
    {
        return 'ad-data-collection-rate';
    }
}
