<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\Select;
use Vyuldashev\NovaPermission\PermissionBooleanGroup;
use Laravel\Nova\Http\Requests\NovaRequest;

class Role extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var class-string<\App\Models\Role>
     */
    public static $model = \App\Models\Role::class;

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
        'id','name',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function fields(NovaRequest $request)
    {
        return [
            ID::make()->sortable(),
            Text::make('Role','name')->sortable()->placeholder('Enter Role Name')->required()->rules('required')
                ->fillUsing(function ($request, $model, $attribute, $requestAttribute) {
                        $model->{$attribute} = ucwords(strtolower($request->{$requestAttribute}));
                    }),
            PermissionBooleanGroup::make('Permissions'),
            // Select::make('Guard','guard_name')->options([
            //     'web' => 'WEB',
            //     'admin' => "ADMIN",
            // ])->displayUsingLabels()->required()->rules('required')
            // ->help("Select guard 'admin' if you want this user to give access to admin dashboard"),
            BelongsToMany::make('Permissions', 'permissions', Permission::class),
            BelongsToMany::make('Users', 'users', User::class),
        ];
    }

    /**
     * Get the filters available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function filters(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function lenses(NovaRequest $request)
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return array
     */
    public function actions(NovaRequest $request)
    {
        return [];
    }
}
