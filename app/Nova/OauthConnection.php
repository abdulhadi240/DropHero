<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Http\Requests\NovaRequest;

class OauthConnection extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\OauthConnection>
     */
    public static $model = \App\Models\OauthConnection::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'provider';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id', 'provider', 'user_id','provider_id',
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

            BelongsTo::make('User')
                ->sortable()
                ->rules('required', 'exists:users,id'),

            Select::make('Provider')
                ->options([
                    'google' => 'Google',
                    'facebook' => 'Facebook',
                    'shopify' => 'Shopify',
                ])
                ->sortable()
                ->rules('required', 'in:google,facebook,shopify')
                ->displayUsing(function ($value) {
                    return ucfirst($value);
                }),

            Text::make('Provider User ID','provider_id')
                ->sortable()
                ->rules('required', 'string', 'max:255')
                ->hideFromIndex(),

            Text::make('Access Token')
                ->hideFromIndex()
                ->hideFromDetail()
                ->help('Encrypted access token - hidden for security'),

            Text::make('Refresh Token')
                ->hideFromIndex()
                ->hideFromDetail()
                ->help('Encrypted refresh token - hidden for security'),

            DateTime::make('Token Expires At','expires_at')
                ->sortable()
                ->nullable()
                ->help('When the access token expires'),

            Code::make('Metadata')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Additional provider-specific data (JSON)'),

            Boolean::make('Is Active', function()
                {
                    return true;
                })
                ->sortable()
                ->help('Whether this connection is currently active'),

            DateTime::make('Created At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),

            DateTime::make('Updated At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),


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
