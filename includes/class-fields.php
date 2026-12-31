<?php
/**
 * Field sanitising, validation, formatting and form inputs.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Helpers that work on the field definitions in Entity::$fields.
 */
final class Fields {

	/**
	 * Read, sanitise and prepare submitted values for an entity.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $input  Raw (unslashed) input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_input( Entity $entity, array $input ): array {
		$data = array();
		foreach ( $entity->fields as $column => $field ) {
			$data[ $column ] = self::sanitize( $field, $input[ $column ] ?? null );
		}

		return $entity->prepare( $data );
	}

	/**
	 * Sanitise one value.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $raw   Raw value.
	 * @return mixed
	 */
	public static function sanitize( array $field, $raw ) {
		if ( 'links' === $field['type'] ) {
			return Links::sanitize( $raw );
		}

		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';

		switch ( $field['type'] ) {
			case 'email':
				return sanitize_email( $raw );
			case 'url':
				return '' === $raw ? '' : esc_url_raw( self::with_scheme( $raw ) );
			case 'textarea':
				return sanitize_textarea_field( $raw );
			case 'repos':
				return self::sanitize_repos( $raw );
			case 'checkbox':
				return '' !== $raw && '0' !== $raw ? 1 : 0;
			case 'date':
				return self::valid_date( $raw ) ? $raw : null;
			case 'money':
				$raw = str_replace( array( ',', '£', ' ' ), '', $raw );
				return is_numeric( $raw ) ? round( (float) $raw, 2 ) : null;
			case 'month':
				$month = absint( $raw );
				return $month >= 1 && $month <= 12 ? $month : null;
			case 'duration':
				return self::parse_duration( $raw );
			case 'relation':
			case 'lookup':
			case 'user':
				$id = absint( $raw );
				return $id > 0 ? $id : null;
			case 'select':
				$raw = sanitize_key( $raw );
				return array_key_exists( $raw, $field['options'] ?? array() ) ? $raw : (string) ( $field['default'] ?? '' );
			default:
				return sanitize_text_field( $raw );
		}
	}

	/**
	 * Validate sanitised data.
	 *
	 * @param Entity               $entity   Entity.
	 * @param array<string, mixed> $data     Sanitised data.
	 * @param array<string, mixed> $existing Stored record being changed, if any.
	 * @return array<string, string> Column => error message.
	 */
	public static function validate( Entity $entity, array $data, array $existing = array() ): array {
		$errors = array();

		foreach ( $entity->fields as $column => $field ) {
			$value = $data[ $column ] ?? null;

			if ( ! empty( $field['required'] ) && ( null === $value || '' === $value ) ) {
				$errors[ $column ] = 'duration' === $field['type']
					? __( 'Please enter the time, e.g. 1:30 (hours and minutes) or 1.5 (hours).', 'business-equip-crm' )
					/* translators: %s: field label. */
					: sprintf( __( '%s is required.', 'business-equip-crm' ), $field['label'] );
				continue;
			}

			if ( null === $value || '' === $value ) {
				continue;
			}

			if ( 'email' === $field['type'] && ! is_email( $value ) ) {
				$errors[ $column ] = __( 'Please enter a valid email address.', 'business-equip-crm' );
			}

			if ( 'repos' === $field['type'] ) {
				$invalid = array_filter(
					self::lines( (string) $value ),
					static fn( string $line ): bool => '' === self::github_repo( $line )
				);
				if ( $invalid ) {
					$errors[ $column ] = sprintf(
						/* translators: %s: values that are not GitHub repositories. */
						__( 'These are not GitHub repositories: %s. Use owner/repo or a github.com link, one per line.', 'business-equip-crm' ),
						implode( ', ', $invalid )
					);
				}
			}

			if ( 'links' === $field['type'] ) {
				$link_error = Links::error( $entity, $value, $existing[ $column ] ?? null );
				if ( '' !== $link_error ) {
					$errors[ $column ] = $link_error;
				}
			}

			if ( 'relation' === $field['type'] && '' === Entities::get( $field['entity'] )->repository()->label( (int) $value ) ) {
				/* translators: %s: field label. */
				$errors[ $column ] = sprintf( __( 'Please choose a valid %s.', 'business-equip-crm' ), strtolower( $field['label'] ) );
			}

			if ( 'lookup' === $field['type'] && '' === Lookups::label( (int) $value ) ) {
				/* translators: %s: field label. */
				$errors[ $column ] = sprintf( __( 'Please choose a valid %s.', 'business-equip-crm' ), strtolower( $field['label'] ) );
			}

			if ( 'user' === $field['type'] && ! user_can( (int) $value, Plugin::CAPABILITY ) ) {
				$errors[ $column ] = __( 'Please choose a valid user.', 'business-equip-crm' );
			}
		}

		return array_merge( $errors, $entity->extra_errors( $data ) );
	}

