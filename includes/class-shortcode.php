<?php
/**
 * The [be_crm] shortcode.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the main CRM shortcode.
 */
final class Shortcode {

	/**
	 * Shortcode tag.
	 */
	public const TAG = 'be_crm';

	/**
	 * Asset handle.
	 */
	private const HANDLE = 'be-crm';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'protect_page' ), 1 );
	}

	/**
	 * Keep the CRM page out of page caches and search engines.
	 *
	 * @return void
	 */
	public function protect_page(): void {
		if ( ! self::is_crm_page() ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard flag read by page-cache plugins.
		}
		nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/**
	 * Whether the current request is for a page containing the shortcode.
	 *
	 * @return bool
	 */
	public static function is_crm_page(): bool {
		return null !== self::page_atts();
	}

	/**
	 * Attributes of the first [be_crm] shortcode on the current page.
	 *
	 * @return array<string, string>|null Null when the page has no [be_crm] shortcode.
	 */
	public static function page_atts(): ?array {
		if ( ! is_singular() ) {
			return null;
		}

		$post = get_post( get_queried_object_id() );
		if ( ! $post instanceof \WP_Post || ! has_shortcode( $post->post_content, self::TAG ) ) {
			return null;
		}

		if ( preg_match( '/' . get_shortcode_regex( array( self::TAG ) ) . '/', $post->post_content, $match ) ) {
			$atts = shortcode_parse_atts( $match[3] );
			return is_array( $atts ) ? $atts : array();
		}

		return array();
	}

	/**
	 * Register (but do not enqueue) front-end assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, BE_CRM_URL . 'assets/css/be-crm.css', array(), BE_CRM_VERSION );
		wp_register_script(
			self::HANDLE,
			BE_CRM_URL . 'assets/js/be-crm.js',
			array(),
			BE_CRM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Load the stylesheet in the <head> on CRM pages to avoid a flash of unstyled content.
		if ( self::is_crm_page() ) {
			wp_enqueue_style( self::HANDLE );
		}
	}

	/**
	 * Render the shortcode.
	 *
	 * By default the page holding the shortcode is shown with the plugin's own
	 * full-page app layout (see App). Use [be_crm layout="theme"] to show the
	 * CRM inside the theme's normal page instead.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes (layout is read by App).
	 * @return string
	 */
	public function render( $atts = array() ): string {
		unset( $atts );

		wp_enqueue_style( self::HANDLE );

		if ( ! is_user_logged_in() ) {
			return View::render( 'login' );
		}

		if ( ! Plugin::current_user_can_manage() ) {
			return View::render( 'no-access' );
		}

		wp_enqueue_script( self::HANDLE );

		$view    = Router::current_view();
		$content = $this->render_view( $view );

		return View::render(
			'layout',
			array(
				'current_view' => Contact_Roles::ENTITY === $view ? 'contacts' : $view,
				'notices'      => Notices::messages(),
				'content'      => $content,
			)
		);
	}

	/**
	 * Render the body of the selected view.
	 *
	 * @param string $view View key.
	 * @return string
	 */
	private function render_view( string $view ): string {
		if ( 'dashboard' === $view ) {
			return View::render( 'dashboard', Dashboard::data() );
		}

		$screen = apply_filters( 'be_crm_render_view', null, $view );
		if ( is_string( $screen ) ) {
			return $screen;
		}

		if ( Entities::has( $view ) ) {
			return $this->render_entity( Entities::get( $view ) );
		}

		return View::render(
			'placeholder',
			array( 'title' => Router::views()[ $view ] )
		);
	}

	/**
	 * Render the list, single or form screen for an entity.
	 *
	 * @param Entity $entity Entity.
	 * @return string
	 */
	private function render_entity( Entity $entity ): string {
		$id = Router::current_id();
		$do = Router::current_do();

		if ( 'new' === $do || ( 'edit' === $do && $id ) ) {
			return $this->render_form( $entity, 'edit' === $do ? $id : 0 );
		}

		if ( $id ) {
			return $this->render_single( $entity, $id );
		}

		return $this->render_list( $entity );
	}

	/**
	 * Render the list screen.
	 *
	 * @param Entity $entity Entity.
	 * @return string
	 */
	private function render_list( Entity $entity ): string {
		$per_page = List_State::per_page( $entity, (int) apply_filters( 'be_crm_per_page', 25, $entity->key ) );
		$page     = max( 1, absint( Router::query_text( Router::PAGE_ARG ) ) );
		$state    = List_State::resolve( $entity );
		$search   = $state['search'];
		$filters  = $state['filters'];
		$result   = $entity->repository()->query(
			array(
				'search'   => $search,
				'where'    => $filters,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);

		return View::render(
			'list',
			array(
				'entity'   => $entity,
				'rows'     => $result['rows'],
				'total'    => $result['total'],
				'page'     => $page,
				'per_page' => $per_page,
				'search'   => $search,
				'filters'  => $filters,
			)
		);
	}

	/**
	 * Render a single record with its related records.
	 *
	 * @param Entity $entity Entity.
	 * @param int    $id     Record ID.
	 * @return string
	 */
	private function render_single( Entity $entity, int $id ): string {
		$record = $entity->repository()->find( $id );
		if ( ! $record ) {
			return View::render( 'not-found', array( 'entity' => $entity ) );
		}

		$related = array();
		foreach ( $entity->children as $child ) {
			if ( isset( $child['panel'] ) && ! $child['panel'] ) {
				continue;
			}
			$child_entity = Entities::get( $child['entity'] );
			$prefill      = array( $child['foreign_key'] => $id );
			if ( isset( $record['organisation_id'] ) && $child_entity->field( 'organisation_id' ) ) {
				$prefill['organisation_id'] = (int) $record['organisation_id'];
			}
			if ( ! empty( $record['project_id'] ) && 'project_id' !== $child['foreign_key'] && $child_entity->field( 'project_id' ) ) {
				$prefill['project_id'] = (int) $record['project_id'];
			}

			$related[] = array(
				'entity'      => $child_entity,
				'foreign_key' => $child['foreign_key'],
				'rows'        => $child_entity->repository()->query(
					array(
						'where'    => array( $child['foreign_key'] => $id ),
						'per_page' => 0,
					)
				)['rows'],
				'prefill'     => array( Router::PREFILL_ARG => $prefill ),
			);
		}

		return View::render(
			'single',
			array(
				'entity'  => $entity,
				'record'  => $record,
				'related' => $related,
			)
		);
	}

	/**
	 * Render the add / edit form.
	 *
	 * @param Entity $entity Entity.
	 * @param int    $id     Record ID, or 0 for a new record.
	 * @return string
	 */
	private function render_form( Entity $entity, int $id ): string {
		$values = array();

		if ( $id ) {
			$record = $entity->repository()->find( $id );
			if ( ! $record ) {
				return View::render( 'not-found', array( 'entity' => $entity ) );
			}
			$values = $record;
		} else {
			foreach ( $entity->fields as $column => $field ) {
				$values[ $column ] = $field['default'] ?? null;
			}

			/**
			 * Filters the starting values of a new record's form, before any prefilled values.
			 *
			 * @param array<string, mixed> $values Column => value.
			 * @param Entity               $entity Entity.
			 */
			$values = (array) apply_filters( 'be_crm_new_record_values', $values, $entity );
			foreach ( Router::current_prefill() as $column => $value ) {
				if ( $entity->field( $column ) ) {
					$values[ $column ] = $value;
				}
			}
		}

		$old = Notices::old();
		if ( null !== $old ) {
			$values = array_merge( $values, $old );
		}

		return View::render(
			'form',
			array(
				'entity' => $entity,
				'id'     => $id,
				'values' => $values,
				'errors' => Notices::errors(),
			)
		);
	}
}
