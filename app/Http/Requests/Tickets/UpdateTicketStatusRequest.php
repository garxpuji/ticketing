<?php

declare(strict_types=1);

namespace App\Http\Requests\Tickets;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $requiresLocation = $this->user()->role === UserRole::Technician->value
            && $this->input('status') === TicketStatus::Close->value;

        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'latitude' => [Rule::excludeIf(!$requiresLocation), 'required', 'numeric', 'between:-90,90'],
            'longitude' => [Rule::excludeIf(!$requiresLocation), 'required', 'numeric', 'between:-180,180'],
            'remark' => ['required', 'string', 'max:15000'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Bagikan lokasi pelanggan sebelum menutup tiket.',
            'longitude.required' => 'Bagikan lokasi pelanggan sebelum menutup tiket.',
            'latitude.numeric' => 'Koordinat tidak valid. Ambil ulang lokasi.',
            'longitude.numeric' => 'Koordinat tidak valid. Ambil ulang lokasi.',
            'latitude.between' => 'Koordinat tidak valid. Ambil ulang lokasi.',
            'longitude.between' => 'Koordinat tidak valid. Ambil ulang lokasi.',
            'remark.required' => 'Isi catatan penanganan.',
        ];
    }
}
