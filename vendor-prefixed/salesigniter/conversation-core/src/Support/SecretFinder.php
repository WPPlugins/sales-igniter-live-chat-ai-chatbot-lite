<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Support;

/**
 * Spots likely secrets in text (Help Desk PLAN §3.9 item 10): private key blocks (PEM, OpenSSH, PGP, PuTTY),
 * "password:"-style lines, connection strings with a password (`mysql://user:pass@host`), well-known token formats
 * (AWS, GitHub, GitLab, Stripe, Slack, Google, SendGrid, OpenAI / Anthropic / OpenRouter, Shopify, npm, Mailgun),
 * Authorization headers and JWTs. `Ai\Agent\PiiMask` masks them before any model call, so a chat-only core has this too.
 *
 * The JavaScript twin in silivechat, `assets/src/shared/secret-scanner.js`, has the same patterns and reads the same
 * cases, `testing/fixtures/secret-scanner.json`.
 *
 * Each span names the kind of login it looks like (`type`: "ssh" for private keys and ssh:// or sftp:// logins, with
 * host, port and username in `fields`, "general" for everything else). `fields.secretKind` says what was found
 * (password, token, private key).
 *
 * Patterns are ASCII-only on purpose (`[ \t\r\n]` instead of `\s`, no `/u`), so PHP and JavaScript match the same
 * spans; PHP offsets are bytes, JavaScript's are UTF-16 units. Spans never overlap: the earliest wins, then the longest.
 * Text past the first 500 KB is not scanned.
 */
final class SecretFinder
{
    public const MASK = '[secret]';

    public const MAX_BYTES = 500000;

    /** Values that are placeholders, not secrets ("password: ****", "token: <your token>", "pw: [hidden]"). */
    private const PLACEHOLDER = '~^(?:\*+|(?:•)+|x{3,}|\.{3,}|-+|[<\[{(].*|\(hidden\)|\(redacted\))$~i';

    /**
     * kind => [regex, secret group (0 = the whole match), label, entry type, secret kind].
     *
     * @var array<string, array{0: string, 1: int, 2: ?string, 3: ?string, 4: ?string}>
     */
    private const PATTERNS = [
        'private_key' => ['~-----BEGIN ([A-Z0-9 ]*)PRIVATE KEY( BLOCK)?-----[\s\S]*?(?:-----END [A-Z0-9 ]*PRIVATE KEY( BLOCK)?-----|(?![\s\S]))~', 0, 'Private key', 'ssh', 'private_key'],
        'putty_key' => ['~PuTTY-User-Key-File-[0-9]+: [^\r\n]*(?:\r?\n[^\r\n]*)*?\r?\nPrivate-MAC: [0-9a-fA-F]+~', 0, 'Private key', 'ssh', 'private_key'],
        'connection_string' => ['~\b([a-z][a-z0-9+.-]{1,20})://([^ \t\r\n:/?#@\'"<>]+):([^ \t\r\n/?#@\'"<>]+)@([^ \t\r\n/?#:\'"<>]+)(?::([0-9]{1,5}))?~i', 3, null, null, 'password'],
        'password' => ['~\b(password|passwd|passphrase|passcode|pwd|pw|pin|(?:aws_)?secret_access_key|client[_ -]?secret|secret[_ -]?key|api[_ -]?key|access[_ -]?key|private[_ -]?key|auth[_ -]?token|access[_ -]?token|token|secret)\b[ \t]*[:=][ \t]*("[^"\r\n]+"|\'[^\'\r\n]+\'|[^ \t\r\n]+)~i', 2, null, 'general', null],
        'password_is' => ['~\b(?:password|passwd|pwd)[ \t]+is[ \t]+("[^"\r\n]+"|\'[^\'\r\n]+\'|(?=[^ \t\r\n]{6,})[^ \t\r\n]*[0-9!@#$%^&*_+=\~?][^ \t\r\n]*)~i', 1, null, 'general', 'password'],
        'auth_header' => ['~\b(?:Bearer|Basic)[ \t]+([A-Za-z0-9._\~+/=-]{16,})~', 1, 'Token', 'general', 'token'],
        'aws_key' => ['~\b(?:AKIA|ASIA)[0-9A-Z]{16}\b~', 0, 'AWS access key', 'general', 'token'],
        'github_token' => ['~\b(?:(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{36,251}|github_pat_[A-Za-z0-9_]{22,250})\b~', 0, 'GitHub token', 'general', 'token'],
        'gitlab_token' => ['~\bglpat-[A-Za-z0-9_-]{20,250}(?![A-Za-z0-9_-])~', 0, 'GitLab token', 'general', 'token'],
        'stripe_key' => ['~\b(?:(?:sk|rk)_(?:live|test)_[A-Za-z0-9]{16,247}|whsec_[A-Za-z0-9]{24,250})\b~', 0, 'Stripe key', 'general', 'token'],
        'slack_token' => ['~\bxox[abposre]-[A-Za-z0-9-]{10,250}(?![A-Za-z0-9-])|https://hooks\.slack\.com/services/T[A-Za-z0-9]+/B[A-Za-z0-9]+/[A-Za-z0-9]+~', 0, 'Slack token', 'general', 'token'],
        'google_key' => ['~\bAIza[0-9A-Za-z_-]{35}(?![0-9A-Za-z_-])~', 0, 'Google API key', 'general', 'token'],
        'sendgrid_key' => ['~\bSG\.[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{43}(?![A-Za-z0-9_-])~', 0, 'SendGrid key', 'general', 'token'],
        'ai_key' => ['~\bsk-(?:ant|proj|or)-[A-Za-z0-9_-]{20,250}(?![A-Za-z0-9_-])~', 0, 'AI provider key', 'general', 'token'],
        'shopify_token' => ['~\bshp(?:at|ca|pa|ss)_[a-fA-F0-9]{32}\b~', 0, 'Shopify token', 'general', 'token'],
        'npm_token' => ['~\bnpm_[A-Za-z0-9]{36}\b~', 0, 'npm token', 'general', 'token'],
        'mailgun_key' => ['~\bkey-[0-9a-f]{32}\b~', 0, 'Mailgun key', 'general', 'token'],
        'jwt' => ['~\beyJ[A-Za-z0-9_-]{8,}\.eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}(?![A-Za-z0-9_-])~', 0, 'Token', 'general', 'token'],
    ];

