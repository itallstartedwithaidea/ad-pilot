<?php

namespace App\Filament\Resources\AdCampaignResource\Pages;

use App\Filament\Resources\AdCampaignResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Throwable;

class EditAdCampaign extends EditRecord
{
    protected static string $resource = AdCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        if (! $this->record->wasChanged('status')) {
            return;
        }

        try {
            AdCampaignResource::syncCampaignStatusToPlatform(
                $this->record->fresh(),
                strtoupper((string) $this->record->status)
            );
        } catch (Throwable $e) {
            Notification::make()
                ->title('Platform Sync Failed')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
