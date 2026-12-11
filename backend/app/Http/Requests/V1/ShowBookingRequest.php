<?php

namespace App\Http\Requests\V1;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ShowBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return ['booking' => $this->route('booking')];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['booking' => ['bail', 'required', 'integer', 'min:1', 'max:9223372036854775807']];
    }

    protected function failedValidation(Validator $validator): void
    {
        // An out-of-range path ID cannot identify a stored resource.
        throw new NotFoundHttpException('Booking not found.');
    }
}