	/**
	 * Format a value as safe HTML for display.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Stored value.
	 * @return string Escaped HTML.
	 */
	public static function display( array $field, $value ): string {
		if ( null === $value || '' === $value ) {
			return '<span class="be-crm__muted">&ndash;</span>';
		}

		switch ( $field['type'] ) {
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( $value ) . '</a>';
			case 'url':
				return '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( preg_replace( '#^https?://#', '', (string) $value ) ) . '</a>';
			case 'tel':
				return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $value ) ) . '">' . esc_html( $value ) . '</a>';
			case 'textarea':
				return wpautop( esc_html( $value ) );
			case 'repos':
				$items = '';
				foreach ( self::lines( (string) $value ) as $repo ) {
					$items .= '<li><a href="' . esc_url( 'https://github.com/' . $repo ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $repo ) . '</a></li>';
				}
				return '<ul class="be-crm__repo-list">' . $items . '</ul>';
			case 'links':
				$links = Links::display( $value );
				return '' === $links ? '<span class="be-crm__muted">&ndash;</span>' : $links;
			case 'relation':
				$entity = Entities::get( $field['entity'] );
				$label  = $entity->repository()->label( (int) $value );
				return '' === $label
					? '<span class="be-crm__muted">&ndash;</span>'
					: '<a href="' . esc_url( Router::link_from_here( $entity->key, (int) $value ) ) . '">' . esc_html( $label ) . '</a>';
			default:
				return esc_html( self::text( $field, $value ) );
		}
	}

	/**
	 * Format a value as plain text.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Stored value.
	 * @return string
	 */
	public static function text( array $field, $value ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}

		switch ( $field['type'] ) {
			case 'checkbox':
				return $value ? __( 'Yes', 'business-equip-crm' ) : __( 'No', 'business-equip-crm' );
			case 'date':
				return date_i18n( get_option( 'date_format' ), strtotime( (string) $value ) );
			case 'money':
				return '£' . number_format_i18n( (float) $value, 2 );
			case 'month':
				return self::months()[ (int) $value ] ?? '';
			case 'duration':
				return self::format_duration( (int) $value );
			case 'repos':
				return implode( ', ', self::lines( (string) $value ) );
			case 'links':
				return Links::text( $value );
			case 'select':
				return (string) ( $field['options'][ $value ] ?? $value );
			case 'lookup':
				return Lookups::label( (int) $value );
			case 'relation':
				return Entities::get( $field['entity'] )->repository()->label( (int) $value );
			case 'user':
				$user = get_userdata( (int) $value );
				return $user ? $user->display_name : '';
			default:
				return (string) $value;
		}
	}

	/**
	 * Echo the input for a field.
	 *
	 * @param string               $column Column name.
	 * @param array<string, mixed> $field  Field definition.
	 * @param mixed                $value  Current value.
	 * @param string               $error  Error message, if any.
	 * @param string               $entity Entity key.
	 * @return void
	 */
	public static function input( string $column, array $field, $value, string $error = '', string $entity = '' ): void {
		$id       = 'be-crm-' . $column;
		$name     = 'be_crm[' . $column . ']';
		$required = ! empty( $field['required'] );
		$links    = 'links' === $field['type'] ? $value : null;
		$value    = is_scalar( $value ) ? (string) $value : '';
		$wrap     = 'be-crm__field be-crm__field--' . $field['type'] . ( '' !== $error ? ' has-error' : '' );
		$show_if  = '';

		if ( ! empty( $field['show_if'] ) ) {
			$show_if = ' data-show-if="' . esc_attr( (string) wp_json_encode( $field['show_if'] ) ) . '"';
		}

		echo '<div class="' . esc_attr( $wrap ) . '"' . $show_if . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $show_if is escaped above.

		if ( 'checkbox' === $field['type'] ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
			echo '<label for="' . esc_attr( $id ) . '" class="be-crm__check">';
			echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( '1', $value, false ) . '> ';
			echo esc_html( $field['label'] ) . '</label>';
		} elseif ( 'links' === $field['type'] ) {
			Links::control( $id, $name, $field, $links, $entity );
		} else {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] );
			if ( $required ) {
				echo ' <span class="be-crm__required" aria-hidden="true">*</span>';
			}
			echo '</label>';
			self::control( $id, $name, $field, $value, $required );
		}

		if ( ! empty( $field['hint'] ) ) {
			echo '<p class="be-crm__hint">' . esc_html( $field['hint'] ) . '</p>';
		}

		if ( '' !== $error ) {
			echo '<p class="be-crm__error">' . esc_html( $error ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Echo the control element for a field.
	 *
	 * @param string               $id       Element ID.
	 * @param string               $name     Input name.
	 * @param array<string, mixed> $field    Field definition.
	 * @param string               $value    Current value.
	 * @param bool                 $required Whether required.
	 * @return void
	 */
	private static function control( string $id, string $name, array $field, string $value, bool $required ): void {
		$attrs = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' );

		switch ( $field['type'] ) {
			case 'textarea':
				echo '<textarea ' . $attrs . ' rows="5">' . esc_textarea( $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is escaped above.
				return;

			case 'repos':
				echo '<textarea ' . $attrs . ' rows="3" placeholder="' . esc_attr( "businessequip/business-equip-crm\nhttps://github.com/owner/repo" ) . '">' . esc_textarea( $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is escaped above.
				return;

			case 'select':
			case 'month':
			case 'lookup':
			case 'user':
			case 'relation':
				$filter = ! empty( $field['filter_by'] ) ? ' data-filter-by="be-crm-' . esc_attr( $field['filter_by'] ) . '"' : '';
				echo '<select ' . $attrs . $filter . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $filter are escaped above.
				// A required list without a default starts empty, so that it is chosen and not left on the first entry.
				if ( 'select' !== $field['type'] || ! $required || ! isset( $field['default'] ) ) {
					echo '<option value="">' . esc_html__( '— Select —', 'business-equip-crm' ) . '</option>';
				}
				foreach ( self::choices( $field, $value ) as $option_value => $option ) {
					printf(
						'<option value="%1$s"%2$s%3$s>%4$s</option>',
						esc_attr( (string) $option_value ),
						'' !== $option['filter'] ? ' data-filter="' . esc_attr( $option['filter'] ) . '"' : '',
						selected( (string) $option_value, $value, false ),
						esc_html( $option['label'] )
					);
				}
				echo '</select>';
				return;

			case 'date':
				echo '<input type="date" ' . $attrs . ' value="' . esc_attr( $value ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is escaped above.
				return;

			case 'money':
				echo '<input type="number" step="0.01" min="0" inputmode="decimal" ' . $attrs . self::default_from_attrs( $field ) . ' value="' . esc_attr( $value ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and the default-from attributes are escaped.
				return;

			case 'duration':
				$value = is_numeric( $value ) ? self::format_duration( (int) $value ) : $value;
				echo '<input type="text" ' . $attrs . ' value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'e.g. 1:30 or 1.5', 'business-equip-crm' ) . '" autocomplete="off" size="8">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is escaped above.
				echo '<p class="be-crm__hint">' . esc_html__( 'Hours and minutes (1:30), decimal hours (1.5) or 1h 30m / 45m.', 'business-equip-crm' ) . '</p>';
				return;

			default:
				$type = in_array( $field['type'], array( 'email', 'url', 'tel' ), true ) ? $field['type'] : 'text';
				if ( 'url' === $type ) {
					$type = 'text';
				}
				echo '<input type="' . esc_attr( $type ) . '" ' . $attrs . ' value="' . esc_attr( $value ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is escaped above.
		}
	}

	/**
	 * Choices for a dropdown field.
	 *
	 * @param array<string, mixed> $field   Field definition.
	 * @param string               $current Current value, kept as a choice even if it is no longer active.
	 * @return array<string|int, array{label: string, filter: string}>
	 */
	public static function choices( array $field, string $current = '' ): array {
		$choices = array();

		switch ( $field['type'] ) {
			case 'select':
				foreach ( $field['options'] ?? array() as $key => $label ) {
					$choices[ $key ] = array(
						'label'  => (string) $label,
						'filter' => '',
					);
				}
				break;

			case 'checkbox':
				$choices = array(
					1 => array(
						'label'  => __( 'Yes', 'business-equip-crm' ),
						'filter' => '',
					),
					0 => array(
						'label'  => __( 'No', 'business-equip-crm' ),
						'filter' => '',
					),
				);
				break;

			case 'month':
				foreach ( self::months() as $number => $label ) {
					$choices[ $number ] = array(
						'label'  => $label,
						'filter' => '',
					);
				}
				break;

			case 'lookup':
				foreach ( Lookups::options( (string) $field['list'] ) as $lookup_id => $label ) {
					$choices[ $lookup_id ] = array(
						'label'  => $label,
						'filter' => '',
					);
				}
				$current_id = absint( $current );
				if ( $current_id && ! isset( $choices[ $current_id ] ) && '' !== Lookups::label( $current_id ) ) {
					$choices[ $current_id ] = array(
						/* translators: %s: inactive list entry. */
						'label'  => sprintf( __( '%s (inactive)', 'business-equip-crm' ), Lookups::label( $current_id ) ),
						'filter' => '',
					);
				}
				break;

			case 'user':
				$users = get_users(
					array(
						'capability' => Plugin::CAPABILITY,
						'orderby'    => 'display_name',
						'fields'     => array( 'ID', 'display_name' ),
					)
				);
				foreach ( $users as $user ) {
					$choices[ (int) $user->ID ] = array(
						'label'  => (string) $user->display_name,
						'filter' => '',
					);
				}
				break;

			case 'relation':
				$related = Entities::get( $field['entity'] );
				$choices = $related->repository()->options( ! empty( $field['filter_by'] ) ? (string) $field['filter_by'] : '' );
				break;
		}

		return $choices;
	}

	/**
	 * Non-empty, trimmed lines of a multi-line value.
	 *
	 * @param string $value Value.
	 * @return array<int, string>
	 */
	public static function lines( string $value ): array {
		$lines = preg_split( '/[\r\n,]+/', $value );

		return array_values( array_filter( array_map( 'trim', is_array( $lines ) ? $lines : array() ), 'strlen' ) );
	}

	/**
	 * Normalise a GitHub repository reference to "owner/repo".
	 *
	 * Accepts owner/repo, github.com links (with or without https://, a .git
	 * ending or a path such as /tree/main) and git@github.com:owner/repo.git.
	 *
	 * @param string $value Repository reference.
	 * @return string owner/repo, or '' if the value is not a GitHub repository.
	 */
	public static function github_repo( string $value ): string {
		$pattern = '#^(?:(?:https?://)?(?:www\.)?github\.com/|git@github\.com:)?([a-z0-9](?:[a-z0-9-]{0,38}))/([a-z0-9._-]+?)(?:\.git)?(?:[/?\#].*)?$#i';

		if ( ! preg_match( $pattern, trim( $value ), $matches ) || '.' === $matches[2] || '..' === $matches[2] ) {
			return '';
		}

		return $matches[1] . '/' . $matches[2];
	}

	/**
	 * Sanitise a list of GitHub repositories: one owner/repo per line, no duplicates.
	 *
	 * Entries that are not repositories are kept (as plain text) so validation can report them.
	 *
	 * @param string $raw Raw value.
	 * @return string
	 */
	private static function sanitize_repos( string $raw ): string {
		$repos = array();
		foreach ( self::lines( $raw ) as $line ) {
			$repo  = self::github_repo( $line );
			$entry = '' !== $repo ? $repo : sanitize_text_field( $line );
			if ( '' !== $entry ) {
				$repos[ strtolower( $entry ) ] ??= $entry;
			}
		}

		return implode( "\n", $repos );
	}

	/**
	 * Month names keyed 1–12.
	 *
	 * @return array<int, string>
	 */
	public static function months(): array {
		global $wp_locale;

		$months = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$months[ $i ] = $wp_locale->get_month( $i );
		}

		return $months;
	}

	/**
	 * Attributes that let the browser fill a field from the record chosen in another field,
	 * e.g. a project's hourly rate from its organisation's rate.
	 *
	 * @param array<string, mixed> $field Field definition, with default_from: field, entity, column.
	 * @return string Escaped attributes, or ''.
	 */
	private static function default_from_attrs( array $field ): string {
		if ( empty( $field['default_from'] ) ) {
			return '';
		}

		$source  = $field['default_from'];
		$values  = array();
		$records = Entities::get( (string) $source['entity'] )->repository()->query( array( 'per_page' => 0 ) )['rows'];
		foreach ( $records as $record ) {
			$value = $record[ $source['column'] ] ?? null;
			if ( null !== $value && '' !== $value ) {
				$values[ (int) $record['id'] ] = (string) $value;
			}
		}

		return ' data-default-from="' . esc_attr( 'be-crm-' . $source['field'] ) . '" data-defaults="' . esc_attr( (string) wp_json_encode( (object) $values ) ) . '"';
	}

	/**
	 * Read a typed duration as whole minutes.
	 *
	 * Accepts hours and minutes ("1:30"), decimal hours ("1.5" or "1,5"),
	 * and units ("1h 30m", "2 hours", "45m", "45 mins"). A plain number is hours.
	 *
	 * @param string $raw Typed value.
	 * @return int|null Minutes, or null when empty, zero or not understood.
	 */
	public static function parse_duration( string $raw ): ?int {
		$raw = strtolower( trim( $raw ) );
		if ( '' === $raw ) {
			return null;
		}

		$minutes = null;
		if ( preg_match( '/^(\d{1,3}):([0-5]?\d)$/', $raw, $match ) ) {
			$minutes = (int) $match[1] * 60 + (int) $match[2];
		} elseif ( preg_match( '/^\d{0,3}(?:[.,]\d+)?$/', $raw ) ) {
			$minutes = (int) round( (float) str_replace( ',', '.', $raw ) * 60 );
		} elseif ( preg_match( '/^(?:(\d{1,3}(?:[.,]\d+)?)\s*h(?:ours?|rs?)?)?\s*(?:(\d{1,4})\s*m(?:ins?|inutes?)?)?$/', $raw, $match ) ) {
			$hours   = isset( $match[1] ) && '' !== $match[1] ? (float) str_replace( ',', '.', $match[1] ) : 0.0;
			$minutes = (int) round( $hours * 60 ) + (int) ( $match[2] ?? 0 );
		}

		return null !== $minutes && $minutes > 0 ? $minutes : null;
	}

	/**
	 * Show minutes as hours and minutes, e.g. 90 => "1:30".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function format_duration( int $minutes ): string {
		$minutes = max( 0, $minutes );

		return sprintf( '%d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Show minutes as decimal hours, e.g. 90 => "1.50".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function decimal_hours( int $minutes ): string {
		return number_format_i18n( $minutes / 60, 2 );
	}

	/**
	 * Whether a string is a valid Y-m-d date.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function valid_date( string $value ): bool {
		$date = \DateTime::createFromFormat( 'Y-m-d', $value );

		return $date && $date->format( 'Y-m-d' ) === $value;
	}

	/**
	 * Add https:// to a URL typed without a scheme.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function with_scheme( string $url ): string {
		return preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? $url : 'https://' . $url;
	}
}
