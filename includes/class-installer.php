<?php
/**
 * Installer: creates and upgrades database tables, roles and default data.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Handles activation and schema upgrades.
 */
final class Installer {

	/**
	 * Option that stores the installed schema version.
	 */
	public const DB_VERSION_OPTION = 'be_crm_db_version';

	/**
	 * Roles that receive the CRM capability by default.
	 */
	private const DEFAULT_ROLES = array( 'administrator' );

	/**
	 * Role for the WordPress user an AI assistant signs in as: CRM access only.
	 */
	public const AI_ROLE = 'be_crm_ai';

	/**
	 * Default entries for the editable lookup lists.
	 */
	private const DEFAULT_LOOKUPS = array(
		'product_type' => array( 'Website', 'CRM', 'Database', 'Domain', 'Other' ),
		'platform'     => array( 'WP Engine', '20i', 'Other' ),
		'link_type'    => array( 'Website', 'LinkedIn', 'Facebook', 'Instagram', 'X (Twitter)', 'YouTube', 'Xero Account', 'Google Drive', 'Documentation', 'Staging site', 'Admin login', 'Email' ),
	);

	/**
	 * Record types each default link type is offered for.
	 */
	private const DEFAULT_LINK_ENTITIES = array(
		'Website'       => 'organisations,contacts,projects,products,actions,interactions',
		'LinkedIn'      => 'organisations,contacts',
		'Facebook'      => 'organisations,contacts',
		'Instagram'     => 'organisations,contacts',
		'X (Twitter)'   => 'organisations,contacts',
		'YouTube'       => 'organisations,contacts',
		'Xero Account'  => 'organisations',
		'Google Drive'  => 'organisations,projects,products,actions,interactions',
		'Documentation' => 'projects,products,actions,interactions',
		'Staging site'  => 'projects,products',
		'Admin login'   => 'products',
		'Email'         => 'interactions',
	);

	/**
	 * Activation hook callback.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::install();
	}

	/**
	 * Run the installer if the stored schema version is out of date.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== BE_CRM_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create or update tables, capabilities and default data.
	 *
	 * @return void
	 */
	public static function install(): void {
		self::create_tables();
		self::add_capabilities();
		self::add_ai_role();
		self::seed_lookups();

		// Every contact has a role at its main organisation.
		Contact_Roles::backfill();

		// The primary contact moved from the contact to its role in version 14.
		$previous = (int) get_option( self::DB_VERSION_OPTION );
		if ( $previous > 0 && $previous < 14 ) {
			Contact_Roles::migrate_primary();
		}

		// Organisation websites, product URLs and action links moved to the links table in version 15.
		if ( $previous > 0 && $previous < 15 ) {
			Links::migrate();
		}

		// Email templates were added in version 19. Only then, so that deleting them all is respected.
		if ( $previous < 19 ) {
			Email_Templates::seed();
		}

		// Interactions were added in version 20.
		if ( $previous > 0 && $previous < 20 ) {
			self::offer_links_on_interactions();
		}

		// Version 20 saved links to emails that Gmail could not open.
		if ( 20 === $previous ) {
			Interactions::repair_links();
		}

		// Fix the amounts of time already marked as invoiced.
		Time_Reports::sync_invoiced_amounts();

		update_option( self::DB_VERSION_OPTION, BE_CRM_DB_VERSION );
	}

	/**
	 * Create or update all plugin tables using dbDelta.
	 *
	 * @return void
	 */
	private static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		foreach ( Schema::tables() as $name => $columns ) {
			$table = Schema::table_name( $name );
			dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) {$charset_collate};" );
		}
	}

	/**
	 * Give the CRM capability to the default roles.
	 *
	 * @return void
	 */
	private static function add_capabilities(): void {
		foreach ( self::DEFAULT_ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( $role instanceof \WP_Role ) {
				$role->add_cap( Plugin::CAPABILITY );
			}
		}
	}

	/**
	 * Add the "CRM AI assistant" role: can use the CRM, nothing else on the site.
	 *
	 * @return void
	 */
	private static function add_ai_role(): void {
		$capabilities = array(
			'read'             => true,
			Plugin::CAPABILITY => true,
		);

		$role = get_role( self::AI_ROLE );
		if ( ! $role instanceof \WP_Role ) {
			// Role names are stored untranslated; this can run before translations may load.
			add_role( self::AI_ROLE, 'CRM AI assistant', $capabilities );
			return;
		}

		foreach ( $capabilities as $capability => $grant ) {
			$role->add_cap( $capability, $grant );
		}
	}

	/**
	 * Offer the default link types that suit interactions there, and add the Email type.
	 *
	 * @return void
	 */
	private static function offer_links_on_interactions(): void {
		$existing = array_column( Lookups::all( Links::LIST_KEY ), null, 'label' );

		foreach ( self::DEFAULT_LINK_ENTITIES as $label => $entities ) {
			if ( ! in_array( 'interactions', explode( ',', $entities ), true ) ) {
				continue;
			}

			$row = $existing[ $label ] ?? null;
			if ( $row ) {
				$offered = array_unique( array_merge( Links::type_entities( $row ), array( 'interactions' ) ) );
				Lookups::update( (int) $row['id'], (string) $row['label'], (int) $row['sort_order'], (bool) (int) $row['is_active'], implode( ',', $offered ) );
			} elseif ( Interactions::EMAIL_LINK === $label ) {
				$order = $existing ? max( array_map( 'intval', array_column( $existing, 'sort_order' ) ) ) + 1 : 0;
				Lookups::add( Links::LIST_KEY, $label, $order, $entities );
			}
		}
	}

	/**
	 * Insert default lookup entries if a list is empty.
	 *
	 * @return void
	 */
	private static function seed_lookups(): void {
		global $wpdb;

		$table = Schema::table_name( 'lookups' );
		$now   = current_time( 'mysql', true );

		foreach ( self::DEFAULT_LOOKUPS as $list_key => $labels ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Install-time check on a custom table.
			$count = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE list_key = %s', $table, $list_key )
			);

			if ( $count > 0 ) {
				continue;
			}

			foreach ( $labels as $order => $label ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
				$wpdb->insert(
					$table,
					array(
						'list_key'   => $list_key,
						'label'      => $label,
						'sort_order' => $order,
						'is_active'  => 1,
						'entities'   => 'link_type' === $list_key ? self::DEFAULT_LINK_ENTITIES[ $label ] : '',
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id(),
					),
					array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d' )
				);
			}
		}
	}
}
