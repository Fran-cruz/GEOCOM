<?php

namespace App\Http\Requests;

use App\Support\FechaHonduras;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class FiltrosReporte extends FormRequest
{
    private const MAX_DIAS = 366;

    public function rules(): array
    {
        return [
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($this->filled('desde') ? ['after_or_equal:desde'] : [])],
            'conductor_id' => 'nullable|integer|min:1',
            'gasolinera_id' => 'nullable|integer|min:1',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->desde()->diffInDays($this->hasta(), false) >= self::MAX_DIAS) {
                $validator->errors()->add('hasta', 'El periodo del reporte no puede superar 366 días.');
            }
        }];
    }

    protected function passedValidation(): void
    {
        $this->merge([
            'desde' => $this->desde()->toDateString(),
            'hasta' => $this->hasta()->toDateString(),
        ]);
    }

    private function desde(): Carbon
    {
        if ($this->filled('desde')) {
            return Carbon::parse($this->input('desde'), FechaHonduras::ZONA);
        }

        return $this->hasta()->subDays(self::MAX_DIAS - 1);
    }

    private function hasta(): Carbon
    {
        if ($this->filled('hasta')) {
            return Carbon::parse($this->input('hasta'), FechaHonduras::ZONA);
        }

        return $this->filled('desde')
            ? Carbon::parse($this->input('desde'), FechaHonduras::ZONA)->addDays(self::MAX_DIAS - 1)->min(Carbon::today(FechaHonduras::ZONA)->max($this->desde()))
            : Carbon::today(FechaHonduras::ZONA);
    }
}
