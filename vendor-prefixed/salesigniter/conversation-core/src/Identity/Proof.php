<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Identity;

use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;

/**
 * Who a platform says a device (or a sender) is (CORE-SPEC §7.1). Platforms build `login` and `shopify` proofs from
 * their own checks; the core builds `code`, `link` and `dmarc` proofs. `claimed` proves nothing.
 */
final class Proof
{
    private function __construct(
        public readonly ProofKind $kind,
        public readonly ?IdentityKind $identityKind = null,
        public readonly ?string $identityValue = null,
        public readonly ?string $email = null,
        public readonly ?string $name = null,
        public readonly ?int $conversationId = null,
        public readonly ?int $contactId = null,
        /** 0.5.5: the platform confirmed the account email (e.g. an app's signed token says Shopify verified it). */
        public readonly bool $emailConfirmed = false,
    ) {
    }

    /**
     * A logged-in platform user, e.g. WordPress user 42 (cookie + REST nonce checked by the platform). The account
     * email counts as proven only when the platform confirmed it: `$emailConfirmed` (0.5.5), or the site-wide
     * `Config::$trustPlatformAccountEmails`. A WordPress or WooCommerce registration confirms nothing.
     */
    public static function login(IdentityKind $kind, string $value, ?string $accountEmail = null, ?string $name = null, bool $emailConfirmed = false): self
    {
        $email = EmailAddress::normalise($accountEmail);

        return new self(ProofKind::Login, $kind, $value, $email, $name, null, null, $emailConfirmed && $email !== null);
    }

    public static function shopify(IdentityKind $kind, string $value, ?string $name = null): self
    {
        return new self(ProofKind::Shopify, $kind, $value, null, $name);
    }

    /**
     * A customer signed in to a Shopify storefront (0.3): the app proxy's `logged_in_customer_id`, which Shopify signs
     * with the rest of the proxied query. The same rules as a WordPress login; the account email (read by the
     * platform through the Admin API, when it may) is optional. `$emailConfirmed` (0.5.5): Shopify says the customer
     * verified that address (`Customer.verifiedEmail`).
     */
    public static function shopifyCustomer(int|string $shopId, int|string $customerId, ?string $accountEmail = null, ?string $name = null, bool $emailConfirmed = false): self
    {
        return self::login(IdentityKind::ShopifyCustomer, self::scoped($shopId, $customerId), $accountEmail, $name, $emailConfirmed);
    }

    /** A customer signed in to a Magento store (0.3): the customer session, checked by the platform. */
    public static function magentoCustomer(int|string $websiteId, int|string $customerId, ?string $accountEmail = null, ?string $name = null, bool $emailConfirmed = false): self
    {
        return self::login(IdentityKind::MagentoCustomer, self::scoped($websiteId, $customerId), $accountEmail, $name, $emailConfirmed);
    }

    /** `<scope>:<id>` with both parts plain digits (a Shopify gid is cut to its number). */
    private static function scoped(int|string $scope, int|string $id): string
    {
        $clean = static function (int|string $v): string {
            $v = (string) $v;
            if (preg_match('~/(\d+)$~', $v, $m) === 1) {
                $v = $m[1];
            }
            if (preg_match('/^\d{1,20}$/', $v) !== 1) {
                throw new \InvalidArgumentException('Not a numeric id: ' . $v);
            }

            return ltrim($v, '0') === '' ? '0' : ltrim($v, '0');
        };

        return $clean($scope) . ':' . $clean($id);
    }

    /** The device typed the emailed code for this address. */
    public static function code(string $email): self
    {
        return new self(ProofKind::Code, IdentityKind::Email, EmailAddress::normalise($email), EmailAddress::normalise($email));
    }

    /** The device opened a valid Continue-in-chat link for one conversation. */
    public static function link(int $conversationId, int $contactId): self
    {
        return new self(ProofKind::Link, null, null, null, null, $conversationId, $contactId);
    }

    /** An inbound email with a trusted `dmarc=pass` aligned with From. Verifies the address; binds no device. */
    public static function dmarc(string $email): self
    {
        return new self(ProofKind::Dmarc, IdentityKind::Email, EmailAddress::normalise($email), EmailAddress::normalise($email));
    }

    /** Someone typed this address. Only a delivery address; opens nothing. */
    public static function claimed(string $email, ?string $name = null): self
    {
        return new self(ProofKind::Claimed, IdentityKind::Email, EmailAddress::normalise($email), EmailAddress::normalise($email), $name);
    }

    public function bindsDevice(): bool
    {
        return in_array($this->kind, [ProofKind::Login, ProofKind::Code, ProofKind::Link, ProofKind::Shopify], true);
    }
}
