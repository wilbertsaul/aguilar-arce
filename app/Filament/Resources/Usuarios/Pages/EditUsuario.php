<?php

namespace App\Filament\Resources\Usuarios\Pages;

use App\Filament\Resources\Usuarios\UsuarioResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Hash;

class EditUsuario extends EditRecord
{
    protected static string $resource = UsuarioResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $this->pendingRoles = $data['roles'] ?? null;
        $this->pendingPerms = $data['permissions'] ?? null;
        unset($data['roles'], $data['permissions']);

        return $data;
    }

    protected ?array $pendingRoles = null;
    protected ?array $pendingPerms = null;

    protected function afterSave(): void
    {
        $record = $this->record;
        if (is_array($this->pendingRoles)) {
            $record->syncRoles($this->pendingRoles);
        }
        if (is_array($this->pendingPerms)) {
            $record->syncPermissions($this->pendingPerms);
        }
    }
}
