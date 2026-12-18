<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Install;

/**
 * The plugin's tables (PLAN §5.4, CORE-SPEC §8), created and upgraded with dbDelta. Every date is UTC
 * (`Y-m-d H:i:s`). Core tables and columns follow the core's logical schema; the rest is WordPress-only.
 */
final class Schema
{
    /** Bump when a table definition changes; `maybeUpgrade()` then runs dbDelta again. */
    public const VERSION = 21;

    public const OPTION = 'silc_db_version';

    /** @return list<string> table names without the WordPress prefix */
    public static function tables(): array
    {
        /** @var list<string> $tables */
        $tables = (array) apply_filters('silc_schema_tables', array_keys(self::definitions('', '')));

        return $tables;
    }

    public static function table(string $name): string
    {
        global $wpdb;

        return $wpdb->prefix . 'silc_' . $name;
    }

    public static function maybeUpgrade(): void
    {
        $from = (int) get_option(self::OPTION, 0);
        if ($from < self::VERSION) {
            self::install();
            do_action('silc_schema_upgraded', $from, self::VERSION);
        }
        do_action('silc_schema_checked');
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        foreach (self::definitions($wpdb->prefix . 'silc_', $charset) as $sql) {
            dbDelta($sql);
        }
        update_option(self::OPTION, self::VERSION, true);
        do_action('silc_schema_installed');
    }

