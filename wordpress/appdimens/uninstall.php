<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $appdimens_site) {
        switch_to_blog((int) $appdimens_site);
        delete_option('appdimens');
        restore_current_blog();
    }
} else {
    delete_option('appdimens');
}
// The generated CSS is in transients, which expire by themselves within a week.
