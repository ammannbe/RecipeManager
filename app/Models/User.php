<?php

namespace App\Models;

use App\Announcements\Announcements;
use App\Auth\OidcAvatar;
use App\Entitlements\Entitlements;
use App\Traits\Searchable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasName, MustVerifyEmail, OAuthenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPushSubscriptions;
    use Notifiable;
    use Searchable;
    use SoftDeletes;

    protected $fillable = [
        'email',
        'locale',
        'email_verified_at',
        'password',
        'admin',
        'ai_enabled',
        'announcement_emails',
    ];

    protected $hidden = [
        'email_verified_at',
        'password',
        'remember_token',
        'avatar_url',
    ];

    protected $attributes = [
        'ai_enabled' => true,
        'announcement_emails' => Announcements::EMAILS_MAINTENANCE,
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'oidc_nudge_dismissed_at' => 'datetime',
        'last_login_at' => 'datetime',
        'password' => 'hashed',
        'ai_enabled' => 'boolean',
    ];

    protected $with = [
        'author',
    ];

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * Cookbooks shared with this user by someone else.
     *
     * @return BelongsToMany<Cookbook, $this, CookbookMembership>
     */
    public function sharedCookbooks(): BelongsToMany
    {
        return $this->belongsToMany(Cookbook::class, 'cookbook_user')
            ->using(CookbookMembership::class)
            ->withPivot(CookbookMembership::GRANTS)
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Household, $this, HouseholdMembership>
     */
    public function households(): BelongsToMany
    {
        return $this->belongsToMany(Household::class, 'household_user')
            ->using(HouseholdMembership::class)
            ->withPivot(['role', 'joined_at']);
    }

    /**
     * Signs in through the OpenID Connect provider only (see App\Auth\OidcAccount).
     */
    public function isLinkedToOidc(): bool
    {
        return $this->oidc_sub !== null;
    }

    /**
     * Profile picture from the OIDC provider (set on every OIDC sign-in, never through forms). Checked again
     * against the current issuer host, so changing AUTH_OIDC_ISSUER never shows an old picture of another host.
     */
    public function avatarUrl(): ?string
    {
        return $this->isLinkedToOidc() ? OidcAvatar::accept($this->avatar_url) : null;
    }

    /**
     * User menu and account widget; without a picture Filament shows the initials (the default avatar provider).
     */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatarUrl();
    }

    /**
     * Accounts without password (linked to the OIDC login) return an empty string: Laravel's SessionGuard
     * refuses remember-me cookies of users whose password is not a string, so they were signed out
     * whenever the session expired. Their cookies carry the hash of an empty password already, and
     * Hash::check() never accepts an empty hash, so this does not allow a login without password.
     */
    public function getAuthPassword(): string
    {
        return $this->password ?? '';
    }

    /**
     * Last entitlements snapshot of the AccountManager (linked users only).
     *
     * @return HasOne<UserEntitlement, $this>
     */
    public function entitlement(): HasOne
    {
        return $this->hasOne(UserEntitlement::class);
    }

    /**
     * Admin rights: users.admin, or the AccountManager's admin flag for linked users with
     * AUTH_ADMIN_SOURCE=account-manager (App\Entitlements\Entitlements). Never check users.admin directly.
     */
    public function isAdmin(): bool
    {
        return Entitlements::isAdmin($this);
    }

    /**
     * Admins in queries, same rules as isAdmin().
     *
     * @param  Builder<User>  $query
     */
    public function scopeAdmins(Builder $query): void
    {
        if (! Entitlements::adminFromAccountManager()) {
            $query->where('admin', true);

            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $local) => $local->whereNull('oidc_sub')->where('admin', true))
            ->orWhere(fn (Builder $linked) => $linked->whereNotNull('oidc_sub')->whereHas('entitlement', fn (Builder $entitlement) => $entitlement
                ->where('status', Entitlements::ACTIVE)
                ->where('admin', true))));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getFilamentName(): string
    {
        $name = (string) $this->author->name;

        return $name !== '' ? $name : (string) ($this->email ?? 'User');
    }

    /**
     * @return HasMany<AiUsage, $this>
     */
    public function aiUsages(): HasMany
    {
        return $this->hasMany(AiUsage::class);
    }
}
