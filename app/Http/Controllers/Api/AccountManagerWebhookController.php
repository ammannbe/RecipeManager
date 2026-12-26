<?php

namespace App\Http\Controllers\Api;

use App\Announcements\Announcements;
use App\Entitlements\AccountManagerEntitlements;
use App\Entitlements\Entitlements;
use App\Households\AccountManagerClient;
use App\Households\AccountManagerHouseholds;
use App\Households\AccountManagerUsers;
use App\Http\Controllers\Controller;
use App\Jobs\ApplyAccountManagerEvent;
use App\Jobs\DeleteAccountManagerUser;
use App\Jobs\SyncAccountManagerAnnouncements;
use App\Models\AccountManagerWebhookEvent;
use App\Models\User;
use App\Services\UserDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use JsonException;
use Throwable;

/**
 * Events of the AccountManager (contract: AccountManager docs/HOUSEHOLDS-API.md, section 4, and
 * docs/ENTITLEMENTS-API.md, section 5): signed with HMAC-SHA256 over "{timestamp}.{body}", at most
 * 300 seconds old, accepted once per event_id. Household events (HOUSEHOLDS_DRIVER=account-manager)
 * and user.deleted are applied by queued jobs, entitlements.changed (ENTITLEMENTS_DRIVER or
 * AUTH_ADMIN_SOURCE=account-manager) right away. announcements.changed (ANNOUNCEMENTS_DRIVER=account-manager,
 * docs/ANNOUNCEMENTS-API.md section 4) is only a trigger for the queued sync. app_user.deleted (a moderator deletes a
 * reported local user without OIDC link, known to the AccountManager through ACCOUNT_MANAGER_REPORT_USERS) is applied
 * synchronously and answered with a result (deleteAppUser()).
 */
class AccountManagerWebhookController extends Controller
{
    public const TOLERANCE = 300;

    public const ANNOUNCEMENTS_CHANGED = 'announcements.changed';

    public const APP_USER_DELETED = 'app_user.deleted';

    public function __invoke(Request $request, AccountManagerEntitlements $entitlements, UserDeletion $deletion): Response|JsonResponse
    {
        // Nothing from the AccountManager in use (local drivers or not configured): it should not send here.
        abort_unless(self::enabled(), 404);

        $body = $request->getContent();

        abort_unless(self::verify(
            (string) config('households.account_manager.secret'),
            (string) $request->header('X-Account-Manager-Timestamp'),
            $body,
            (string) $request->header('X-Account-Manager-Signature'),
        ), 401);

        try {
            $event = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }

        /** @var array{event_id: string, type: string, data?: array<string, mixed>|null} $event */
        $event = Validator::make(is_array($event) ? $event : [], [
            'event_id' => ['required', 'uuid'],
            'type' => ['required', 'string', 'max:100'],
            'data' => ['nullable', 'array'],
        ])->validate();

        $data = $event['data'] ?? [];

        if (isset($data['household'])) {
            if (! AccountManagerHouseholds::enabled()) {
                return response()->noContent();
            }

            $snapshot = AccountManagerClient::validSnapshot($data['household']);

            if ($this->accept($event)) {
                ApplyAccountManagerEvent::dispatch($event['type'], $snapshot);
            }

            return response()->noContent();
        }

        if ($event['type'] === AccountManagerEntitlements::CHANGED && isset($data['entitlements'])) {
            if (! Entitlements::syncEnabled()) {
                return response()->noContent();
            }

            $snapshot = AccountManagerClient::validEntitlements($data['entitlements']);

            // Applied right away (only the database); a failure rolls back the event, so the AccountManager retries.
            DB::transaction(function () use ($event, $snapshot, $entitlements): void {
                if ($this->accept($event)) {
                    $entitlements->handleChanged($snapshot);
                }
            });

            return response()->noContent();
        }

        if ($event['type'] === self::APP_USER_DELETED) {
            return $this->deleteAppUser($event, $data, $deletion);
        }

        if ($event['type'] === AccountManagerEntitlements::USER_DELETED) {
            /** @var array{user: array{sub: string}} $deleted */
            $deleted = Validator::make($data, ['user.sub' => ['required', 'string', 'max:255']])->validate();

            if ($this->accept($event)) {
                DeleteAccountManagerUser::dispatch($deleted['user']['sub'], self::sharedContent($data));
            }

            return response()->noContent();
        }

        if ($event['type'] === self::ANNOUNCEMENTS_CHANGED) {
            if (Announcements::enabled() && $this->accept($event)) {
                SyncAccountManagerAnnouncements::dispatch();
            }

            return response()->noContent();
        }

        // Unknown types (later extensions) are acknowledged.
        return response()->noContent();
    }

