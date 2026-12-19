<?php

namespace App\Http\Requests;

use App\Services\PlatformSettingsService;
use App\Support\YearLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class RegisterRequest extends FormRequest
{
    public function authorize(PlatformSettingsService $settings): bool
    {
        if (! $settings->get('registration_open', true)) {
            throw ValidationException::withMessages([
                'personal_email' => 'Student registration is currently closed.',
            ]);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $yearLevel = YearLevel::normalize($this->input('year_level'));

        $normalized = [
            'personal_email' => strtolower(trim((string) $this->input('personal_email'))),
        ];

        if ($yearLevel !== null) {
            $normalized['year_level'] = $yearLevel;
        }

        $this->merge($normalized);
    }

    public function rules(PlatformSettingsService $settings): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'personal_email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:users,personal_email',
                function (string $attribute, mixed $value, \Closure $fail) use ($settings): void {
                    if (! $settings->emailDomainAllowed('student', (string) $value)) {
                        $fail('This email domain is not approved for student registration.');
                    }
                },
            ],
            'year_level' => ['bail', 'required', 'string', 'max:30', Rule::in(YearLevel::options())],
            'student_id' => ['required', 'string', 'max:100', 'unique:users,student_id'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'terms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'year_level.required' => YearLevel::VALIDATION_MESSAGE,
            'year_level.string' => YearLevel::VALIDATION_MESSAGE,
            'year_level.max' => YearLevel::VALIDATION_MESSAGE,
            'year_level.in' => YearLevel::VALIDATION_MESSAGE,
            'terms.accepted' => 'You must agree to the User Agreement before continuing.',
        ];
    }
}
