<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Auth\PasswordValidationRules;
use Laravel\Nova\Fields\Gravatar;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Password;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Http\Requests\NovaRequest;

class User extends Resource
{
    use PasswordValidationRules;

    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\User>
     */
    public static $model = \App\Models\User::class;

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
        'id', 'name', 'email',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @return array<int, \Laravel\Nova\Fields\Field|\Laravel\Nova\Panel|\Laravel\Nova\ResourceTool|\Illuminate\Http\Resources\MergeValue>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Gravatar::make()->maxWidth(50),

            Text::make('Name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Email')
                ->sortable()
                ->rules('required', 'email', 'max:254')
                ->creationRules('unique:users,email')
                ->updateRules('unique:users,email,{{resourceId}}'),

            Password::make('Password')
                ->onlyOnForms()
                ->creationRules($this->passwordRules())
                ->updateRules($this->optionalPasswordRules()),

            // Custom fields
            Select::make('Role')
                ->options([
                    'user' => 'User',
                    'admin' => 'Admin',
                ])
                ->sortable()
                ->rules('required', 'in:user,admin'),

            Number::make('Credits')
                ->sortable()
                ->rules('required', 'integer', 'min:0')
                ->help('Available credits for workflow creation'),

            Boolean::make('Trial Used')
                ->sortable()
                ->help('Whether the user has used their trial'),

            DateTime::make('Last Login At')
                ->sortable()
                ->nullable()
                ->hideFromIndex(),

            // User preferences
            Select::make('Default Language', 'default_language')
                ->options([
                    'en' => 'English',
                    'es' => 'Spanish',
                    'fr' => 'French',
                    'de' => 'German',
                    'it' => 'Italian',
                    'pt' => 'Portuguese',
                ])
                ->sortable()
                ->rules('required', 'size:2'),

            Boolean::make('Auto Publish Shopify', 'auto_publish_shopify')
                ->sortable()
                ->help('Automatically publish to Shopify when content is generated'),

            Boolean::make('Auto Publish Meta', 'auto_publish_meta')
                ->sortable()
                ->help('Automatically publish to Meta when content is generated'),

            // Timestamps
            DateTime::make('Email Verified At')
                ->sortable()
                ->nullable()
                ->hideFromIndex(),

            DateTime::make('Created At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),

            DateTime::make('Updated At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),

            // Relationships
            HasMany::make('OAuth Connections', 'oauthConnections', OauthConnection::class),
            HasMany::make('Workflows', 'workflows', Workflow::class),
            HasOne::make('Shopify Connection', 'shopifyConnection', OauthConnection::class),
            HasOne::make('Facebook Connection', 'facebookConnection', OauthConnection::class),
            HasOne::make('Google Connection', 'googleConnection', OauthConnection::class),
        ];
    }

    /**
     * Get the cards available for the request.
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
