<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ports;

/**
 * The platform's master secret (for example WordPress's `wp_salt('auth')` or a constant). The core
 * derives every key from it with HKDF-SHA256 and its own labels (`Support\Keys`), so changing the master secret
 * invalidates continue links and codes but never threading (reply tokens are plain sha256).
 */
interface SecretProvider
{
    public function masterSecret(): string;
}