    /** Connection string schemes => [label, entry type]: SSH and SFTP logins fill the SSH form, the rest General. */
    private const SCHEMES = [
        'mysql' => ['Database login', 'general'], 'mariadb' => ['Database login', 'general'], 'postgres' => ['Database login', 'general'],
        'postgresql' => ['Database login', 'general'], 'mongodb' => ['Database login', 'general'], 'mongodb+srv' => ['Database login', 'general'],
        'redis' => ['Database login', 'general'], 'rediss' => ['Database login', 'general'], 'mssql' => ['Database login', 'general'],
        'sqlserver' => ['Database login', 'general'], 'ftp' => ['FTP login', 'general'], 'ftps' => ['FTP login', 'general'],
        'sftp' => ['SFTP login', 'ssh'], 'ssh' => ['SSH login', 'ssh'], 'http' => ['Website login', 'general'],
        'https' => ['Website login', 'general'], 'smtp' => ['Mail login', 'general'], 'smtps' => ['Mail login', 'general'],
        'imap' => ['Mail login', 'general'], 'imaps' => ['Mail login', 'general'], 'amqp' => ['Queue login', 'general'],
        'amqps' => ['Queue login', 'general'],
    ];

    /** Key names in "name: value" lines that make the value a token rather than a password. */
    private const PASSWORD_WORDS = ['password', 'passwd', 'passphrase', 'passcode', 'pwd', 'pw', 'pin'];

    /**
     * The likely secrets in a text, in text order, never overlapping.
     *
     * @return list<SecretSpan>
     */
    public function find(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (strlen($text) > self::MAX_BYTES) {
            $text = substr($text, 0, self::MAX_BYTES);
        }
        $spans = [];
        foreach (self::PATTERNS as $kind => [$regex, $group, $label, $type, $secretKind]) {
            if (preg_match_all($regex, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false || $matches === []) {
                continue;
            }
            foreach ($matches as $m) {
                $span = $this->span($kind, $m, $group, $label, $type, $secretKind);
                if ($span !== null) {
                    $spans[] = $span;
                }
            }
        }
        // earliest first, then longest, then the one that can name itself ("Stripe key" over a plain "api_key:" line)
        usort($spans, static fn (SecretSpan $a, SecretSpan $b): int => [$a->offset, -$a->length, $a->label === null ? 1 : 0] <=> [$b->offset, -$b->length, $b->label === null ? 1 : 0]);
        $kept = [];
        $end = -1;
        foreach ($spans as $span) {
            if ($span->offset < $end) {
                continue;
            }
            $kept[] = $span;
            $end = $span->end();
        }

        return $kept;
    }

    /** The text with every secret part replaced. */
    public function mask(string $text, string $replacement = self::MASK): string
    {
        foreach (array_reverse($this->find($text)) as $span) {
            $text = substr($text, 0, $span->offset) . $replacement . substr($text, $span->end());
        }

        return $text;
    }

    /** @param array<int, array{0: ?string, 1: int}> $m */
    private function span(string $kind, array $m, int $group, ?string $label, ?string $type, ?string $secretKind): ?SecretSpan
    {
        [$value, $offset] = $m[$group] ?? [null, -1];
        if ($value === null || $offset < 0 || $value === '') {
            return null;
        }
        $fields = [];
        if ($kind === 'password' || $kind === 'password_is') {
            $quote = $value[0];
            if (($quote === '"' || $quote === "'") && strlen($value) >= 2 && $value[strlen($value) - 1] === $quote) {
                $value = substr($value, 1, -1);
                $offset++;
            }
            if ($value === '' || preg_match(self::PLACEHOLDER, $value) === 1) {
                return null;
            }
            if ($kind === 'password') {
                $word = strtolower((string) ($m[1][0] ?? ''));
                $secretKind = in_array($word, self::PASSWORD_WORDS, true) ? 'password' : 'token';
            }
            $kind = 'password';
        } elseif ($kind === 'connection_string') {
            if (preg_match(self::PLACEHOLDER, $value) === 1) {
                return null;
            }
            $scheme = strtolower((string) ($m[1][0] ?? ''));
            [$label, $type] = self::SCHEMES[$scheme] ?? ['Login', 'general'];
            $fields = array_filter([
                'host' => (string) ($m[4][0] ?? ''),
                'username' => rawurldecode((string) ($m[2][0] ?? '')),
                'port' => isset($m[5][0]) ? (int) $m[5][0] : null,
            ], static fn ($v): bool => $v !== null && $v !== '' && $v !== 0);
        } elseif ($kind === 'putty_key') {
            $kind = 'private_key';
        }
        if ($secretKind !== null) {
            $fields['secretKind'] = $secretKind;
        }

        return new SecretSpan($kind, $offset, strlen($value), $value, $label, $type, $fields);
    }
}
