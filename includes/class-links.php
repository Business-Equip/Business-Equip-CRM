<?php
/**
 * Links on records: any number of web addresses, each with a link type.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; values change on every edit so object caching adds little.

/**
 * Stores, checks and shows the value of 'links' fields.
 *
 * A link is an array of type_id, name and url. type_id is a link type from
 * Settings, 0 for "Other" (described by the free-text name) or null when no
 * type was chosen, which is only valid until the form is checked.
 */
final class Links {

	/**
	 * Lookup list holding the link types.
	 */
	public const LIST_KEY = 'link_type';

	/**
	 * The built-in type with a free-text name. Every record type offers it.
	 */
	public const OTHER = 0;

	/**
	 * Longest name kept.
	 */
	private const NAME_LENGTH = 191;

	/**
	 * Entities that have links, as key => plural label.
	 *
	 * @return array<string, string>
	 */
	public static function entities(): array {
		$entities = array();
		foreach ( Entities::all() as $entity ) {
			if ( null !== self::column( $entity ) ) {
				$entities[ $entity->key ] = $entity->plural;
			}
		}

		return $entities;
	}

	/**
	 * The column of an entity's links field.
	 *
	 * @param Entity $entity Entity.
	 * @return string|null Null when the entity has no links.
	 */
	public static function column( Entity $entity ): ?string {
		foreach ( $entity->fields as $column => $field ) {
			if ( 'links' === $field['type'] ) {
				return $column;
			}
		}

		return null;
	}

	/**
	 * Active link types offered for an entity, without "Other".
	 *
	 * @param string $entity_key Entity key.
	 * @return array<int, string> ID => label.
	 */
	public static function types( string $entity_key ): array {
		$types = array();
		foreach ( Lookups::all( self::LIST_KEY, true ) as $row ) {
			if ( in_array( $entity_key, self::type_entities( $row ), true ) ) {
				$types[ (int) $row['id'] ] = (string) $row['label'];
			}
		}

		return $types;
	}

	/**
	 * Entity keys a link type is offered for.
	 *
	 * @param array<string, mixed> $row Lookup row.
	 * @return string[]
	 */
	public static function type_entities( array $row ): array {
		return array_values( array_filter( explode( ',', (string) ( $row['entities'] ?? '' ) ), 'strlen' ) );
	}

	/**
	 * Label of a link: its type, or the free-text name of an "Other" link.
	 *
	 * @param array{type_id: int|null, name: string, url: string} $link Link.
	 * @return string Empty for an "Other" link without a name.
	 */
	public static function label( array $link ): string {
		return $link['type_id'] ? Lookups::label( $link['type_id'] ) : $link['name'];
	}

	/**
	 * Read a list of links that was stored, submitted by the form or sent by an AI client.
	 *
	 * @param mixed $value Array of links.
	 * @return array<int, array{type_id: int|null, name: string, url: string}>
	 */
	public static function normalise( $value ): array {
		$links = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row  = array_map( static fn( $item ): string => is_scalar( $item ) ? trim( (string) $item ) : '', $row );
			$url  = $row['url'] ?? '';
			$name = $row['name'] ?? '';
			$type = self::read_type( $row );

			// The form always has an empty row; a chosen type or a name means the URL was forgotten.
			if ( '' !== $url || '' !== $name || $type ) {
				$links[] = array(
					'type_id' => $type,
					'name'    => $type ? '' : $name,
					'url'     => $url,
				);
			}
		}

