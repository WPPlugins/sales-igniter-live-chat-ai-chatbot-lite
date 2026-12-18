<?php
/**
 * Runs when the plugin is deleted. Capabilities, the role and scheduled events go; chat data (tables, every silc_
 * option, transient and user meta, the private files) only when the "Delete all chat data when the plugin is deleted"
 * setting is on. See Install\Uninstaller.
 *
 * Nothing at all goes while another plugin that carries its own copy of this one is installed: it still runs on this
 * data, and on the role and capabilities.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

if (PHP_VERSION_ID < 80100) {
    return;
}

if ((array) glob(WP_PLUGIN_DIR . '/*/lib/sales-igniter-live-chat-ai-chatbot-lite/sales-igniter-live-chat-ai-chatbot-lite.php') !== []
    || (array) glob(WP_PLUGIN_DIR . '/*/lib/sales-igniter-live-chat-lite/sales-igniter-live-chat-lite.php') !== []) {
    return;
}

// deleted in one go with a plugin that carries a copy of this one: that copy's loader, same class name, is loaded already
if (! class_exists('ComposerAutoloaderInitSilcChatLite', false)) {
    require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'SalesIgniter\\LiveChat\\';
    if (strncmp($class, $prefix, strlen($prefix)) === 0) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
if (! defined('SILC_DIR')) {
    define('SILC_DIR', __DIR__ . '/');
}

\SalesIgniter\LiveChat\Install\Uninstaller::run();
