<?php
/**
 * Remove SharkConnect data on uninstall.
 *
 * @package SharkConnect
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sharkconnect_settings' );
