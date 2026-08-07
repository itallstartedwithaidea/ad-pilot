<?php

namespace App\Models;

use App\Domain\AI\Models\AIAction;
use App\Domain\Ads\Models\AdCampaign;
use App\Domain\Analytics\Models\AIReport;
use App\Domain\Social\Models\ConnectedAccount;
use App\Domain\Subscription\Enums\PlanTier;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'plan_tier', 'is_banned', 'is_admin'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'plan_tier' => PlanTier::class,
            'is_banned' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Do not require email verification here. Filament's emailVerification()
        // middleware redirects unverified users to the prompt; returning false
        // would 403 after register/login instead.
        return ! $this->is_banned;
    }

    public function connectedAccounts(): HasMany
    {
        return $this->hasMany(ConnectedAccount::class);
    }

    public function aiActions(): HasMany
    {
        return $this->hasMany(AIAction::class);
    }

    public function aiReports(): HasMany
    {
        return $this->hasMany(AIReport::class);
    }

    public function adCampaigns(): HasMany
    {
        return $this->hasMany(AdCampaign::class);
    }
}
