<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Currency;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\DateTime;
use App\Nova\Actions\SyncPlan;
use App\Nova\Actions\CreatePlanOnPaddle;
use Laravel\Nova\Fields\KeyValue;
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

            Text::make('Paddle Product Id')->sortable()->filterable()->hideFromIndex()->hideWhenUpdating()->hideWhenCreating()->readonly(),
            Text::make('Paddle Product Id')->showOnCreating()->showOnUpdating()->hideFromDetail()->rules('nullable', 'string')
                    ->help('Enter the Paddle Product ID if you want to create the plan on paddle.'),
            Text::make('Paddle Product Name')->readonly()->hideWhenCreating(),
            Textarea::make('Paddle Product Description')->readonly()->hideWhenCreating(),
            Text::make('Product Status')->hideFromIndex()->readonly()->hideWhenCreating(),

            Text::make('Plan Id')->sortable()->filterable()->readonly()->hideWhenCreating(),
            Text::make('Name')->help('To Sync With Paddle Run Action')->rules('required','string')->required(),
            Textarea::make('Description')->hideFromIndex()->help('To Sync With Paddle Run Action')->required()->rules('required', 'string'),
            Text::make('Type')->hideFromIndex()->readonly()->hideWhenCreating(),

            Text::make('Billing Interval')->hideFromIndex()->rules('nullable','string')
                ->help('Enter the billing interval for the plan. Examples: "day", "week", "month", "year". If left empty, the plan will be treated as a one-time purchase.'),

            Number::make('Billing Frequency')->hideFromIndex()->rules('nullable','numeric')
                ->help('Enter how often the customer will be billed in the given interval. For example, "1" with interval "month" means billed every month. If left empty, the plan will be treated as a one-time purchase.'),

            Number::make('Month Count')->readonly()->filterable()->sortable()->hideFromIndex(),

            Text::make('Trial Interval')->hideFromIndex()->readonly()->hideWhenCreating(),
            Number::make('Trial Frequency')->hideFromIndex()->readonly()->hideWhenCreating(),
            Boolean::make('Trial Requires Payment Method')->hideFromIndex()->readonly()->hideWhenCreating(),

            Text::make('Tax Mode')->hideFromIndex()->readonly()->hideWhenCreating(),
            Currency::make('Price','unit_price_amount')->help('Add price amount according to dollers and cents e.g. 123.45')->required()
                ->rules('required', 'numeric')->currency('USD'),
            Text::make('Unit Price Currency')->readonly()->hideFromIndex()->hideWhenCreating(),
            Text::make('Unit Price Overrides', function () {
                return json_encode($this->unit_price_overrides, JSON_PRETTY_PRINT);
            })->readonly()->hideFromIndex(),

            Number::make('Quantity Minimum')->hideFromIndex()->help('Add a limit to how many times the product can be purchased at this price in a single transaction. This can be useful for tiered pricing')->required()
                ->rules('required', 'numeric', 'min:1', 'max:999999'),
            Number::make('Quantity Maximum')->hideFromIndex()->help('Add a limit to how many times the product can be purchased at this price in a single transaction. This can be useful for tiered pricing')->required()
                ->rules('required', 'numeric', 'min:1', 'max:999999'),

            Code::make('Features')->json()->rules('json')->hideFromIndex()->hideWhenCreating()
                    ->help('Custom Data Response values saved in this column'),

            KeyValue::make('Features')->rules('json')->showOnCreating()->hideWhenUpdating()->hideFromDetail()
                ->help('Use underscores (_) and hyphens (-) instead of spaces for keys. Values can be true, false, or any integer/numeric value. Example: {"drop_included": 60, "ai_generated_product_pages": true}'),

            Boolean::make('Publish on Paddle')->showOnCreating()->hideFromDetail()->hideWhenUpdating()->hideFromIndex()
                ->help('If you check this, it will first create a plan on Paddle, then save it into the database. Otherwise, it will only save it into the database.')
                ->resolveUsing(fn ($value, $model) => null)
                ->fillUsing(function ($request, $model, $attribute, $requestAttribute) {
                    $model->temp_publish_on_paddle = $request->$requestAttribute;
                }),

            Boolean::make('Status')->rules('nullable')->hideWhenCreating()->filterable()
                ->help('If checked, this plan will be visible on the frontend and users can subscribe via Paddle. If unchecked, the plan will be hidden from the frontend and marked as archived in Paddle.'),

            DateTime::make('Paddle Created At')->readonly()->hideFromIndex()->hideWhenCreating(),
            DateTime::make('Paddle Updated At')->readonly()->hideFromIndex()->hideWhenCreating(),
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
        return [
            new CreatePlanOnPaddle,
            new SyncPlan,
        ];
    }
}
