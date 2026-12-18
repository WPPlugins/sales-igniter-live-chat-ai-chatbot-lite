<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Chat;

use SalesIgniter\LiveChat\Data\Db;
use SalesIgniter\LiveChat\Plugin;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Contact;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\Device;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\IdentityKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Domain\ProofKind;
use Silc\Vendor\SalesIgniter\ConversationCore\Identity\Proof;
use WP_User;

/**
 * The visitor's browser (PLAN §5.3): the `silc_vid` cookie holds a random 128-bit token (the database keeps only its
 * sha256), HttpOnly and SameSite=Lax. It is set when a chat starts, never on a plain page view. A logged-in
 * WordPress user (REST cookie + nonce) proves their account, which binds the device to their contact.
 *
 * A device serves one WordPress account at most (2026-11-10): once a browser has signed in to an account, the device
 * is used only while that same account is signed in. Signed out, or signed in as someone else (a shared computer,
 * User Switching's "Switch to"), the browser drops the device and starts a new one, so nothing that reads the device
 * shows the earlier account's conversations. The old device keeps its rows: that account sees its chats again by
 * signing in (its contact's history follows the login on any browser).
 */
final class VisitorSession
{
    public const COOKIE = 'silc_vid';

    /** Test hook: the last token this request set as a cookie. */
    public static ?string $lastCookie = null;

    /** Test hook: this request dropped the browser's device (it belongs to another account, or nobody is signed in). */
    public static bool $dropped = false;

    private ?Device $device = null;

    private ?string $deviceToken = null;

    /** The WordPress user the remembered device was checked for (a switch within one request checks again). */
    private ?int $deviceUser = null;

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function token(): ?string
    {
        if (Plugin::outsideRequest()) {
            return apply_filters('silc_outside_token', null);
        }
        $raw = isset($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE])
            ? sanitize_key(wp_unslash($_COOKIE[self::COOKIE]))
            : '';

