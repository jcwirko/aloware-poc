<?php

namespace App\Http\Requests\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => [
                'bail',
                'required',
                'string',
                'date_format:Y-m-d',
                'after_or_equal:'.CarbonImmutable::now(config('booking.timezone'))->toDateString(),
            ],
        ];
    }
}
