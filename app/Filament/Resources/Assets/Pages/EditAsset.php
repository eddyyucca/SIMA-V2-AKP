<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Resources\Assets\AssetResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use App\Services\AssetService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EditAsset extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), RestoreAction::make(), \App\Filament\Support\PurgeAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (empty($data['serial_number'])) $data['serial_number'] = null;
        return CreateAsset::normalizeOwnership($data);
    }

    /** Simpan data aset; bila status diganti, jalankan lewat AssetService::changeStatus (aturan pemegang, perbaikan, log) dalam satu transaksi. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $status = $data['status'] ?? null;
        $reason = (string) ($data['status_reason'] ?? '');
        unset($data['status'], $data['status_reason']);

        try {
            return DB::transaction(function () use ($record, $data, $status, $reason) {
                $record->update($data);
                if ($status && $status !== $record->status) {
                    app(AssetService::class)->changeStatus($record, $status, $reason);
                    $record->refresh();
                }
                return $record;
            });
        } catch (InvalidArgumentException $e) {
            Notification::make()->title('Perubahan tidak disimpan')->body($e->getMessage())->danger()->send();
            $this->halt();
        }
    }
}