        return preg_match('/^[a-f0-9]{32}$/', $raw) === 1 ? $raw : null;
    }

    /** Whether a device may be used for this request. */
    private function usable(?Device $device): bool
    {
        return $device === null || (bool) apply_filters('silc_device_usable', true, $device);
    }

    /** The visitor's device from the cookie, or null (no cookie, unknown token). Never creates one. */
    public function device(): ?Device
    {
        $token = $this->token();
        if ($token === null) {
            return null;
        }
        if ($this->device !== null && $this->deviceToken === $token && $this->deviceUser === get_current_user_id()) {
            // the same browser in the same request
            return $this->usable($this->device) ? $this->device : null;
        }
        $this->deviceToken = $token;
        $this->deviceUser = get_current_user_id();
        // the login proof runs in open() (chat opened), not on every poll
        $device = $this->plugin->core()->contacts()->findDeviceByToken($token);
        if ($device !== null && ! $this->forThisAccount($device)) {
            // another account's browser (or one signed out since): never its chats here; the next chat makes a new device
            $this->drop();

            return null;
        }

        return $this->device = $this->usable($device) ? $device : null;
    }

    /**
     * Whether the device may serve whoever is signed in now: it holds no login proof of a WordPress account, or only
     * the one of the account signed in. A code or a Continue link proves an email address, not an account, and stays
     * as it was; so do outside requests (Plugin::outsideRequest(): their sign-in is not a WordPress login here).
     */
    private function forThisAccount(Device $device): bool
    {
        if ($device->id === null || Plugin::outsideRequest()) {
            return true;
        }
        $accounts = $this->accounts((int) $device->id);
        if ($accounts === []) {
            return true;
        }
        $me = $this->signedInId();

        return $me > 0 && array_values(array_diff($accounts, [$me])) === [];
    }

    /**
     * The WordPress users whose login proof the device holds (active, contact-wide bindings; merges move bindings and
     * identities together, so the binding's contact is the one holding the user).
     *
     * @return list<int>
     */
    private function accounts(int $deviceId): array
    {
        $db = $this->plugin->db();

        return array_values(array_map('intval', $db->col(
            'SELECT DISTINCT i.value FROM ' . $db->table('device_bindings') . ' b JOIN ' . $db->table('contact_identities')
            . ' i ON i.contact_id = b.contact_id AND i.kind = %s'
            . ' WHERE b.device_id = %d AND b.proof = %s AND b.conversation_id IS NULL AND (b.expires_at IS NULL OR b.expires_at > %s)',
            IdentityKind::WpUser->value,
            $deviceId,
            ProofKind::Login->value,
            Db::dt($this->plugin->clock()->now())
        )));
    }

    /**
     * The WordPress user signed in on this browser. A REST request sent without the nonce runs as nobody, though the
     * browser still carries a valid login cookie: that cookie counts here (it only keeps the browser's own device).
     */
    private function signedInId(): int
    {
        $id = get_current_user_id();
        // no login cookie at all: nothing to validate (and no auth_cookie_* actions for a guest)
        if ($id > 0 || ! defined('LOGGED_IN_COOKIE') || empty($_COOKIE[LOGGED_IN_COOKIE]) || ! function_exists('wp_validate_auth_cookie')) {
            return $id;
        }
        $cookie = wp_validate_auth_cookie('', 'logged_in');

        return is_int($cookie) ? $cookie : 0;
    }

    /** Forgets the browser's device for this request and expires its cookie; the device row stays with its account. */
    private function drop(): void
    {
        self::$dropped = true;
        unset($_COOKIE[self::COOKIE]);
        $this->device = null;
        $this->deviceToken = null;
        $this->deviceUser = null;
        if (Plugin::outsideRequest() || headers_sent() || ! apply_filters('silc_send_cookie', true)) {
            return;
        }
        $options = $this->cookieOptions();
        $options['expires'] = time() - YEAR_IN_SECONDS;
        setcookie(self::COOKIE, '', $options);
    }

    /** Marks the device as seen now, at most every 30 seconds, with one conditional UPDATE. */
    public function touch(Device $device): void
    {
        if (apply_filters('silc_pre_touch_device', null, $device) !== null) {
            return;
        }
        $db = $this->plugin->db();
        $now = $this->plugin->clock()->now();
        $db->query(
            'UPDATE ' . $db->table('visitors') . ' SET last_seen_at = %s WHERE id = %d AND last_seen_at < %s',
            Db::dt($now),
            (int) $device->id,
            Db::dt($now->modify('-30 seconds'))
        );
    }

    /** The device, created (and the cookie set) when there is none yet. */
    public function open(bool $proveLogin = true): Device
    {
        $token = $this->token();
        if ($token !== null && $this->device() === null) {
            // unknown here, dropped (another account's browser) or not usable: a new one, never the old device
            $token = null;
        }
        $session = $this->plugin->core()->contacts()->openDevice($token);
        if ($session->token !== null) {
            $this->giveToken($session->token);
        }
        $this->deviceToken = $this->token();
        $this->deviceUser = get_current_user_id();

        return $this->device = $proveLogin ? $this->proveLogin($session->device) : $session->device;
    }

    /** The contact behind the device, created on first use. */
    public function contact(Device $device, ?string $name = null): Contact
    {
        $contact = $this->plugin->core()->contacts()->contactForDevice($device, $name);
        $this->device = $this->plugin->core()->contacts()->findDeviceByToken((string) $this->token()) ?? $device;
        $this->deviceToken = $this->token();
        $this->deviceUser = get_current_user_id();

        return $contact;
    }

    public function user(): ?WP_User
    {
        if (Plugin::outsideRequest()) {
            return null;
        }
        $user = wp_get_current_user();

        return $user->exists() ? $user : null;
    }

    /** Binds the device to the logged-in user's contact (the same proof a chat uses); no-op when logged out. */
    public function proveLogin(Device $device): Device
    {
        $user = $this->user();
        if ($user === null) {
            return $device;
        }
        $email = is_email($user->user_email) ? strtolower($user->user_email) : null;
        $result = $this->plugin->core()->contacts()->prove(
            $device,
            Proof::login(IdentityKind::WpUser, (string) $user->ID, $email, $user->display_name !== '' ? $user->display_name : null)
        );

        return $result->device;
    }

    /** Makes this the request's device. */
    public function adopt(Device $device): void
    {
        $this->deviceToken = $this->token();
        $this->deviceUser = get_current_user_id();
        $this->device = $device;
    }

    /** Hands the browser its token: the cookie, or whatever an outside request uses. */
    public function giveToken(string $token): void
    {
        self::$lastCookie = $token;
        if (Plugin::outsideRequest()) {
            do_action('silc_token_issued', $token);

            return;
        }
        $_COOKIE[self::COOKIE] = $token;
        if (headers_sent() || ! apply_filters('silc_send_cookie', true)) {
            return;
        }
        setcookie(self::COOKIE, $token, $this->cookieOptions());
    }

    /** @return array<string, mixed> the cookie's options (filter `silc_cookie_options`) */
    private function cookieOptions(): array
    {
        return (array) apply_filters('silc_cookie_options', [
            'expires' => time() + YEAR_IN_SECONDS,
            'path' => COOKIEPATH ?: '/',
            'domain' => COOKIE_DOMAIN ?: '',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
