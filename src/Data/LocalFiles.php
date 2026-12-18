<?php

declare(strict_types=1);

namespace SalesIgniter\LiveChat\Data;

/** The plugin's own private files live on this server, so they need no FTP details: WordPress's direct file methods. */
final class LocalFiles
{
    public static function direct(): \WP_Filesystem_Direct
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        return new \WP_Filesystem_Direct(null);
    }
}
