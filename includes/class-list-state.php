<?php
/**
 * Remembers each user's last search, filters and page size on every list screen.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Stores list search and filters per user and list, in user meta.
 */
final class List_State {

	/**
	 * User meta key: entity key => array{search?: string, filters?: array<string, string>, per_page?: int}.
	 */
	public const META_KEY = 'be_crm_list_state';

	/**
	 * Records-per-page choices; 0 means all records.
	 */
	public const PER_PAGE_CHOICES = array( 25, 50, 100, 250, 0 );

	/**
	 * Search and filters for a list screen.
	 *
	 * When the URL carries a search or filters (the Filter button, or a link to a
	 * filtered list) they are used and remembered. When it carries the clear flag the
	 * remembered values are forgotten. Otherwise the remembered values are used.
	 *
	 * @param Entity $entity Entity.
	 * @return array{search: string, filters: array<string, string>}
	 */
	public static function resolve( Entity $entity ): array {
		$user_id = get_current_user_id();
		$state   = self::empty_state();

		if ( Router::has_query_arg( Router::CLEAR_ARG ) ) {
			self::save( $user_id, $entity->key, $state );
			return $state;
		}

		if ( Router::has_query_arg( Router::SEARCH_ARG ) || Router::has_query_arg( Router::FILTER_ARG ) ) {
			$state = array(
				'search'  => Router::query_text( Router::SEARCH_ARG ),
				'filters' => array_intersect_key( Router::current_filters(), array_flip( self::filter_keys( $entity ) ) ),
			);
			self::save( $user_id, $entity->key, $state );
			return $state;
		}

		$saved = self::all( $user_id )[ $entity->key ] ?? null;
		if ( ! is_array( $saved ) ) {
			return $state;
		}

		return array(
			'search'  => sanitize_text_field( (string) ( $saved['search'] ?? '' ) ),
			'filters' => array_intersect_key(
				array_map( 'sanitize_text_field', array_filter( (array) ( $saved['filters'] ?? array() ), 'is_scalar' ) ),
				array_flip( self::filter_keys( $entity ) )
			),
		);
	}

	/**
	 * List filters that are not one of the entity's own fields.
	 *
	 * @param Entity $entity Entity.
	 * @return array<string, array{label: string, choices: array<string, string>}> Filter key => label and choices.
	 */
	public static function extra_filters( Entity $entity ): array {
		/**
		 * Filters the extra filters offered on a list. Turn each into SQL with be_crm_query_clause.
		 *
		 * @param array<string, array{label: string, choices: array<string, string>}> $filters Filters.
		 * @param Entity                                                              $entity  Entity.
		 */
		return (array) apply_filters( 'be_crm_list_filters', array(), $entity );
	}

	/**
	 * Keys of every filter a list accepts.
	 *
	 * @param Entity $entity Entity.
	 * @return string[]
	 */
	private static function filter_keys( Entity $entity ): array {
		return array_merge( $entity->filters, array_keys( self::extra_filters( $entity ) ) );
	}

	/**
	 * Records per page for a list: from the URL (and remembered), else remembered, else the default.
	 *
	 * @param Entity $entity  Entity.
	 * @param int    $fallback Default when nothing is chosen.
	 * @return int Records per page, 0 for all.
	 */
	public static function per_page( Entity $entity, int $fallback ): int {
		$user_id = get_current_user_id();
		$states  = self::all( $user_id );

		if ( Router::has_query_arg( Router::PER_PAGE_ARG ) ) {
			$chosen = absint( Router::query_text( Router::PER_PAGE_ARG ) );
			if ( in_array( $chosen, self::PER_PAGE_CHOICES, true ) ) {
				if ( $user_id ) {
					$states[ $entity->key ]['per_page'] = $chosen;
					update_user_meta( $user_id, self::META_KEY, $states );
				}
				return $chosen;
			}
		}

		$saved = $states[ $entity->key ]['per_page'] ?? null;

		return is_int( $saved ) && in_array( $saved, self::PER_PAGE_CHOICES, true ) ? $saved : $fallback;
	}

	/**
	 * An empty state.
	 *
	 * @return array{search: string, filters: array<string, string>}
	 */
	private static function empty_state(): array {
		return array(
			'search'  => '',
			'filters' => array(),
		);
	}

	/**
	 * All remembered states for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>
	 */
	private static function all( int $user_id ): array {
		$states = $user_id ? get_user_meta( $user_id, self::META_KEY, true ) : array();

		return is_array( $states ) ? $states : array();
	}

	/**
	 * Remember (or, when empty, forget) the state of one list.
	 *
	 * @param int                                                   $user_id    User ID.
	 * @param string                                                $entity_key Entity key.
	 * @param array{search: string, filters: array<string, string>} $state      State.
	 * @return void
	 */
	private static function save( int $user_id, string $entity_key, array $state ): void {
		if ( ! $user_id ) {
			return;
		}

		$states   = self::all( $user_id );
		$is_empty = '' === $state['search'] && empty( $state['filters'] );
		$per_page = $states[ $entity_key ]['per_page'] ?? null;

		if ( $is_empty && ! isset( $states[ $entity_key ]['search'] ) ) {
			return;
		}

		if ( $is_empty ) {
			unset( $states[ $entity_key ]['search'], $states[ $entity_key ]['filters'] );
		} else {
			$states[ $entity_key ] = $state;
		}

		if ( null !== $per_page ) {
			$states[ $entity_key ]['per_page'] = $per_page;
		}

		if ( empty( $states[ $entity_key ] ) ) {
			unset( $states[ $entity_key ] );
		}

		if ( empty( $states ) ) {
			delete_user_meta( $user_id, self::META_KEY );
		} else {
			update_user_meta( $user_id, self::META_KEY, $states );
		}
	}
}