    /**
     * Mirrored households, stored entitlements, mirrored announcements, reported users or any combination.
     */
    public static function enabled(): bool
    {
        return AccountManagerHouseholds::enabled() || Entitlements::syncEnabled() || Announcements::enabled()
            || AccountManagerUsers::enabled();
    }

    /**
     * The optional choice of the deleting admin or moderator (`shared_content`: transfer|delete); missing, unknown or
     * non-string values = no choice (UserDeletion::mode(): USER_DELETION_SHARED_HANDOVER).
     *
     * @param  array<string, mixed>  $data
     */
    private static function sharedContent(array $data): ?string
    {
        return is_string($data['shared_content'] ?? null) ? $data['shared_content'] : null;
    }

    /**
     * app_user.deleted: deletes the local user with this id for good like user.deleted (UserDeletion, shared cookbooks
     * by `shared_content`), synchronously; a user in the trash is deleted for good too. 200 {"result": "deleted"|
     * "not_found"} (a repeated event_id never deletes again), 409 {"result": "refused", "reason": …} checked in this
     * order: "mismatch" (the given e-mail is not the user's), "linked" (OIDC link: user.deleted of the person),
     * "protected" (admins: an unlinked admin is the emergency access, and so the last admin always stays).
     *
     * @param  array{event_id: string, type: string}  $event
     * @param  array<string, mixed>  $data
     */
    private function deleteAppUser(array $event, array $data, UserDeletion $deletion): JsonResponse
    {
        /** @var array{user: array{external_id: string, email?: string|null}} $valid */
        $valid = Validator::make($data, [
            'user' => ['required', 'array'],
            'user.external_id' => ['required', 'string', 'max:255'],
            'user.email' => ['nullable', 'string', 'max:255'],
        ])->validate();

        // Claimed first, so two deliveries of one event never both delete.
        if (! $this->accept($event)) {
            return response()->json(['result' => 'not_found']);
        }

        try {
            $id = $valid['user']['external_id'];
            $user = ctype_digit($id) ? User::withTrashed()->find((int) $id) : null;

            if ($user === null) {
                return response()->json(['result' => 'not_found']);
            }

            $reason = self::refusal($user, $valid['user']['email'] ?? null);

            if ($reason !== null) {
                $this->release($event);

                return response()->json(['result' => 'refused', 'reason' => $reason], 409);
            }

            $deletion->delete($user, self::sharedContent($data));
        } catch (Throwable $exception) {
            $this->release($event);

            throw $exception;
        }

        Log::info('Deleted a local user on request of the AccountManager (app_user.deleted).', [
            'user_id' => $user->getKey(),
            'event_id' => strtolower($event['event_id']),
            'shared_content' => UserDeletion::mode(self::sharedContent($data)),
        ]);

        return response()->json(['result' => 'deleted']);
    }

    private static function refusal(User $user, ?string $email): ?string
    {
        return match (true) {
            $email !== null && mb_strtolower(trim($email)) !== mb_strtolower(trim((string) $user->email)) => 'mismatch',
            $user->isLinkedToOidc() => 'linked',
            $user->isAdmin() => 'protected',
            default => null,
        };
    }

    /**
     * True the first time an event_id arrives.
     *
     * @param  array{event_id: string, type: string}  $event
     */
    private function accept(array $event): bool
    {
        return AccountManagerWebhookEvent::query()->insertOrIgnore([
            'event_id' => strtolower($event['event_id']),
            'type' => $event['type'],
            'created_at' => now(),
        ]) > 0;
    }

    /**
     * Forgets a claimed event_id (refused or failed), so a later delivery is decided again.
     *
     * @param  array{event_id: string}  $event
     */
    private function release(array $event): void
    {
        AccountManagerWebhookEvent::query()->where('event_id', strtolower($event['event_id']))->delete();
    }

    public static function verify(string $secret, string $timestamp, string $body, string $signature): bool
    {
        if ($secret === '' || ! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature);
    }
}
