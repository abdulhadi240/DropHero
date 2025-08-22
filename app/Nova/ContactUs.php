<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Http\Requests\NovaRequest;

class ContactUs extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\ContactUs>
     */
    public static $model = \App\Models\ContactUs::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'first_name';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id','first_name','last_name','email','subject',
    ];

    public static function label()
    {
        return 'Contact Us Messages'; // Change this to whatever you want
    }

    /**
     * Get the fields displayed by the resource.
     *
     * @return array<int, \Laravel\Nova\Fields\Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),
            Text::make('First Name')->sortable()->rules('required', 'max:255')->readonly(),
            Text::make('Last Name')->sortable()->rules('required', 'max:255')->readonly(),
            Text::make('Email')->sortable()->rules('required', 'email', 'max:255')->readonly(),
            Text::make('Subject')->sortable()->rules('required', 'max:255')->readonly(),

            Textarea::make('Message')->rules('required', 'max:2000')->readonly(),

            Text::make('IP Address')->onlyOnDetail()->readonly(),
            Text::make('User Agent')->onlyOnDetail()->readonly(),

            DateTime::make('Created At')->onlyOnDetail()->readonly(),
            DateTime::make('Updated At')->onlyOnDetail()->readonly(),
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
