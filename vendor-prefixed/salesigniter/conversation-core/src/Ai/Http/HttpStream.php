<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Ai\Http;

/** An HTTP response whose body arrives in pieces. */
interface HttpStream
{
    public function status(): int;

    /**
     * The body as it arrives. An empty string is a heartbeat (nothing new for a moment), so a reader can enforce its
     * own deadline (e.g. "no first word after 8 s") while the server is quiet. Leaving the loop early closes the
     * connection.
     *
     * @return iterable<string>
     * @throws HttpStreamException on a network error or the total timeout
     */
    public function chunks(): iterable;

    /** The whole body (reads what is left). */
    public function body(): string;

    public function close(): void;
}