		return $links;
	}

	/**
	 * The type of a submitted link: an ID, "other", or a type's label.
	 *
	 * @param array<string, string> $row Submitted link.
	 * @return int|null
	 */
	private static function read_type( array $row ): ?int {
		if ( isset( $row['type_id'] ) ) {
			if ( 'other' === $row['type_id'] || '0' === $row['type_id'] ) {
				return self::OTHER;
			}
			return absint( $row['type_id'] ) > 0 ? absint( $row['type_id'] ) : null;
		}

		if ( ! isset( $row['type'] ) || '' === $row['type'] || 0 === strcasecmp( $row['type'], 'other' ) ) {
			return self::OTHER;
		}

		foreach ( Lookups::all( self::LIST_KEY ) as $type ) {
			if ( 0 === strcasecmp( (string) $type['label'], $row['type'] ) ) {
				return (int) $type['id'];
			}
		}

		return null;
	}

	/**
	 * Sanitise a submitted list of links.
	 *
	 * Addresses that are not web links are kept (as plain text) so validation can report them.
	 *
	 * @param mixed $raw Raw value.
	 * @return array<int, array{type_id: int|null, name: string, url: string}>
	 */
	public static function sanitize( $raw ): array {
		$links = self::normalise( $raw );
		foreach ( $links as &$link ) {
			$url          = self::web_url( $link['url'] );
			$link['url']  = '' !== $url ? $url : sanitize_text_field( $link['url'] );
			$link['name'] = mb_substr( sanitize_text_field( $link['name'] ), 0, self::NAME_LENGTH );
		}
		unset( $link );

		return $links;
	}

	/**
	 * Clean a web address, adding https:// when it was left out.
	 *
	 * @param string $url Typed address.
	 * @return string http(s) URL, or '' if the value is not a web address.
	 */
	private static function web_url( string $url ): string {
		if ( '' === $url || preg_match( '/\s/', $url ) ) {
			return '';
		}

		$full = Fields::with_scheme( $url );
		$host = (string) wp_parse_url( $full, PHP_URL_HOST );

		// Without a typed scheme, a single word such as "homepage" or an email address is not a web address.
		$is_bare = $full !== $url;
		$is_host = 'localhost' === $host || str_contains( $host, '.' );
		if ( '' === $host || ( $is_bare && ( ! $is_host || null !== wp_parse_url( $full, PHP_URL_USER ) ) ) ) {
			return '';
		}

		return esc_url_raw( $full, array( 'http', 'https' ) );
	}

	/**
	 * Check a list of links.
	 *
	 * @param Entity $entity   Entity the links are on.
	 * @param mixed  $value    Sanitised links.
	 * @param mixed  $existing Links stored now, whose types may be kept even if no longer offered.
	 * @return string Error message, or '' when every link is fine.
	 */
	public static function error( Entity $entity, $value, $existing ): string {
		$allowed  = array_merge(
			array( self::OTHER ),
			array_keys( self::types( $entity->key ) ),
			array_column( self::normalise( $existing ), 'type_id' )
		);
		$messages = array();
		$invalid  = array();

		foreach ( self::normalise( $value ) as $link ) {
			if ( '' === $link['url'] ) {
				/* translators: %s: link type or name. */
				$messages[] = sprintf( __( 'Please enter the URL for "%s".', 'business-equip-crm' ), self::label( $link ) );
				continue;
			}

			if ( '' === self::web_url( $link['url'] ) ) {
				$invalid[] = $link['url'];
			}

			if ( null === $link['type_id'] ) {
				/* translators: %s: URL. */
				$messages[] = sprintf( __( 'Please choose a link type for %s.', 'business-equip-crm' ), $link['url'] );
			} elseif ( ! in_array( $link['type_id'], $allowed, true ) ) {
				$messages[] = sprintf(
					/* translators: 1: URL, 2: plural record type. */
					__( 'The link type chosen for %1$s is not available for %2$s.', 'business-equip-crm' ),
					$link['url'],
					strtolower( $entity->plural )
				);
			}
		}

		if ( $invalid ) {
			/* translators: %s: values that are not web addresses. */
			$messages[] = sprintf( __( 'These are not web addresses: %s.', 'business-equip-crm' ), implode( ', ', $invalid ) );
		}

		return implode( ' ', $messages );
	}

	/**
	 * Links as safe HTML.
	 *
	 * @param mixed $value Links.
	 * @return string Escaped HTML, or '' without links.
	 */
	public static function display( $value ): string {
		$items = '';
		foreach ( self::normalise( $value ) as $link ) {
			$label   = self::label( $link );
			$address = untrailingslashit( (string) preg_replace( '#^https?://#', '', $link['url'] ) );
			$short   = mb_strlen( $address ) > 60 ? mb_substr( $address, 0, 59 ) . '…' : $address;

			$items .= '<li><a href="' . esc_url( $link['url'] ) . '" title="' . esc_attr( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '' !== $label ? $label : $short ) . '</a>';
			if ( '' !== $label ) {
				$items .= ' <span class="be-crm__muted">' . esc_html( $short ) . '</span>';
			}
			$items .= '</li>';
		}

		return '' === $items ? '' : '<ul class="be-crm__link-list">' . $items . '</ul>';
	}

	/**
	 * Links as plain text.
	 *
	 * @param mixed $value Links.
	 * @return string
	 */
	public static function text( $value ): string {
		$items = array();
		foreach ( self::normalise( $value ) as $link ) {
			$label   = self::label( $link );
			$items[] = '' !== $label ? $label . ' (' . $link['url'] . ')' : $link['url'];
		}

		return implode( ', ', $items );
	}

	/**
	 * Links for an AI client, with the type spelled out.
	 *
	 * @param mixed $value Links.
	 * @return array<int, array{type_id: int|null, type: string, name: string, url: string}>
	 */
	public static function for_client( $value ): array {
		return array_map(
			static fn( array $link ): array => array(
				'type_id' => $link['type_id'],
				'type'    => $link['type_id'] ? Lookups::label( $link['type_id'] ) : 'Other',
				'name'    => $link['name'],
				'url'     => $link['url'],
			),
			self::normalise( $value )
		);
	}

	/**
	 * Echo the rows of inputs for a list of links.
	 *
	 * There is always one empty row, so a link can be added without JavaScript.
	 *
	 * @param string               $id         Element ID.
	 * @param string               $name       Input name.
	 * @param array<string, mixed> $field      Field definition.
	 * @param mixed                $value      Current links.
	 * @param string               $entity_key Entity key.
	 * @return void
	 */
	public static function control( string $id, string $name, array $field, $value, string $entity_key ): void {
		$types   = self::types( $entity_key );
		$empty   = array(
			'type_id' => null,
			'name'    => '',
			'url'     => '',
		);
		$links   = self::normalise( $value );
		$links[] = $empty;

		echo '<fieldset class="be-crm__links" id="' . esc_attr( $id ) . '" data-links data-next="' . esc_attr( (string) count( $links ) ) . '">';
		echo '<legend>' . esc_html( $field['label'] ) . '</legend>';
		echo '<div data-links-rows>';
		foreach ( $links as $index => $link ) {
			self::row( $id . '-' . $index, $name . '[' . $index . ']', $types, $link );
		}
		echo '</div>';
		echo '<template>';
		self::row( $id . '-__index__', $name . '[__index__]', $types, $empty );
		echo '</template>';
		echo '<button type="button" class="be-crm__button be-crm__button--small" data-links-add hidden>' . esc_html__( 'Add another link', 'business-equip-crm' ) . '</button>';
		echo '</fieldset>';
	}

	/**
	 * Echo one row of link inputs.
	 *
	 * @param string                                              $id    Element ID prefix.
	 * @param string                                              $name  Input name prefix.
	 * @param array<int, string>                                  $types Link types offered.
	 * @param array{type_id: int|null, name: string, url: string} $link  Link.
	 * @return void
	 */
	private static function row( string $id, string $name, array $types, array $link ): void {
		$type = $link['type_id'];

		// Keep a type that is no longer offered here.
		if ( $type && ! isset( $types[ $type ] ) ) {
			$types[ $type ] = Lookups::label( $type );
		}

		echo '<div class="be-crm__link-row" data-links-row>';

		echo '<div><label for="' . esc_attr( $id . '-type' ) . '">' . esc_html__( 'Link type', 'business-equip-crm' ) . '</label>';
		echo '<select id="' . esc_attr( $id . '-type' ) . '" name="' . esc_attr( $name . '[type_id]' ) . '" data-links-type>';
		echo '<option value="">' . esc_html__( '— Select —', 'business-equip-crm' ) . '</option>';
		foreach ( $types as $type_id => $label ) {
			echo '<option value="' . esc_attr( (string) $type_id ) . '"' . selected( $type, $type_id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '<option value="other"' . selected( $type, self::OTHER, false ) . '>' . esc_html__( 'Other', 'business-equip-crm' ) . '</option>';
		echo '</select></div>';

		echo '<div data-links-name><label for="' . esc_attr( $id . '-name' ) . '">' . esc_html__( 'Other: what is it?', 'business-equip-crm' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $id . '-name' ) . '" name="' . esc_attr( $name . '[name]' ) . '" value="' . esc_attr( $link['name'] ) . '" maxlength="' . esc_attr( (string) self::NAME_LENGTH ) . '"></div>';

		echo '<div class="be-crm__link-url"><label for="' . esc_attr( $id . '-url' ) . '">' . esc_html__( 'URL', 'business-equip-crm' ) . '</label>';
		echo '<input type="text" inputmode="url" id="' . esc_attr( $id . '-url' ) . '" name="' . esc_attr( $name . '[url]' ) . '" value="' . esc_attr( $link['url'] ) . '" placeholder="https://"></div>';

		echo '<button type="button" class="be-crm__button be-crm__button--small" data-links-remove hidden aria-label="' . esc_attr__( 'Remove this link', 'business-equip-crm' ) . '">' . esc_html__( 'Remove', 'business-equip-crm' ) . '</button>';
		echo '</div>';
	}

	/**
	 * Stored links of several records.
	 *
	 * @param string $entity_key Entity key.
	 * @param int[]  $ids        Record IDs.
	 * @return array<int, array<int, array{type_id: int|null, name: string, url: string}>> Record ID => links.
	 */
	public static function for_records( string $entity_key, array $ids ): array {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only %d placeholders are added.
				'SELECT object_id, type_id, name, url FROM %i WHERE object_type = %s AND object_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC',
				array_merge( array( Schema::table_name( 'links' ), $entity_key ), $ids )
			),
			ARRAY_A
		);

		$links = array();
		foreach ( (array) $rows as $row ) {
			$links[ (int) $row['object_id'] ][] = array(
				'type_id' => (int) $row['type_id'],
				'name'    => (string) $row['name'],
				'url'     => (string) $row['url'],
			);
		}

		return $links;
	}

	/**
	 * Replace a record's links.
	 *
	 * @param string $entity_key Entity key.
	 * @param int    $id         Record ID.
	 * @param mixed  $value      New links.
	 * @return bool
	 */
	public static function save( string $entity_key, int $id, $value ): bool {
		global $wpdb;

		$links = self::normalise( $value );
		if ( ( self::for_records( $entity_key, array( $id ) )[ $id ] ?? array() ) === $links ) {
			return true;
		}

		$table = Schema::table_name( 'links' );
		$last  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE object_type = %s AND object_id = %d', $table, $entity_key, $id ) );
		$now   = current_time( 'mysql', true );

		// Add the new list before removing the old one, so a failure loses nothing.
		foreach ( $links as $link ) {
			$ok = $wpdb->insert(
				$table,
				array(
					'object_type' => $entity_key,
					'object_id'   => $id,
					'type_id'     => (int) $link['type_id'],
					'name'        => $link['name'],
					'url'         => $link['url'],
					'created_at'  => $now,
					'updated_at'  => $now,
					'created_by'  => get_current_user_id(),
				),
				array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%d' )
			);
			if ( ! $ok ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE object_type = %s AND object_id = %d AND id > %d', $table, $entity_key, $id, $last ) );
				return false;
			}
		}

		return false !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE object_type = %s AND object_id = %d AND id <= %d', $table, $entity_key, $id, $last ) );
	}

	/**
	 * Delete a record's links.
	 *
	 * @param string $entity_key Entity key.
	 * @param int    $id         Record ID.
	 * @return void
	 */
	public static function delete( string $entity_key, int $id ): void {
		global $wpdb;

		$wpdb->delete(
			Schema::table_name( 'links' ),
			array(
				'object_type' => $entity_key,
				'object_id'   => $id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Number of links of a type.
	 *
	 * @param int $type_id Link type ID.
	 * @return int
	 */
	public static function count_type( int $type_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type_id = %d', Schema::table_name( 'links' ), $type_id ) );
	}

	/**
	 * Move the addresses held in columns before database version 15 into the links table.
	 *
	 * Organisation websites and product URLs become Website links. Action links
	 * (one per line: URL, tab, optional name) become Other links with that name.
	 * The old columns are left in place, no longer used. Running it again adds nothing.
	 *
	 * @return void
	 */
	public static function migrate(): void {
		global $wpdb;

		$website = 0;
		foreach ( Lookups::all( self::LIST_KEY ) as $row ) {
			if ( 'Website' === $row['label'] ) {
				$website = (int) $row['id'];
			}
		}

		$columns = array(
			'organisations' => 'website',
			'products'      => 'url',
			'actions'       => 'links',
		);
		foreach ( $columns as $entity_key => $column ) {
			$table = Schema::table_name( $entity_key );
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) ) ) {
				continue;
			}

			$rows   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, %i AS value FROM %i WHERE %i <> ''", $column, $table, $column ), ARRAY_A );
			$linked = self::for_records( $entity_key, array_map( 'intval', array_column( $rows, 'id' ) ) );
			foreach ( $rows as $row ) {
				if ( isset( $linked[ (int) $row['id'] ] ) ) {
					continue;
				}

				$links = array();
				foreach ( explode( "\n", (string) $row['value'] ) as $line ) {
					$parts   = 'actions' === $entity_key ? explode( "\t", $line, 2 ) : array( Fields::with_scheme( trim( $line ) ) );
					$links[] = array(
						'type_id' => 'actions' === $entity_key ? self::OTHER : $website,
						'name'    => mb_substr( $parts[1] ?? '', 0, self::NAME_LENGTH ),
						'url'     => $parts[0],
					);
				}
				self::save( $entity_key, (int) $row['id'], $links );
			}
		}
	}
}
