<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class InstallAfipCertificateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'certificate' => ['nullable', 'required_without:certificate_file', 'string', 'max:20000'],
            'certificate_file' => ['nullable', 'file', 'max:64'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'certificate.required_without' => 'Pegá el certificado o subí el archivo que descargaste de ARCA.',
            'certificate.max' => 'El texto es demasiado largo para ser un certificado.',
            'certificate_file.max' => 'El archivo es demasiado grande para ser un certificado.',
        ];
    }

    public function certificate(): string
    {
        return $this->file('certificate_file')?->get() ?? $this->validated('certificate');
    }
}
