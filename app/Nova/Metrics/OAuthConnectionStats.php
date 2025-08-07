<?php

namespace App\Nova\Metrics;

use App\Models\OauthConnection;
use Laravel\Nova\Metrics\Partition;
use Laravel\Nova\Http\Requests\NovaRequest;

class OAuthConnectionStats extends Partition
{
    public $name = 'OAuth Connections by Provider';

    public function calculate(NovaRequest $request)
    {
        return $this->count($request, OauthConnection::class, 'provider');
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
        return 'oauth-connection-stats';
    }
}
