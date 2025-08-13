<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Currency;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\KeyValue;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Http\Requests\NovaRequest;

class Plan extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Plan>
     */
    public static $model = \App\Models\Plan::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'name';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id','plan_id','name',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @return array<int, \Laravel\Nova\Fields\Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Paddle Product Id')->sortable()->filterable()->hideFromIndex()->readonly(),
            Text::make('Paddle Product Name')->readonly(),
            Textarea::make('Paddle Product Description')->readonly(),
            Text::make('Product Status')->hideFromIndex()->readonly(),

            Text::make('Plan Id')->sortable()->filterable()->readonly()->readonly(),
            Text::make('Name')->readonly(),
            Textarea::make('Description')->hideFromIndex()->readonly(),
            Text::make('Type')->hideFromIndex()->readonly(),

            Text::make('Billing Interval')->hideFromIndex()->readonly(),
            Number::make('Billing Frequency')->hideFromIndex()->readonly(),

            Text::make('Trial Interval')->hideFromIndex()->readonly(),
            Number::make('Trial Frequency')->hideFromIndex()->readonly(),
            Boolean::make('Trial Requires Payment Method')->hideFromIndex()->readonly(),

            Text::make('Tax Mode')->hideFromIndex()->readonly(),
            Currency::make('Price','unit_price_amount')->readonly()->currency('USD'),
            Text::make('Unit Price Currency')->readonly()->hideFromIndex(),
            Text::make('Unit Price Overrides', function () {
                return json_encode($this->unit_price_overrides, JSON_PRETTY_PRINT);
            })->readonly()->hideFromIndex(),

            Number::make('Quantity Minimum')->hideFromIndex()->readonly(),
            Number::make('Quantity Maximum')->hideFromIndex()->readonly(),

            KeyValue::make('Features')->hideFromIndex()->help('Custom Data Response values saves in this column'),

            Boolean::make('Status')->readonly(),

            DateTime::make('Paddle Created At')->readonly()->hideFromIndex(),
            DateTime::make('Paddle Updated At')->readonly()->hideFromIndex(),
        ];
    }

    /**
     * Get the cards available for the resource.
     *
     * @return array<int, \Laravel\Nova\Card>
     */
    public function cards(NovaRequest $request): array
    {
        return [];
    }

    /**
     * Get the filters available for the resource.
     *
     * @return array<int, \Laravel\Nova\Filters\Filter>
     */
    public function filters(NovaRequest $request): array
    {
        return [];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @return array<int, \Laravel\Nova\Lenses\Lens>
     */
    public function lenses(NovaRequest $request): array
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @return array<int, \Laravel\Nova\Actions\Action>
     */
    public function actions(NovaRequest $request): array
    {
        return [];
    }
}
