<?php
/**
 * Remove only free-edition preferences. Retain legacy data and Pro licences.
 *
 * @package CartMuseFree
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'cartmuse_free_settings' );
delete_option( 'cartmuse_free_version' );
