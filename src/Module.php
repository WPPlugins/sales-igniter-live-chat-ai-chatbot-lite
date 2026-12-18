<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat;

/** A feature area of the plugin. `register()` adds its hooks; it runs on `plugins_loaded`. */
interface Module
{
    public function register(Plugin $plugin): void;
}
