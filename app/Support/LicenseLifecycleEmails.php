<?php

namespace App\Support;

use App\Models\AccountNotification;
use App\Models\ProductLicense;
use App\Models\ProductLicenseEvent;

final class LicenseLifecycleEmails
{
    private const ACTIONS = [
        'domain.activated' => 'license.activated',
        'suspend' => 'license.suspended',
        'activate' => 'license.resumed',
        'revoke' => 'license.revoked',
        'upgraded' => 'license.upgraded',
        'key.rotated' => 'license.key.rotated',
        'domain.changed' => 'license.domain.changed',
        'support.requested' => 'license.support.submitted',
        'support.approved' => 'license.support.approved',
        'support.rejected' => 'license.support.rejected',
    ];

    public const EVENTS = [
        'license.activated', 'license.suspended', 'license.resumed', 'license.revoked',
        'license.upgraded', 'license.key.rotated', 'license.domain.changed',
        'license.support.submitted', 'license.support.approved', 'license.support.rejected',
    ];

    // Called inside the locked business transaction, after recording the event.
    // Keep legacy in-app notifications and select exactly one email template.
    public static function recorded(ProductLicense $license, ProductLicenseEvent $record, bool $legacyNotification = false): void
    {
        $action = $record->action;
        $event = self::ACTIONS[$action] ?? null;
        if ($event === null || (int) $record->product_license_id !== (int) $license->id) {
            return;
        }

        $legacy = match ($action) {
            'suspend', 'activate', 'revoke' => [
                'license.status.changed', 'Product license updated',
                'Your product license status was changed to '.$action.'. Review its details in My Licenses.',
            ],
            'upgraded' => [
                'license.status.changed', 'License tier upgraded',
                'Your product license was manually upgraded to Extended by an administrator.',
            ],
            'key.rotated' => [
                'license.status.changed', 'License key rotated',
                'Your previous installation key has been invalidated. Retrieve the replacement from My Licenses.',
            ],
            'support.approved', 'support.rejected' => [
                'license.support.reviewed', 'Product support renewal '.($action === 'support.approved' ? 'approved' : 'rejected'),
                $action === 'support.approved'
                    ? 'Your requested product support period has been granted.'
                    : 'Your support renewal request was not approved. Review your licenses.',
            ],
            default => null,
        };

        $path = route('account.licenses.index', absolute: false);
        if ($legacyNotification && $legacy !== null) {
            [$legacyEvent, $title, $message] = $legacy;
            // An explicit enable of the specific template selects it; otherwise
            // keep the old template, including its saved status and custom copy.
            $selected = (EmailOutbox::template($event)['enabled'] ?? false) ? $event : $legacyEvent;
            AccountNotification::deliver((int) $license->user_id, $legacyEvent, $title, $message, $path, $selected);

            return;
        }

        // No private domain, license key, key prefix, review reason, file path,
        // or installer credential is copied from the event or license.
        EmailOutbox::queue($event, (int) $license->user_id, 'license-event-'.$record->id, [], $path);
    }
}
