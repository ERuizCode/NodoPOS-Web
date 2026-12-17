<?php

namespace App\Http\Requests\Api;

class PairDeviceRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'size:8'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