    /** Drops every table of ours, whichever part of the plugin made it (uninstall with "delete data" on, and tests). */
    public static function drop(): void
    {
        global $wpdb;
        foreach (self::stored() as $table) {
            $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . 'silc_' . $table) . '`'); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- our own tables, when the owner chose to delete the data
        }
        delete_option(self::OPTION);
    }

    /** @return list<string> every `silc_` table in the database (unprefixed), whoever made it */
    public static function stored(): array
    {
        global $wpdb;
        $prefix = $wpdb->prefix . 'silc_';

        return array_map(
            static fn ($table): string => substr((string) $table, strlen($prefix)),
            (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix) . '%')) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the live list of tables, which no cache holds
        );
    }

    /** @return array<string, string> table name (unprefixed) => CREATE TABLE statement */
    private static function definitions(string $p, string $charset): array
    {
        $id = 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT';

        return [
            'contacts' => "CREATE TABLE {$p}contacts (
  $id,
  public_id char(26) NOT NULL,
  name varchar(191) DEFAULT NULL,
  primary_email varchar(191) DEFAULT NULL,
  email_verified_at datetime DEFAULT NULL,
  locale varchar(20) DEFAULT NULL,
  timezone varchar(64) DEFAULT NULL,
  merged_into_id bigint(20) unsigned DEFAULT NULL,
  blocked_at datetime DEFAULT NULL,
  data longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime DEFAULT NULL,
  last_seen_at datetime DEFAULT NULL,
  phone varchar(64) DEFAULT NULL,
  company varchar(191) DEFAULT NULL,
  country char(2) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  segments text DEFAULT NULL,
  notes_count int(10) unsigned NOT NULL DEFAULT 0,
  first_seen_at datetime DEFAULT NULL,
  store_domain varchar(191) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY public_id (public_id),
  KEY primary_email (primary_email),
  KEY merged_into_id (merged_into_id),
  KEY last_seen_at (last_seen_at),
  KEY store_domain (store_domain)
) $charset;",
            'contact_identities' => "CREATE TABLE {$p}contact_identities (
  $id,
  contact_id bigint(20) unsigned NOT NULL,
  kind varchar(32) NOT NULL,
  value varchar(191) NOT NULL,
  verified_at datetime DEFAULT NULL,
  proof varchar(16) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kind_value (kind,value),
  KEY contact_id (contact_id)
) $charset;",
            'visitors' => "CREATE TABLE {$p}visitors (
  $id,
  token_hash char(64) NOT NULL,
  contact_id bigint(20) unsigned DEFAULT NULL,
  first_seen_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  device varchar(16) DEFAULT NULL,
  browser varchar(32) DEFAULT NULL,
  os varchar(32) DEFAULT NULL,
  country char(2) DEFAULT NULL,
  region varchar(100) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  lat_round decimal(4,1) DEFAULT NULL,
  lng_round decimal(5,1) DEFAULT NULL,
  consent varchar(16) NOT NULL DEFAULT 'none',
  terms varchar(16) DEFAULT NULL,
  terms_at datetime DEFAULT NULL,
  checked_at datetime DEFAULT NULL,
  left_at datetime DEFAULT NULL,
  site_id bigint(20) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY contact_id (contact_id),
  KEY last_seen_at (last_seen_at),
  KEY checked_at (checked_at),
  KEY site_id (site_id)
) $charset;",
            'device_bindings' => "CREATE TABLE {$p}device_bindings (
  $id,
  device_id bigint(20) unsigned NOT NULL,
  contact_id bigint(20) unsigned NOT NULL,
  proof varchar(16) NOT NULL,
  conversation_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  expires_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY device_id (device_id),
  KEY contact_id (contact_id)
) $charset;",
            'conversations' => "CREATE TABLE {$p}conversations (
  $id,
  public_id char(26) NOT NULL,
  contact_id bigint(20) unsigned DEFAULT NULL,
  origin_device_id bigint(20) unsigned DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT 'open',
  handler varchar(16) NOT NULL DEFAULT 'unassigned',
  assignee_id bigint(20) unsigned DEFAULT NULL,
  ai_agent varchar(64) DEFAULT NULL,
  subject varchar(200) DEFAULT NULL,
  ref varchar(12) NOT NULL,
  reply_token_hash char(64) DEFAULT NULL,
  reply_token_prefix char(4) DEFAULT NULL,
  last_channel varchar(8) NOT NULL DEFAULT 'chat',
  email_root_message_id varchar(255) DEFAULT NULL,
  contact_last_read_seq int(10) unsigned NOT NULL DEFAULT 0,
  last_emailed_seq int(10) unsigned NOT NULL DEFAULT 0,
  email_due_at datetime DEFAULT NULL,
  transcript_due_at datetime DEFAULT NULL,
  live_wait_until datetime DEFAULT NULL,
  email_opt_out tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  last_message_at datetime DEFAULT NULL,
  resolved_at datetime DEFAULT NULL,
  last_seq int(10) unsigned NOT NULL DEFAULT 0,
  ai_agent_id bigint(20) unsigned DEFAULT NULL,
  tags text DEFAULT NULL,
  priority tinyint(3) unsigned NOT NULL DEFAULT 0,
  product varchar(64) DEFAULT NULL,
  origin_url text DEFAULT NULL,
  language varchar(20) DEFAULT NULL,
  unread_operator int(10) unsigned NOT NULL DEFAULT 0,
  operator_last_read_seq int(10) unsigned NOT NULL DEFAULT 0,
  snoozed_until datetime DEFAULT NULL,
  rating tinyint(3) unsigned DEFAULT NULL,
  rating_comment text DEFAULT NULL,
  rated_at datetime DEFAULT NULL,
  summary text DEFAULT NULL,
  routing_rule_id bigint(20) unsigned DEFAULT NULL,
  routing_group varchar(64) DEFAULT NULL,
  trigger_id bigint(20) unsigned DEFAULT NULL,
  reassigned_at datetime DEFAULT NULL,
  ai_step_in_at datetime DEFAULT NULL,
  ai_step_in_extended tinyint(1) NOT NULL DEFAULT 0,
  ai_stepped_in tinyint(1) NOT NULL DEFAULT 0,
  site_id bigint(20) unsigned NOT NULL DEFAULT 1,
  kind varchar(8) NOT NULL DEFAULT 'chat',
  store_domain varchar(191) DEFAULT NULL,
  store_link text DEFAULT NULL,
  callback_at datetime DEFAULT NULL,
  callback_when varchar(80) DEFAULT NULL,
  callback_phone varchar(32) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY public_id (public_id),
  UNIQUE KEY ref (ref),
  KEY contact_id (contact_id),
  KEY origin_device_id (origin_device_id),
  KEY status_handler (status,handler),
  KEY assignee_id (assignee_id),
  KEY reply_token_prefix (reply_token_prefix),
  KEY email_due_at (email_due_at),
  KEY transcript_due_at (transcript_due_at),
  KEY live_wait_until (live_wait_until),
  KEY ai_step_in_at (ai_step_in_at),
  KEY last_message_at (last_message_at),
  KEY snoozed_until (snoozed_until),
  KEY site_id (site_id),
  KEY kind_status (kind,status),
  KEY rated_at (rated_at),
  KEY store_domain (store_domain),
  KEY callback_at (callback_at)
) $charset;",
            'messages' => "CREATE TABLE {$p}messages (
  $id,
  conversation_id bigint(20) unsigned NOT NULL,
  seq int(10) unsigned NOT NULL,
  author varchar(16) NOT NULL,
  author_id bigint(20) unsigned DEFAULT NULL,
  channel varchar(8) NOT NULL,
  audience varchar(10) NOT NULL DEFAULT 'public',
  body_text longtext NOT NULL,
  body_html longtext DEFAULT NULL,
  meta longtext DEFAULT NULL,
  delivery varchar(16) NOT NULL,
  delivered_via varchar(12) DEFAULT NULL,
  read_at datetime DEFAULT NULL,
  email_message_id varchar(255) DEFAULT NULL,
  email_in_reply_to varchar(255) DEFAULT NULL,
  inbound_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  edited_at datetime DEFAULT NULL,
  deleted_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY conversation_seq (conversation_id,seq),
  KEY email_message_id (email_message_id(191)),
  KEY created_at (created_at)
) $charset;",
            'attachments' => "CREATE TABLE {$p}attachments (
  $id,
  message_id bigint(20) unsigned DEFAULT NULL,
  conversation_id bigint(20) unsigned DEFAULT NULL,
  store_key varchar(255) NOT NULL,
  filename varchar(255) NOT NULL,
  mime varchar(100) NOT NULL,
  bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  sha256 char(64) DEFAULT NULL,
  inline_cid varchar(255) DEFAULT NULL,
  quarantined tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY message_id (message_id),
  KEY conversation_id (conversation_id)
) $charset;",
            'operator_presence' => "CREATE TABLE {$p}operator_presence (
  user_id bigint(20) unsigned NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'offline',
  toggle_on tinyint(1) NOT NULL DEFAULT 0,
  last_heartbeat_at datetime DEFAULT NULL,
  last_activity_at datetime DEFAULT NULL,
  last_assigned_at datetime DEFAULT NULL,
  toggled_at datetime DEFAULT NULL,
  max_chats smallint(5) unsigned NOT NULL DEFAULT 0,
  groups_json text DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (user_id)
) $charset;",
            'ai_agents' => "CREATE TABLE {$p}ai_agents (
  $id,
  name varchar(191) NOT NULL,
  provider varchar(32) NOT NULL,
  model varchar(191) NOT NULL,
  fallback_model varchar(191) DEFAULT NULL,
  tone varchar(32) DEFAULT NULL,
  instructions longtext DEFAULT NULL,
  sources longtext DEFAULT NULL,
  handoff longtext DEFAULT NULL,
  budget_month_usd decimal(10,2) NOT NULL DEFAULT 20.00,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id)
) $charset;",
            'ai_usage' => "CREATE TABLE {$p}ai_usage (
  $id,
  conversation_id bigint(20) unsigned DEFAULT NULL,
  message_id bigint(20) unsigned DEFAULT NULL,
  purpose varchar(16) NOT NULL,
  model varchar(191) NOT NULL,
  in_tokens int(10) unsigned NOT NULL DEFAULT 0,
  out_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cache_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cost_usd decimal(12,6) NOT NULL DEFAULT 0,
  cost_source varchar(40) DEFAULT NULL,
  ttft_ms int(10) unsigned DEFAULT NULL,
  duration_ms int(10) unsigned DEFAULT NULL,
  outcome varchar(20) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY conversation_id (conversation_id)
) $charset;",
            'kb_chunks' => "CREATE TABLE {$p}kb_chunks (
  $id,
  post_id bigint(20) unsigned NOT NULL,
  section smallint(5) unsigned NOT NULL DEFAULT 1,
  post_type varchar(20) NOT NULL,
  url text NOT NULL,
  anchor varchar(191) DEFAULT NULL,
  title text NOT NULL,
  heading text DEFAULT NULL,
  product varchar(64) DEFAULT NULL,
  text longtext NOT NULL,
  embedding longblob DEFAULT NULL,
  embed_model varchar(100) DEFAULT NULL,
  content_hash char(64) NOT NULL,
  post_modified datetime DEFAULT NULL,
  indexed_at datetime NOT NULL,
  excluded tinyint(1) NOT NULL DEFAULT 0,
  excluded_reason varchar(20) DEFAULT NULL,
  doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
  site_id bigint(20) unsigned NOT NULL DEFAULT 1,
  embed_bits blob DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY doc_id (doc_id),
  KEY excluded (excluded),
  KEY content_hash (content_hash),
  FULLTEXT KEY search (title,heading,text)
) $charset;",
            'kb_docs' => "CREATE TABLE {$p}kb_docs (
  $id,
  site_id bigint(20) unsigned NOT NULL DEFAULT 1,
  kind varchar(16) NOT NULL DEFAULT 'post',
  remote_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_id bigint(20) unsigned DEFAULT NULL,
  post_type varchar(40) NOT NULL DEFAULT '',
  url text NOT NULL,
  url_key varchar(64) NOT NULL DEFAULT '',
  title text NOT NULL,
  modified_at datetime DEFAULT NULL,
  noindex tinyint(1) NOT NULL DEFAULT 0,
  canonical text DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT 'listed',
  reason varchar(191) DEFAULT NULL,
  flags varchar(191) DEFAULT NULL,
  skipped tinyint(1) NOT NULL DEFAULT 0,
  allowed tinyint(1) NOT NULL DEFAULT 0,
  twin_of bigint(20) unsigned DEFAULT NULL,
  content_hash char(64) DEFAULT NULL,
  sections smallint(5) unsigned NOT NULL DEFAULT 0,
  chars int(10) unsigned NOT NULL DEFAULT 0,
  checked_at datetime DEFAULT NULL,
  fetched_at datetime DEFAULT NULL,
  indexed_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  source_id bigint(20) unsigned NOT NULL DEFAULT 0,
  etag varchar(191) DEFAULT NULL,
  last_modified varchar(64) DEFAULT NULL,
  lastmod varchar(64) DEFAULT NULL,
  next_fetch datetime DEFAULT NULL,
  failures smallint(5) unsigned NOT NULL DEFAULT 0,
  alias_of bigint(20) unsigned DEFAULT NULL,
  held smallint(5) unsigned NOT NULL DEFAULT 0,
  depth tinyint(3) unsigned NOT NULL DEFAULT 0,
  body longtext DEFAULT NULL,
  listed_at datetime DEFAULT NULL,
  ref varchar(191) DEFAULT NULL,
  size bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY site_kind_remote (site_id,kind,remote_id),
  KEY url_key (url_key),
  KEY status (status),
  KEY post_id (post_id),
  KEY site_status (site_id,status),
  KEY source_status (source_id,status),
  KEY next_fetch (next_fetch)
) $charset;",
            'shortcuts' => "CREATE TABLE {$p}shortcuts (
  $id,
  bang varchar(64) NOT NULL,
  title varchar(191) NOT NULL,
  body longtext NOT NULL,
  tags text DEFAULT NULL,
  owner_user_id bigint(20) unsigned DEFAULT NULL,
  uses int(10) unsigned NOT NULL DEFAULT 0,
  actions longtext DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY bang (bang)
) $charset;",
            'reminders' => "CREATE TABLE {$p}reminders (
  $id,
  conversation_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  due_at datetime NOT NULL,
  note text DEFAULT NULL,
  created_at datetime NOT NULL,
  done_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY due (done_at,due_at),
  KEY conversation_id (conversation_id)
) $charset;",
            'events' => "CREATE TABLE {$p}events (
  $id,
  channel varchar(191) NOT NULL,
  type varchar(64) NOT NULL,
  payload text DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY channel_id (channel,id),
  KEY created_at (created_at)
) $charset;",
            'audit' => "CREATE TABLE {$p}audit (
  $id,
  user_id bigint(20) unsigned DEFAULT NULL,
  action varchar(64) NOT NULL,
  object varchar(32) DEFAULT NULL,
  object_id bigint(20) unsigned DEFAULT NULL,
  data longtext DEFAULT NULL,
  ip_hash char(64) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY object (object,object_id)
) $charset;",
            'counters' => "CREATE TABLE {$p}counters (
  name varchar(32) NOT NULL,
  value bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (name)
) $charset;",
            'locks' => "CREATE TABLE {$p}locks (
  name varchar(191) NOT NULL,
  owner char(32) NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (name)
) $charset;",
        ];
    }
}
