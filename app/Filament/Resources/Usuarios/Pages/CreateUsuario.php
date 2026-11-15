<?php

namespace App\Filament\Resources\Usuarios\Pages;

use App\Filament\Resources\Usuarios\UsuarioResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateUsuario extends CreateRecord
{
    protected static string $resource = UsuarioResource::class;

    protected ?string $plainPassword = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['password'])) {
            $data['password'] = Str::random(12);
        }
        $this->plainPassword = $data['password'];
        $data['password'] = Hash::make($data['password']);
        $data['rol'] = $data['rol'] ?? 'operador';

        // Spatie roles/permissions se sincronizan despues de crear.
        unset($data['roles'], $data['permissions']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $record = $this->record;
        $roles = $this->data['roles'] ?? [];
        $perms = $this->data['permissions'] ?? [];

        if (! empty($roles)) {
            $record->syncRoles($roles);
        } elseif (! empty($record->rol)) {
            $record->syncRoles([$record->rol === 'admin' ? 'admin' : 'operador']);
        }

        if (! empty($perms)) {
            $record->syncPermissions($perms);
        }

        \Filament\Notifications\Notification::make()
            ->title('Usuario creado — envía estas credenciales')
            ->body("Usuario: {$record->email}\nContraseña: {$this->plainPassword}")
            ->success()
            ->persistent()
            ->send();
    }
}
