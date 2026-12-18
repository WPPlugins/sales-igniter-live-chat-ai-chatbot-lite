<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;

/** A device opened from a cookie token. `token` is set only when a new device was created (set the cookie then). */
final class DeviceSession
{
    public function __construct(
        public readonly Device $device,
        public readonly ?string $token,
        public readonly bool $isNew,
    ) {
    }
}
