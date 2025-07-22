<?php

namespace App\Nova\Metrics;

use App\Models\FbAdData;
use Laravel\Nova\Metrics\Value;
use Laravel\Nova\Http\Requests\NovaRequest;

class TotalFbAdData extends Value
{
    public $name = 'FB Ad Data Collected';

    public function calculate(NovaRequest $request)
    {
        return $this->result(FbAdData::count());
    }

    public function uriKey()
    {
        return 'total-fb-ad-data';
    }
} 