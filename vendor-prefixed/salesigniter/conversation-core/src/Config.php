<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore;

/**
 * Core settings (CORE-SPEC §10). Platforms build it from their own settings with `fromArray()` (dotted keys);
 * anything missing keeps the default.
 */
final class Config
{
    /** @param array<string, string> $texts system message texts by key (see `Routing\Texts`) */
    public function __construct(
        public readonly int $presenceLiveSeconds = 90,
        public readonly int $unreadGraceMinutes = 10,
        public readonly int $batchWindowSeconds = 120,
        public readonly int $batchCapMinutes = 10,
        public readonly int $digestMinGapMinutes = 10,
        public readonly int $maxAutoEmailsPerContactDay = 12,
        public readonly int $liveWaitMinutes = 5,
        /** The AI steps in when an online person hasn't replied within this many seconds (0 = off, 0.3). */
        public readonly int $aiStepInSeconds = 0,
        /** The step-in also applies after an operator has replied once (the visitor waits for the next reply). */
        public readonly bool $aiStepInAfterReply = false,
        public readonly int $operatorHeartbeatSeconds = 120,
        public readonly int $operatorAwayAfterSeconds = 300,
        public readonly int $continueTtlDays = 7,
        public readonly int $codeTtlMinutes = 10,
        public readonly int $codeMaxAttempts = 5,
        public readonly int $codesPerEmailHour = 5,
        public readonly int $codesPerIpHour = 20,
        public readonly bool $typingPreview = false,
        public readonly int $typingThrottleMs = 1000,
        public readonly int $typingMaxChars = 200,
        public readonly int $inboundMaxRawMb = 25,
        public readonly int $attachmentMaxMb = 10,
        public readonly int $attachmentsMaxTotalMb = 25,
        public readonly int $attachmentsMaxFiles = 10,
        public readonly int $senderPerHour = 20,
        public readonly int $senderPerDay = 100,
        public readonly int $mailboxPerHour = 300,
        public readonly bool $trustPlatformAccountEmails = false,
        public readonly bool $aiAnswersEmail = false,
        public readonly bool $transcripts = false,
        public readonly int $transcriptDelayMinutes = 60,
        public readonly string $brandName = 'Sales Igniter',
        /** The site's privacy policy, linked from the footer of every email to a visitor ('' = no link). */
        public readonly string $privacyUrl = '',
        public readonly array $texts = [],
        public readonly string $siteTimezone = 'UTC',
        public readonly int $rawEmailDays = 30,
        public readonly int $inboundLogDays = 90,
        public readonly int $outboundLogDays = 365,
    ) {
    }

    private const KEYS = [
        'presence.live_seconds' => 'presenceLiveSeconds',
        'continuity.unread_grace_minutes' => 'unreadGraceMinutes',
        'continuity.batch_window_seconds' => 'batchWindowSeconds',
        'continuity.batch_cap_minutes' => 'batchCapMinutes',
        'continuity.digest_min_gap_minutes' => 'digestMinGapMinutes',
        'continuity.max_auto_emails_per_contact_day' => 'maxAutoEmailsPerContactDay',
        'continuity.transcripts' => 'transcripts',
        'continuity.transcript_delay_minutes' => 'transcriptDelayMinutes',
        'routing.live_wait_minutes' => 'liveWaitMinutes',
        'routing.ai_step_in_seconds' => 'aiStepInSeconds',
        'routing.ai_step_in_after_reply' => 'aiStepInAfterReply',
        'routing.operator_heartbeat_seconds' => 'operatorHeartbeatSeconds',
        'routing.operator_away_after_seconds' => 'operatorAwayAfterSeconds',
        'links.continue_ttl_days' => 'continueTtlDays',
        'codes.ttl_minutes' => 'codeTtlMinutes',
        'codes.max_attempts' => 'codeMaxAttempts',
        'codes.per_email_hour' => 'codesPerEmailHour',
        'codes.per_ip_hour' => 'codesPerIpHour',
        'typing.preview' => 'typingPreview',
        'typing.throttle_ms' => 'typingThrottleMs',
        'typing.max_chars' => 'typingMaxChars',
        'inbound.max_raw_mb' => 'inboundMaxRawMb',
        'inbound.attachment_max_mb' => 'attachmentMaxMb',
        'inbound.attachments_max_total_mb' => 'attachmentsMaxTotalMb',
        'inbound.attachments_max_files' => 'attachmentsMaxFiles',
        'inbound.sender_per_hour' => 'senderPerHour',
        'inbound.sender_per_day' => 'senderPerDay',
        'inbound.mailbox_per_hour' => 'mailboxPerHour',
        'identity.trust_platform_account_emails' => 'trustPlatformAccountEmails',
        'ai.answers_email' => 'aiAnswersEmail',
        'brand.name' => 'brandName',
        'brand.privacy_url' => 'privacyUrl',
        'site.timezone' => 'siteTimezone',
        'retention.raw_email_days' => 'rawEmailDays',
        'retention.inbound_days' => 'inboundLogDays',
        'retention.outbound_days' => 'outboundLogDays',
        'texts' => 'texts',
    ];

    /** @param array<string, mixed> $values dotted keys (`continuity.batch_window_seconds`) or property names */
    public static function fromArray(array $values): self
    {
        $args = [];
        foreach ($values as $key => $value) {
            $prop = self::KEYS[$key] ?? (property_exists(self::class, $key) ? $key : null);
            if ($prop === null) {
                throw new \InvalidArgumentException('Unknown core setting ' . $key);
            }
            $args[$prop] = $value;
        }

        return new self(...$args);
    }

    /** @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge(get_object_vars($this), $changes));
    }
}
