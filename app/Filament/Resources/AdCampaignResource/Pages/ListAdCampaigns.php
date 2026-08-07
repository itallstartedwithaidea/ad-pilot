<?php

namespace App\Filament\Resources\AdCampaignResource\Pages;

use App\Domain\Ads\Jobs\CheckAdBudgetGuardrailsJob;
use App\Domain\Ads\Jobs\SyncAdCampaignMetricsJob;
use App\Filament\Resources\AdCampaignResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListAdCampaigns extends ListRecords
{
    protected static string $resource = AdCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('run_guardrails_now')
                ->label('Run Budget Guardrails Now')
                ->icon('heroicon-o-shield-check')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Run Autonomous Budget Guardrails')
                ->modalDescription('Runs synchronously so statuses update immediately in demo mode.')
                ->action(function (): void {
                    try {
                        CheckAdBudgetGuardrailsJob::dispatchSync(Auth::id());

                        Notification::make()
                            ->title('Budget Guardrails Executed')
                            ->body('Underperforming campaigns (if any) were paused. Refreshing table…')
                            ->success()
                            ->send();

                        $this->resetTable();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Guardrails Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Actions\Action::make('sync_metrics_now')
                ->label('Sync Metrics Now')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    try {
                        SyncAdCampaignMetricsJob::dispatchSync(Auth::id());

                        Notification::make()
                            ->title('Metrics Synced')
                            ->body('Campaign metrics updated immediately.')
                            ->success()
                            ->send();

                        $this->resetTable();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Metrics Sync Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            Actions\CreateAction::make(),
        ];
    }
}
