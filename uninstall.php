<?php
/**
 * Runs when the plugin is deleted from WordPress. Removes plugin settings.
 * Per-product "stock units" values are kept, so re-installing keeps your setup.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'wcscr_settings' );
