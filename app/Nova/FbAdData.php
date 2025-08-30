<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\URL;
use Laravel\Nova\Fields\Image;
use Laravel\Nova\Http\Requests\NovaRequest;

class FbAdData extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\FbAdData>
     */
    public static $model = \App\Models\FbAdData::class;

    public static function label()
    {
        return 'Imported Fb Ads Data'; 
    }

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'headline';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id', 'headline', 'advertiser_name', 'workflow_id',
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

            BelongsTo::make('Workflow')
                ->sortable()
                ->rules('required', 'exists:workflows,id'),

            Text::make('Headline')
                ->sortable()
                ->nullable()
                ->rules('nullable', 'string', 'max:65535')
                ->help('Ad headline/title'),

            Text::make('Primary Text')
                ->nullable()
                ->hideFromIndex()
                ->rules('nullable', 'string', 'max:65535')
                ->help('Ad primary text content'),

            Text::make('Description')
                ->nullable()
                ->hideFromIndex()
                ->rules('nullable', 'string', 'max:65535')
                ->help('Ad description'),

            Select::make('Media Type')
                ->options([
                    'image' => 'Image',
                    'video' => 'Video',
                    'carousel' => 'Carousel',
                ])
                ->sortable()
                ->nullable()
                ->rules('nullable', 'in:image,video,carousel'),

            Code::make('Media URLs')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('Array of image/video URLs (JSON)'),

            URL::make('Landing URL')
                ->nullable()
                ->hideFromIndex()
                ->rules('nullable', 'url')
                ->help('Ad landing page URL'),

            Text::make('Advertiser Name')
                ->sortable()
                ->nullable()
                ->rules('nullable', 'string', 'max:255')
                ->help('Facebook advertiser name'),

            URL::make('Source URL')
                ->nullable()
                ->hideFromIndex()
                ->rules('nullable', 'url')
                ->help('FB ad library URL'),

            Code::make('Scraped Data')
                ->json()
                ->nullable()
                ->hideFromIndex()
                ->help('All other scraped data (JSON)'),

            DateTime::make('Processed At')
                ->sortable()
                ->nullable()
                ->help('When this data was processed'),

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
