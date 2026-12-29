<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire\Forms;

use App\Modules\Access\Data\UserData;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

class UserForm extends Form
{
    /**
     * A quién se está editando. Lo fija `mount()` y nadie más.
     *
     * Livewire hidrata toda propiedad pública con lo que mande el navegador, y
     * de ella depende a quién se le perdona tener el correo ya ocupado (R57).
     * `#[Locked]` no estorba a `fill()`, que corre en el servidor.
     */
    #[Locked]
    public ?int $id = null;

    public string $username = '';

    public string $email = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $role = null;

    public bool $is_active = true;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->id)->withoutTrashed()],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->id)->withoutTrashed()],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => $this->id ? ['nullable', 'string', 'min:8', 'confirmed'] : ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['nullable', 'string'],
            'role' => ['nullable', 'string', 'exists:roles,name'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Tras `validate()`. La contraseña vacía es «la misma de antes».
     *
     * @param  array<string, string|null>  $permissions  Los que no le da su rol, y hasta qué día.
     */
    public function toData(array $permissions, ?UploadedFile $photo): UserData
    {
        return new UserData(
            username: $this->username,
            email: $this->email,
            first_name: $this->first_name,
            last_name: $this->last_name,
            is_active: $this->is_active,
            password: $this->password === '' ? null : $this->password,
            role: $this->role ?: null,
            permissions: $permissions,
            photo: $photo,
        );
    }
}
