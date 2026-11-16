<?php

namespace App\Http\Requests\Garage;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Invitation ou modification d'un employé par le propriétaire (cahier M11). */
class EmployeRequest extends FormRequest
{
    public const LIBELLES = ['name' => 'nom', 'email' => 'courriel', 'receives_emails' => 'avis par courriel'];

    public function authorize(): bool
    {
        return $this->user('garage')?->can('employes') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim(preg_replace('/\s+/u', ' ', $this->input('name'))) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'droits' => array_values(array_filter((array) $this->input('droits', []), 'is_string')),
            'receives_emails' => $this->boolean('receives_emails'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User|null $employe */
        $employe = $this->route('employe');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($employe?->id)],
            'droits' => ['array'],
            'droits.*' => [Rule::enum(Permission::class)],
            'receives_emails' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return self::LIBELLES + ['droits' => 'droits', 'droits.*' => 'droit'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.unique' => 'Ce courriel est déjà celui d\'un membre de l\'équipe.'];
    }

    /** @return list<Permission> */
    public function droitsCoches(): array
    {
        return array_values(array_unique(array_map(fn (string $v) => Permission::from($v), $this->validated('droits', [])), SORT_REGULAR));
    }
}
