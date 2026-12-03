<?php

namespace App\Filament\Resources\Drivers\Pages;

use App\Filament\Resources\Drivers\DriverResource;
use Filament\Resources\Pages\EditRecord;

class EditDriver extends EditRecord
{
    protected static string $resource = DriverResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['status'] ?? null) === 'approved' && ! $this->record->approved_at) {
            $this->record->approved_at = now();
        }
        if (($data['status'] ?? null) !== 'approved') {
            $this->record->is_online = false;
        }

        return $data;
    }
}
