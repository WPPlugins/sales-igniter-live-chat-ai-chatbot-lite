<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Settings;

/**
 * Encrypted, write-only secrets (PLAN §14.1): API keys and (through `encrypt()`/`decrypt()`)
 * anything else kept encrypted. libsodium secretbox with a key derived (HKDF-SHA256) from the
 * `SILC_SECRET_KEY` constant when it is defined, else from the site's wp-config salts. The admin UI only ever sees
 * "saved, ending 4f2a"; values are never returned by REST, never logged and left out of exports.
 */
final class Secrets
{
    public const OPTION = 'silc_secrets';

    private const LABEL = 'silivechat:secrets:v1';

    public function set(string $name, string $plaintext): void
    {
        $all = $this->all();
        $all[$name] = [
            'v' => $this->encrypt($plaintext),
            'last4' => self::last4($plaintext),
            'at' => gmdate('Y-m-d H:i:s'),
        ];
        update_option(self::OPTION, $all, false);
    }

    /** The plain value, for server-side use only (an API call). Null when unset or unreadable on this site. */
    public function get(string $name): ?string
    {
        $entry = $this->all()[$name] ?? null;
        if (! is_array($entry) || ! is_string($entry['v'] ?? null)) {
            return null;
        }

        return $this->decrypt($entry['v']);
    }

    public function has(string $name): bool
    {
        return isset($this->all()[$name]);
    }

    public function delete(string $name): void
    {
        $all = $this->all();
        unset($all[$name]);
        update_option(self::OPTION, $all, false);
    }

    /**
     * What the UI may know about a secret.
     *
     * @return array{set: bool, last4: ?string, saved_at: ?string, readable: bool}
     */
    public function describe(string $name): array
    {
        $entry = $this->all()[$name] ?? null;
        if (! is_array($entry)) {
            return ['set' => false, 'last4' => null, 'saved_at' => null, 'readable' => false];
        }

        return [
            'set' => true,
            'last4' => is_string($entry['last4'] ?? null) ? $entry['last4'] : null,
            'saved_at' => is_string($entry['at'] ?? null) ? $entry['at'] : null,
            'readable' => is_string($entry['v'] ?? null) && $this->decrypt($entry['v']) !== null,
        ];
    }

    /** Encrypts any value for storage elsewhere. */
    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return 'sb1:' . base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $this->key()));
    }

    /** Null when the value was not made by `encrypt()` here, or the key changed (salts rotated). */
    public function decrypt(string $stored): ?string
    {
        if (! str_starts_with($stored, 'sb1:')) {
            return null;
        }
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key()
        );

        return $plain === false ? null : $plain;
    }

    public static function last4(string $plaintext): string
    {
        $plaintext = trim($plaintext);

        return strlen($plaintext) >= 12 ? substr($plaintext, -4) : '';
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        $all = get_option(self::OPTION, []);

        return is_array($all) ? $all : [];
    }

    private function key(): string
    {
        $ikm = defined('SILC_SECRET_KEY') && is_string(SILC_SECRET_KEY) && SILC_SECRET_KEY !== ''
            ? SILC_SECRET_KEY
            : wp_salt('auth') . wp_salt('secure_auth');

        return hash_hkdf('sha256', $ikm, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::LABEL);
    }
}
