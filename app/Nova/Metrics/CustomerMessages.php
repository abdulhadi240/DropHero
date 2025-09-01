<?php

namespace App\Nova\Metrics;

use DateTimeInterface;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\MetricTableRow;
use Laravel\Nova\Metrics\Table;
use App\Models\ContactUs;
use Laravel\Nova\Menu\MenuItem;

class CustomerMessages extends Table
{
    /**
     * Calculate the value of the metric.
     *
     * @return array<int, \Laravel\Nova\Metrics\MetricTableRow>
     */
    public function calculate(NovaRequest $request): array
    {
        $contacts = ContactUs::orderByDesc('created_at')->take(5)->get();

        $rows = [];

        // 🔝 Top row: global "View All" button
        $rows[] = MetricTableRow::make()
                ->icon('list-bullet')
                ->iconClass('text-gray-500')
                ->title('View all Contact Us Messages')
                ->subtitle('Open the index page to see everything')
                ->actions(fn () => [
                        // tweak this URL to match your Nova path if needed
                    MenuItem::externalLink('View All Messages', '/app/resources/contact-uses'),
                ]);

        foreach ($contacts as $contact) {
            $name = trim(($contact->first_name ?? '') . ' ' . ($contact->last_name ?? ''));

            $rows[] = MetricTableRow::make()
                ->icon('mail')
                ->iconClass('text-green-500')
                ->title($name !== '' ? $name : ($contact->email ?? 'Unknown'))
                ->subtitle(($contact->email ?? '') . '  •  ' . optional($contact->created_at)->format('Y-m-d H:i'))
                ->actions(fn () => [
                    MenuItem::externalLink('View Message', "/app/resources/contact-uses/{$contact->id}"),
                ]);
        }

        return $rows;
    }
  
    /**
     * Determine the amount of time the results of the metric should be cached.
     */
    public function cacheFor(): DateTimeInterface|null
    {
        // return now()->addMinutes(5);

        return null;
    }
}
