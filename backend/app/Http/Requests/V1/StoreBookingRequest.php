<?php

namespace App\Http\Requests\V1;

use App\Rules\V1\BookableStart;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        $key = $this->header('Idempotency-Key');

        return array_merge(parent::validationData(), [
            'idempotency_key' => is_string($key) ? strtolower($key) : $key,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(BookableStart $start): array
    {
        return [
            'contact_name' => ['bail', 'required', 'string', 'max:255'],
            'contact_email' => ['bail', 'nullable', 'string', 'email', 'max:255'],
            'starts_at' => ['bail', 'required', 'string', $start],
            'idempotency_key' => ['bail', 'required', 'string', 'uuid'],
        ];
    }
}
