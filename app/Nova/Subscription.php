<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\MorphTo;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Tabs\Tab;
use Laravel\Nova\Http\Requests\NovaRequest;

class Subscription extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Subscription>
     */
    public static $model = \App\Models\Subscription::class;
    // public static $model = \Laravel\Paddle\Subscription::class;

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
        'id','status','ends_at','paddle_id','next_billed_at','type',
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

            Text::make('Paddle Id')->readonly(),

            Text::make('Status')->readonly()->sortable(),

            DateTime::make('Ends At')->readonly()->sortable()->filterable(),

            DateTime::make('Next Billed At')->readonly()->sortable()->filterable(),

            DateTime::make('Trail Ends At')->readonly()->hideFromIndex(),

            DateTime::make('Paused At')->readonly()->hideFromIndex(),

            Text::make('Type')->readonly()->hideFromIndex(),

            MorphTo::make('Associated With','billable')->types([User::class])->readonly()->filterable(),

            DateTime::make('Created At')->readonly()->hideFromIndex(),
            DateTime::make('Updated At')->readonly()->hideFromIndex(),

            Tab::group(fields: [
                HasOne::make('Subscription Item', 'item', SubscriptionItem::class),
                HasMany::make('Transactions', 'transactions', Transaction::class),
            ]),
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
