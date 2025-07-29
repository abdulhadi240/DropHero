<?php

namespace App\Http\Requests\FbAdData;

use Illuminate\Foundation\Http\FormRequest;

class StoreFbAdDataRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled by middleware
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'headline' => 'nullable|string|max:1000',
            'primary_text' => 'nullable|string|max:2000',
            'description' => 'nullable|string|max:5000',
            'media_type' => 'nullable|in:image,video,carousel',
            'media_urls' => 'nullable|array',
            'media_urls.*' => 'nullable|url|max:5000',
            'landing_url' => 'nullable|url|max:1000',
            'advertiser_name' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:1000',
            'scraped_data' => 'nullable|array',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'headline.max' => 'The headline cannot exceed 1000 characters.',
            'primary_text.max' => 'The primary text cannot exceed 2000 characters.',
            'description.max' => 'The description cannot exceed 5000 characters.',
            'media_type.in' => 'The media type must be image, video, or carousel.',
            'media_urls.array' => 'The media URLs must be an array.',
            'media_urls.*.url' => 'Each media URL must be a valid URL.',
            'media_urls.*.max' => 'Each media URL cannot exceed 500 characters.',
            'landing_url.url' => 'The landing URL must be a valid URL.',
            'landing_url.max' => 'The landing URL cannot exceed 500 characters.',
            'advertiser_name.max' => 'The advertiser name cannot exceed 255 characters.',
            'source_url.url' => 'The source URL must be a valid URL.',
            'source_url.max' => 'The source URL cannot exceed 500 characters.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Ensure media_urls is always an array
        if ($this->has('media_urls') && !is_array($this->media_urls)) {
            $this->merge([
                'media_urls' => [$this->media_urls]
            ]);
        }

        // Add scraped_at timestamp if not present
        if ($this->has('scraped_data') && is_array($this->scraped_data)) {
            if (!isset($this->scraped_data['scraped_at'])) {
                $this->scraped_data['scraped_at'] = now()->toISOString();
            }
        }
    }
} 