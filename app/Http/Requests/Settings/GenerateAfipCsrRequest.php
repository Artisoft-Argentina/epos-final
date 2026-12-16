<?php

namespace App\Http\Requests\Settings;

use App\Services\Afip\CertificateService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GenerateAfipCsrRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'tax_id' => preg_replace('/\D/', '', (string) $this->input('tax_id')),
            'holder_tax_id' => preg_replace('/\D/', '', (string) $this->input('holder_tax_id')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cuit = function (string $attribute, mixed $value, Closure $fail): void {
            if (! CertificateService::isValidCuit((string) $value)) {
                $fail('El CUIT no es válido.');
            }
        };

        return [
            'environment' => ['required', 'in:homologacion,production'],
            'tax_id' => ['required', $cuit],
            'holder_tax_id' => ['required', $cuit, function (string $attribute, mixed $value, Closure $fail): void {
                // WSASS solo admite personas físicas (CUIT 20, 23, 24, 25, 26 o 27).
                if ($this->input('environment') === 'homologacion' && ! str_starts_with((string) $value, '2')) {
                    $fail('En homologación, el titular tiene que ser una persona física.');
                }
            }],
            'business_name' => ['required', 'string', 'max:64'],
            'alias' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'environment.*' => 'Elegí el ambiente.',
            'tax_id.required' => 'Ingresá el CUIT de la empresa.',
            'holder_tax_id.required' => 'Ingresá el CUIT del titular del certificado.',
            'business_name.required' => 'Ingresá la razón social.',
            'business_name.max' => 'La razón social puede tener hasta 64 caracteres.',
            'alias.required' => 'Ingresá un alias.',
            'alias.max' => 'El alias puede tener hasta 30 caracteres.',
            'alias.regex' => 'El alias solo puede tener letras y números, sin espacios.',
        ];
    }
}
