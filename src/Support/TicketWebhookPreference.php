<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppTickets\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

final class TicketWebhookPreference
{
    public static function enabledFor(Authenticatable $user): bool
    {
        if (! $user instanceof Model) {
            return true;
        }

        $settings = $user->getAttribute('settings');

        if (! is_object($settings) || ! isset($settings->app)) {
            return true;
        }

        $tickets = $settings->app->tickets ?? null;

        if (! is_object($tickets)) {
            return true;
        }

        return ($tickets->webhooksEnabled ?? true) === true;
    }

    public static function enabledInStoredValue(mixed $settings): bool
    {
        if (is_string($settings)) {
            $decoded = json_decode($settings, true);
            $settings = is_array($decoded) ? $decoded : null;
        }

        if (is_object($settings) && isset($settings->app)) {
            $tickets = $settings->app->tickets ?? null;

            if (! is_object($tickets)) {
                return true;
            }

            return ($tickets->webhooksEnabled ?? true) === true;
        }

        if (! is_array($settings)) {
            return true;
        }

        return ($settings['app']['tickets']['webhooksEnabled'] ?? true) === true;
    }
}
