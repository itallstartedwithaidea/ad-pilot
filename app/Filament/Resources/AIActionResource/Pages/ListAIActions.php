<?php

namespace App\Filament\Resources\AIActionResource\Pages;

use App\Domain\AI\Jobs\GenerateAIContentJob;
use App\Domain\Subscription\Exceptions\QuotaExceededException;
use App\Domain\Subscription\Services\QuotaService;
use App\Filament\Resources\AIActionResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListAIActions extends ListRecords
{
    protected static string $resource = AIActionResource::class;

    protected function getHeaderActions(): array
    {
        $user = Auth::user();
        $remaining = $user ? app(QuotaService::class)->remainingActions($user) : 0;

        return [
            Action::make('generate_action')
                ->label('Generate AI Post')
                ->icon('heroicon-m-sparkles')
                ->color('primary')
                ->modalHeading('Generate New Social Media Post with AI')
                ->modalDescription("Remaining this month: {$remaining} actions")
                ->form([
                    Select::make('platform')
                        ->label('Target Platform')
                        ->options([
                            'linkedin' => 'LinkedIn',
                            'x' => 'X (Thread / Tweet)',
                            'youtube' => 'YouTube (Title & Description)',
                        ])
                        ->default('linkedin')
                        ->required(),

                    Select::make('tone')
                        ->label('Tone')
                        ->options([
                            'professional' => 'Professional',
                            'casual' => 'Casual',
                            'inspirational' => 'Inspirational',
                            'growth' => 'Growth',
                        ])
                        ->default('professional')
                        ->required(),

                    Textarea::make('prompt')
                        ->label('What would you like to post about?')
                        ->placeholder('e.g., Explain the importance of Laravel Horizon for queue management in SaaS...')
                        ->rows(4)
                        ->required(),

                    TextInput::make('media_url')
                        ->label('Media URL (optional image / video)')
                        ->url()
                        ->placeholder('https://cdn.example.com/creative.jpg'),
                ])
                ->action(function (array $data, QuotaService $quotaService): void {
                    $user = Auth::user();

                    try {
                        $quotaService->ensureUserCanGenerateAI($user);
                    } catch (QuotaExceededException $e) {
                        Notification::make()
                            ->title('Quota Exceeded')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    GenerateAIContentJob::dispatch(
                        userId: $user->id,
                        platform: $data['platform'],
                        prompt: $data['prompt'],
                        tone: $data['tone'],
                        mediaUrl: filled($data['media_url'] ?? null) ? $data['media_url'] : null,
                    );

                    Notification::make()
                        ->title('Processing in background…')
                        ->body('AI content generation has been queued to Horizon. Refresh this page shortly.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
