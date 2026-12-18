<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Exception;

/** A rule refused the action (wrong state, access denied, rate limit). The message is safe to show an operator. */
final class NotAllowed extends CoreException
{
}
