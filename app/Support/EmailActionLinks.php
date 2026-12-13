<?php

namespace App\Support;

use App\Models\AccountNotification;

final class EmailActionLinks
{
    // Static destinations are enforced for actual messages and test messages.
    private const FIXED = [
        'account.created_by_admin' => 'login',
        'account.welcome' => 'account',
        'account.social_sign_in' => 'account.security',
        'account.sign_in' => 'account.security',
        'account.two_factor_changed' => 'account.security',
        'account.password.changed' => 'account.security',
        'account.suspended' => 'support',
        'account.restored' => 'account',
        'account.two_factor.enabled' => 'account.security',
        'account.two_factor.disabled' => 'account.security',
        'account.passkey.added' => 'account.security',
        'account.passkey.removed' => 'account.security',
        'account.profile_verified' => 'account',
        'account.identity.verified' => 'account',
        'account.identity.revoked' => 'account',
        'account.details_changed' => 'account',
        'account.profile_links_changed' => 'account.profile.edit',
        'account.email.verified' => 'account',
        'account.kyc_update' => 'account',
        'account.incomplete_profile' => 'account.profile.edit',
        'account.birthday' => 'home',
        'account.anniversary' => 'account',
        'account.password_expiry' => 'account.security',
        'commerce.abandoned_cart' => 'cart',
        'creator.badge_awarded' => 'account',
        'vault.access.granted' => 'account.downloads',
        'vault.access.revoked' => 'account.downloads',
        'license.issued' => 'account.licenses.index',
        'license.status.changed' => 'account.licenses.index',
        'license.support.reviewed' => 'account.licenses.index',
        'license.activated' => 'account.licenses.index',
        'license.suspended' => 'account.licenses.index',
        'license.resumed' => 'account.licenses.index',
        'license.revoked' => 'account.licenses.index',
        'license.upgraded' => 'account.licenses.index',
        'license.key.rotated' => 'account.licenses.index',
        'license.domain.changed' => 'account.licenses.index',
        'license.support.submitted' => 'account.licenses.index',
        'license.support.approved' => 'account.licenses.index',
        'license.support.rejected' => 'account.licenses.index',
        'creator.application.submitted' => 'creator.apply',
        'creator.application.review_requested' => 'dashboard.creator-applications',
        'creator.application.approved' => 'creator',
        'creator.application.rejected' => 'creator.apply',
    ];

    // Samples have no real record identifiers. Link to an existing collection,
    // never a fabricated receipt, ticket, signed verification or order.
    private const SECTIONS = [
        'commerce.receipt' => ['account.orders.index', 'View orders'],
        'commerce.seller_purchase' => ['studio.orders.index', 'View sales orders'],
        'commerce.unpaid_order' => ['account.orders.index', 'View orders'],
        'commerce.payment.review_requested' => ['dashboard.orders.index', 'Open order review queue'],
        'marketplace.review.requested' => ['dashboard.reviews', 'Open review queue'],
        'marketplace.submission.received' => ['studio.listings', 'View listings'],
        'listing.published' => ['studio.listings', 'View listings'],
        'listing.archived' => ['studio.listings', 'View listings'],
        'listing.reviewed' => ['studio.listings', 'View listings'],
        'job.published' => ['jobs', 'Browse jobs'],
        'job.reviewed' => ['jobs', 'Browse jobs'],
        'job.proposal.received' => ['jobs.mine', 'View my jobs'],
        'job.proposal.decision' => ['jobs.applied', 'View proposals'],
        'job.proposal.submitted' => ['jobs.applied', 'View proposals'],
        'job.proposal.shortlisted' => ['jobs.applied', 'View proposals'],
        'job.proposal.declined' => ['jobs.applied', 'View proposals'],
        'inquiry.customer_message' => ['studio.inquiries', 'View inquiries'],
        'inquiry.freelancer_message' => ['account.inquiries', 'View inquiries'],
        'campaign.listing' => ['marketplace.search', 'Explore marketplace'],
        'campaign.announcement' => ['marketplace.search', 'Explore marketplace'],
        'license.creator.review.requested' => ['dashboard.licenses.index', 'Open License Manager'],
        'license.support.requested' => ['dashboard.licenses.index', 'Open License Manager'],
        'vault.version.reviewed' => ['studio.products.index', 'View products'],
        'support.customer_reply' => ['dashboard.support', 'Open support management'],
        'support.assigned' => ['dashboard.support', 'Open support management'],
        'privacy.request.responded' => ['privacy.index', 'View privacy requests'],
        'detail.comment.received' => ['account.notifications', 'View notifications'],
        'security.alert.detected' => ['security.index', 'Open Security Dashboard'],
        'commerce.bakong.token_alert' => ['dashboard.commerce-operations', 'Open commerce operations'],
    ];

