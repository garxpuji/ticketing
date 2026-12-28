<?php

declare(strict_types=1);

namespace App\Http\Requests\Tickets;

use Illuminate\Foundation\Http\FormRequest;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // JSON clients may send IDs, phone numbers and coordinates as numbers.
    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn ($value) => is_int($value) || is_float($value) ? (string) $value : $value,
            $this->only(['remote_ticket_id', 'no_services', 'customer_name', 'customer_phone', 'latitude', 'longitude'])
        ));
    }

    /**
     * The TEXT columns hold 65,535 bytes, which is 16,000 characters of any kind.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            // The billing API identifies itself with its key; the web form has to choose.
            'billing_instance_id' => [$this->user() ? 'required' : 'sometimes', 'exists:billing_instances,id'],
            'remote_ticket_id'    => ['nullable', 'string', 'max:100'],
            'no_services'         => ['required', 'string', 'max:100'],
            'customer_name'       => ['required', 'string', 'max:255'],
            'customer_phone'      => ['nullable', 'string', 'max:25'],
            'customer_address'    => ['nullable', 'string', 'max:16000'],
            'latitude'            => ['nullable', 'string', 'max:50'],
            'longitude'           => ['nullable', 'string', 'max:50'],
            'category_name'       => ['nullable', 'string', 'max:100'],
            'technician_group_id' => ['nullable', 'exists:technician_groups,id'],
            'problem_description' => ['required', 'string', 'max:16000'],
            'picture'             => ['nullable', 'string', 'max:255'],
            'created_by_name'     => ['nullable', 'string', 'max:100'],
            'created_by_role'     => ['nullable', 'string', 'max:50'],
        ];
    }
}
