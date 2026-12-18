<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

use Silc\Vendor\SalesIgniter\ConversationCore\Ports\SecretProvider;

/**
 * The master secret the core derives its keys from: the `SILC_SECRET_KEY` constant when wp-config.php defines one
 * (survives a salt rotation), else WordPress's auth salt. Changing it invalidates continue links and codes, never
 * email threading.
 */
final class WpSecretProvider implements SecretProvider
{
    public function masterSecret(): string
    {
        if (defined('SILC_SECRET_KEY') && is_string(SILC_SECRET_KEY) && strlen(SILC_SECRET_KEY) >= 16) {
            return SILC_SECRET_KEY;
        }

        return wp_salt('auth') . wp_salt('secure_auth');
    }
}
