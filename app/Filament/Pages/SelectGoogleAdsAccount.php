<?php

namespace App\Filament\Pages;

use App\Domain\Shared\Scopes\TenantScope;
use App\Domain\Social\Exceptions\SocialOAuthException;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Social\Services\GoogleOAuthService;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class SelectGoogleAdsAccount extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Select Google Ads Account';

    protected static ?string $title = 'Select Google Ads Customer ID';

    protected static ?string $slug = 'google-ads/select-account';

    protected static ?int $navigationSort = 11;

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.select-google-ads-account';

    public ?array $data = [];

    public ?int $accountId = null;

    /** @var list<string> */
    public array $customerIds = [];

    public function mount(): void
    {
        if ($success = session()->pull('success')) {
            Notification::make()->title('Success')->body($success)->success()->send();
        }

        if ($error = session()->pull('error')) {
            Notification::make()->title('Error')->body($error)->danger()->send();
        }

        $this->accountId = session('google_ads_pending_account_id');
        $this->customerIds = session('google_ads_customer_ids', []);

        if (! $this->accountId) {
            $pending = ConnectedAccount::query()
                ->where('platform', 'google_ads')
                ->where('user_id', Auth::id())
                ->get()
                ->first(fn (ConnectedAccount $account): bool => (bool) ($account->meta_data['pending_customer_selection'] ?? false));

            if ($pending) {
                $this->accountId = $pending->id;
                $this->customerIds = $pending->meta_data['accessible_customer_ids'] ?? [];
            }
        }

        if (! $this->accountId) {
            $this->redirect('/admin/connected-accounts');

            return;
        }

        $this->form->fill([
            'customer_id' => $this->customerIds[0] ?? null,
            'manual_customer_id' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        $options = collect($this->customerIds)
            ->mapWithKeys(fn (string $id): array => [$id => $this->formatCustomerId($id)])
            ->all();

        return $form
            ->schema([
                Radio::make('customer_id')
                    ->label('Accessible Google Ads accounts')
                    ->options($options)
                    ->visible(fn (): bool => $options !== [])
                    ->helperText('Pick the customer your campaigns should sync against.'),

                TextInput::make('manual_customer_id')
                    ->label('Or enter Customer ID manually')
                    ->placeholder('1234567890')
                    ->helperText('Digits only (dashes optional). Required if the list is empty.')
                    ->required(fn (): bool => $options === []),
            ])
            ->statePath('data');
    }

    protected function getForms(): array
    {
        return [
            'form',
        ];
    }

    public function save(GoogleOAuthService $oauthService): void
    {
        $state = $this->form->getState();
        $selected = $state['customer_id'] ?? null;
        $manual = $state['manual_customer_id'] ?? null;
        $customerId = filled($selected) ? $selected : $manual;

        if (! filled($customerId)) {
            Notification::make()
                ->title('Customer ID required')
                ->body('Select an account or enter a Customer ID.')
                ->danger()
                ->send();

            return;
        }

        $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)
            ->where('user_id', Auth::id())
            ->whereKey($this->accountId)
            ->firstOrFail();

        try {
            $account = $oauthService->bindCustomerId($account, (string) $customerId);
        } catch (SocialOAuthException $e) {
            Notification::make()
                ->title('Could not save Customer ID')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        session()->forget(['google_ads_pending_account_id', 'google_ads_customer_ids']);

        Notification::make()
            ->title('Google Ads account ready')
            ->body("Customer {$account->platform_account_id} is now linked.")
            ->success()
            ->send();

        $this->redirect('/admin/connected-accounts');
    }

    public function refreshList(GoogleOAuthService $oauthService): void
    {
        $account = ConnectedAccount::withoutGlobalScope(TenantScope::class)
            ->where('user_id', Auth::id())
            ->whereKey($this->accountId)
            ->firstOrFail();

        $this->customerIds = $oauthService->refreshAccessibleCustomers($account);
        session(['google_ads_customer_ids' => $this->customerIds]);

        $this->form->fill([
            'customer_id' => $this->customerIds[0] ?? null,
            'manual_customer_id' => null,
        ]);

        Notification::make()
            ->title('Customer list refreshed')
            ->body(count($this->customerIds).' account(s) found.')
            ->success()
            ->send();
    }

    private function formatCustomerId(string $id): string
    {
        $digits = preg_replace('/\D+/', '', $id) ?? $id;

        if (strlen($digits) === 10) {
            return substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6);
        }

        return $digits;
    }
}
