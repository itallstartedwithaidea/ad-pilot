<?php

namespace App\Filament\Resources\AdRecommendationResource\Pages;

use App\Domain\Ads\Models\AdRecommendation;
use App\Domain\Ads\Services\ApplyAdRecommendationService;
use App\Filament\Resources\AdRecommendationResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Throwable;

class ViewAdRecommendation extends ViewRecord
{
    protected static string $resource = AdRecommendationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('apply_recommendation')
                ->label('Apply Recommendation')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => strtoupper((string) $this->record->status) === 'PENDING')
                ->requiresConfirmation()
                ->modalDescription('May pause the campaign or update budget via AdDriver when recommendation intent is detected.')
                ->action(function (ApplyAdRecommendationService $service): void {
                    try {
                        /** @var AdRecommendation $record */
                        $record = $this->record;
                        $result = $service->apply($record);

                        Notification::make()
                            ->title('Recommendation Applied')
                            ->body(implode(' ', $result['actions']))
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Apply Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
