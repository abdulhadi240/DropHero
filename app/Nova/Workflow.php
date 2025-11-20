<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Tabs\Tab;
use Laravel\Nova\Fields\MorphMany;
use App\Nova\Actions\FetchWorkflowStatus;

class Workflow extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Workflow>
     */
    public static $model = \App\Models\Workflow::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id', 'user_id', 'type', 'status',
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

            Select::make('Type')
                ->options([
                    'imported_ad' => '1 - Ad Imported',
                    'data_scraping' => '2 - Data Scraping',
                    'content_generation' => '3 - Content Generation',
                    'shopify_product' => '4 - Shopify Product',
                    'ad_creation' => '5 - Ad Creation', 
                ])->sortable()->displayUsingLabels()
                ->rules('required', 'in:content_generation,data_scraping,ad_creation,shopify_product,imported_ad'),

            Select::make('Status')
                ->options([
                    'pending' => 'Pending',
                    'processing' => 'Processing',
                    // 'content_generated' => 'Content Generated',
                    'completed' => 'Completed',
                    'failed' => 'Failed',
                ])
                ->sortable()->displayUsingLabels()
                ->rules('required', 'in:pending,processing,content_generated,completed,failed'),

            Select::make('Language')
                ->options([
                    'en' => 'English',
                    'es' => 'Spanish',
                    'fr' => 'French',
                    'de' => 'German',
                    'it' => 'Italian',
                    'pt' => 'Portuguese',
                ])
                ->sortable()->displayUsingLabels()
                ->rules('required', 'size:2'),

            Text::make('Source URL')
                ->nullable()
                ->hideFromIndex()
                ->help('Original source URL of the FB ad'),

            Code::make('Configuration')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Workflow configuration settings (JSON)'),

            Code::make('Generated Content')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Generated content from N8N (JSON)'),

            Code::make('Publishing Results')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Results from publishing to platforms (JSON)'),

            // Detailed Status Fields
            Text::make('Content Creation Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of content creation step'),

            Text::make('Shopify Creation Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of Shopify product creation'),

            Text::make('Facebook Ad Single Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of Facebook single ad creation'),

            Text::make('Facebook Ad Carousel Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of Facebook carousel ad creation'),

            Text::make('Facebook Ad Slideshow Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of Facebook slideshow ad creation'),

            Text::make('Facebook Ad Video Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of Facebook video ad creation'),

            Text::make('Images Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of image processing'),

            Text::make('Scraping Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of website scraping'),

            Text::make('Content Saved Status')
                ->nullable()
                ->hideFromIndex()
                ->help('Status of content saving'),

            Text::make('Docs URL')
                ->nullable()
                ->hideFromIndex()
                ->help('Google Docs URL for generated content'),

            Code::make('Detailed Status')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Complete detailed status from N8N (JSON)'),

            Text::make('Error Message')
                ->nullable()
                ->hideFromIndex()
                ->help('Error message if workflow failed'),

            Code::make('All Error Logs','result_data')
                ->json()
                ->nullable()
                ->hideFromIndex(),

            DateTime::make('Started At')
                ->sortable()
                ->nullable(),

            DateTime::make('Completed At')
                ->sortable()
                ->nullable(),

            DateTime::make('Created At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),

            DateTime::make('Updated At')
                ->sortable()
                ->hideWhenCreating()
                ->hideWhenUpdating(),

            // Relationships
            Tab::group(fields: [
                HasOne::make('FB Ad Data', 'fbAdData', FbAdData::class),

                MorphMany::make('Webhook Logs', 'webhookLogs', WebhookLog::class),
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
        return [
            new FetchWorkflowStatus,
        ];
    }
}
