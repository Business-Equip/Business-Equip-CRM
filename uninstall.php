<?php
/**
 * Uninstall Business Equip CRM.
 *
 * Always removes the plugin's capability and options. CRM data (the custom
 * tables and uploaded files) is only deleted when this line is added to wp-config.php first:
 *
 *     define( 'BE_CRM_REMOVE_DATA', true );
 *
 * This protects client records from being lost by an accidental uninstall.
 *
 * @package BusinessEquip\CRM
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( wp_roles()->role_objects as $be_crm_role ) {
	$be_crm_role->remove_cap( 'manage_be_crm' );
}

remove_role( 'be_crm_ai' );

delete_metadata( 'user', 0, 'be_crm_list_state', '', true );

delete_option( 'be_crm_db_version' );
delete_option( 'be_crm_xero' );
delete_option( 'be_crm_xero_sync' );
delete_option( 'be_crm_xero_contacts' );
delete_option( 'be_crm_xero_lock' );
delete_option( 'be_crm_gmail' );
delete_option( 'be_crm_email_signature' );
wp_unschedule_hook( 'be_crm_xero_sync' );

// A copy of figures held in Xero, so it goes with the connection.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'be_crm_xero_documents' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.

if ( defined( 'BE_CRM_REMOVE_DATA' ) && BE_CRM_REMOVE_DATA ) {
	foreach ( array( 'organisations', 'contacts', 'contact_roles', 'projects', 'products', 'actions', 'interactions', 'time_entries', 'notes', 'links', 'files', 'lookups', 'xero_write_offs', 'email_templates' ) as $be_crm_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'be_crm_' . $be_crm_table ) );
	}

	// Uploaded files.
	$be_crm_uploads = wp_upload_dir( null, false );
	$be_crm_files   = trailingslashit( $be_crm_uploads['basedir'] ) . 'be-crm-files';
	if ( is_dir( $be_crm_files ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( $be_crm_files, true );
		}
	}
}
