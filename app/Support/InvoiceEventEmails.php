<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Copy specialization only; native invoice delivery remains the sole sender. */
final class InvoiceEventEmails
{
    public const EVENTS = ['commerce.invoice.issued', 'commerce.invoice.voided'];
    private const SERVICE = 'App\\Support\\Invoices\\InvoiceDeliveryService';

    public static function reserved(string $event): bool
    {
        return in_array($event, [...self::EVENTS, 'commerce.invoice.payment_due'], true);
    }

    public static function connected(string $event): bool
    {
        return in_array($event, self::EVENTS, true)
            && Route::has('account.invoices.index') && Route::has('account.invoices.show')
            && class_exists(self::SERVICE)
            && defined(self::SERVICE.'::EMAIL3C_TEMPLATE_BRIDGE')
            && constant(self::SERVICE.'::EMAIL3C_TEMPLATE_BRIDGE') === 1;
    }

    /** Only called after native delivery authorization and validation, never queues or sends. */
    public static function copyForDelivery(User $recipient, string $kind, string $locale, array $fallback): array
    {
        $event = match ($kind) {
            'original' => self::EVENTS[0],
            'void' => self::EVENTS[1],
            default => null,
        };
        // Catalog custom copy is not translated. Preserve native localized delivery.
        if ($event === null || $locale !== 'en' || ! self::connected($event)) return $fallback;
        return self::selectCopy(EmailOutbox::template($event), $recipient, $fallback);
    }

    public static function selectCopy(?array $template, User $recipient, array $fallback): array
    {
        if (! ($template['enabled'] ?? false)
            || ! in_array($template['event'] ?? null, self::EVENTS, true)
            || ($template['connection'] ?? null) !== 'connected') return $fallback;

        // Only the permitted recipient name and site name; never document, payment or void details.
        return EmailTemplates::render($template, [
            'name' => $recipient->name, 'site_name' => config('app.name'),
        ]);
    }
}
