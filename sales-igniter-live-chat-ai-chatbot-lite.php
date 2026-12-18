<?php
/**
 * Plugin Name:       Sales Igniter Live Chat & AI Chatbot Lite
 * Plugin URI:        https://salesigniterchat.com/
 * Description:       Live chat for WordPress with an AI chatbot on your own API key: a full-screen inbox, contacts, saved replies and a message form for when nobody is online.
 * Version:           1.0.9
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Sales Igniter
 * Author URI:        https://rentalbookingsoftware.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sales-igniter-live-chat-ai-chatbot-lite
 */

defined('ABSPATH') || exit;

// another plugin carries a copy of this one and has loaded it already
if (defined('SILC_LITE')) {
    return;
}

if (PHP_VERSION_ID < 80100 || version_compare($GLOBALS['wp_version'] ?? '0', '6.6', '<')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('Sales Igniter Live Chat & AI Chatbot Lite needs WordPress 6.6 or newer and PHP 8.1 or newer, so it is not running.', 'sales-igniter-live-chat-ai-chatbot-lite')
            . '</p></div>';
    });

    return;
}

define('SILC_LITE', true);
define('SILC_VERSION', '1.0.9');
/**
 * The version of the hooks and classes other plugins build on. 2 (1.0.6): Rest\Controller::NAMESPACE is now
 * REST_NAMESPACE (PHP 8.6 deprecates a class constant named namespace).
 */
define('SILC_API_VERSION', 2);
/** The conversation-core commit in vendor-prefixed/, the same as in `conversation-core.REF`. */
define('SILC_CORE_REF', '5d92488845a2d880b15933f15aeba7a0257866a9');
define('SILC_FILE', __FILE__);
define('SILC_DIR', __DIR__ . '/');

require_once SILC_DIR . 'vendor-prefixed/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'SalesIgniter\\LiveChat\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = SILC_DIR . 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

register_activation_hook(__FILE__, [\SalesIgniter\LiveChat\Install\Installer::class, 'activate']);
register_deactivation_hook(__FILE__, [\SalesIgniter\LiveChat\Install\Installer::class, 'deactivate']);

add_action('plugins_loaded', [\SalesIgniter\LiveChat\Plugin::class, 'boot'], 5);
