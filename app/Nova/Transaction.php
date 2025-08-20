<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Currency;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\MorphTo;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Http\Requests\NovaRequest;

class Transaction extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Transaction>
     */
    public static $model = \App\Models\Transaction::class;
    // public static $model = \Laravel\Paddle\Transaction::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'paddle_id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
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

            MorphTo::make('Associated With','billable')->types([User::class])->readonly()->filterable(),

            Text::make('Paddle Id')->readonly(),

            BelongsTo::make('Subscription', 'subscription', Subscription::class)->readonly(),

            Text::make('Status')->readonly(),

            Text::make('Invoice Number')->readonly()->hideFromIndex(),

            Currency::make('Total')->readonly()->hideFromIndex()
                ->displayUsing(function ($value) {
                    return number_format($value / 100, 2);
                }),

            Currency::make('Tax')->readonly()->hideFromIndex()
                ->displayUsing(function ($value) {
                    return number_format($value / 100, 2);
                }),

            Text::make('Currency')->readonly()->hideFromIndex(),

            DateTime::make('Billed At')->readonly()->hideFromIndex(),
            DateTime::make('Created At')->readonly()->hideFromIndex(),
            DateTime::make('Updated At')->readonly()->hideFromIndex(),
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