    public static function resolve(?string $event, mixed $path): ?string
    {
        // Verification is delivered by CheckoutVerification using a signed URL.
        // A preview/test must never pretend a non-signed link verifies an account.
        if ($event === EmailTemplates::VERIFY || $event === 'account.password.reset') return null;
        if ($event && in_array(EmailTemplates::defaults($event)['connection'] ?? null, ['not_connected', 'workflow_required'], true)) return null;
        if ($event && InvoiceEventEmails::reserved($event)) {
            $collection = self::routePath('account.invoices.index');
            return $collection !== null && $path === $collection ? $collection : null;
        }
        if ($event && in_array($event, AdministrativeAccountEmails::STATUS_EVENTS, true)) {
            $destination = self::routePath(self::FIXED[$event]);
            return $destination !== null && $path === $destination ? $destination : null;
        }
        if ($event && in_array($event, AccountSecurityEmails::EVENTS, true)) {
            $security = self::routePath('account.security');
            return $security !== null && $path === $security ? $security : null;
        }
        if ($event && isset(self::FIXED[$event])) return self::routePath(self::FIXED[$event]);
        // Preserve the real producer's authorized record path, including query
        // parameters and fragments. Do not substitute a sample collection here.
        if (! is_string($path) || ! AccountNotification::isLocalTarget($path)) return null;
        try {
            // Confirm a registered GET endpoint, without dispatching a request or
            // loading another user's record. Normal authorization still applies.
            $request = \Illuminate\Http\Request::create(rtrim(config('app.url'), '/').$path, 'GET');
            $route = \Illuminate\Support\Facades\Route::getRoutes()->match($request);
            $name = $route->getName();
            if (! $name) return null;
            $name = preg_replace('/^localized\.[a-z]{2}\./', '', $name);
            if ($event === 'commerce.receipt' && ! in_array($name, ['account.orders.receipt', 'account.orders.index'], true)) return null;
            if ($event === 'commerce.seller_purchase' && ! in_array($name, ['studio.orders.show', 'studio.orders.index'], true)) return null;
            if ($event === 'commerce.payment.review_requested' && ! in_array($name, ['dashboard.orders.show', 'dashboard.orders.index'], true)) return null;
            if (in_array($event, OrderPaymentEmails::EVENTS, true) && $event !== 'commerce.payment.review_requested'
                && ! in_array($name, ['account.orders.show', 'account.orders.index'], true)) return null;
            if ($event && in_array($event, SupportTransitionEmails::EVENTS, true) && ! SupportTransitionEmails::routeAllowed($event, $name)) return null;
            if ($event && in_array($event, SupportConversationEmails::EVENTS, true) && ! SupportConversationEmails::routeAllowed($event, $name)) return null;
            if ($event && in_array($event, CollaborationEmails::EVENTS, true) && ! CollaborationEmails::routeAllowed($event, $name)) return null;
            if ($name === 'home' && ! in_array($event, [null, 'campaign.announcement', 'campaign.listing'], true)) return null;
            return $path;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return null;
        }
    }

    private static function routePath(string $name): ?string
    {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, absolute: false) : null;
    }

    private static function section(string $event): ?array
    {
        if (isset(self::SECTIONS[$event])) return self::SECTIONS[$event];
        if (str_starts_with($event, 'contract.')) return ['contracts.index', 'View contracts'];
        if (str_starts_with($event, 'inquiry.') || str_starts_with($event, 'commerce.service.')) return ['account.inquiries', 'View inquiries'];
        if (str_starts_with($event, 'order.tracking.')) return ['account.tracking.index', 'Open project tracking'];
        if (str_starts_with($event, 'support.')) return ['support.tickets', 'View support tickets'];
        if (str_starts_with($event, 'commerce.')) return ['account.orders.index', 'View orders'];
        return null;
    }

    public static function previewPath(string $event): ?string
    {
        // Planned workflows remain disconnected; no invented destinations.
        if (in_array(EmailTemplates::defaults($event)['connection'] ?? null, ['not_connected', 'workflow_required'], true)) return null;
        if (InvoiceEventEmails::reserved($event)) return self::routePath('account.invoices.index');
        if (isset(self::FIXED[$event])) return self::routePath(self::FIXED[$event]);
        $section = self::section($event);
        return $section ? self::routePath($section[0]) : null;
    }

    public static function sectionFallback(string $event): ?string
    {
        if (InvoiceEventEmails::reserved($event)) return 'View invoices';
        return isset(self::FIXED[$event]) ? null : (self::section($event)[1] ?? null);
    }
}
