<?php

namespace App\Jobs;

use App\Entitlements\AccountManagerEntitlements;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Webhook user.deleted of the AccountManager (docs/ENTITLEMENTS-API.md 5.2): deletes the local user
 * with this subject and their private contents (queued, so the webhook answers fast). $sharedContent is the
 * optional `shared_content` of the event (transfer|delete, see UserDeletion::mode()); null = the app setting.
 */
class DeleteAccountManagerUser implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $sub, public ?string $sharedContent = null) {}

    public function handle(AccountManagerEntitlements $entitlements): void
    {
        $entitlements->handleDeleted($this->sub, $this->sharedContent);
    }
}
