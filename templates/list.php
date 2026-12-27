<?php
/**
 * Record list with search, filters and pagination.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     rows: array<int, array<string, mixed>>,
 *     total: int,
 *     page: int,
 *     per_page: int,
 *     search: string,
 *     filters: array<string, string>
 * } $data
 */

use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\List_State;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_entity = $data['entity'];
$be_crm_pages  = $data['per_page'] > 0 ? (int) max( 1, ceil( $data['total'] / $data['per_page'] ) ) : 1;
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php echo esc_html( $be_crm_entity->plural ); ?></h2>
	<a class="be-crm__button be-crm__button--primary" href="<?php echo esc_url( Router::url( $be_crm_entity->key, 0, array( Router::DO_ARG => 'new' ) ) ); ?>">
		<?php
		/* translators: %s: record type. */
		echo esc_html( sprintf( __( 'Add %s', 'business-equip-crm' ), strtolower( $be_crm_entity->singular ) ) );
		?>
	</a>
</header>

<form class="be-crm__toolbar" method="get" action="<?php echo esc_url( Router::base_url() ); ?>">
	<input type="hidden" name="<?php echo esc_attr( Router::VIEW_ARG ); ?>" value="<?php echo esc_attr( $be_crm_entity->key ); ?>">
	<label class="screen-reader-text" for="be-crm-search"><?php esc_html_e( 'Search', 'business-equip-crm' ); ?></label>
	<input type="search" id="be-crm-search" name="<?php echo esc_attr( Router::SEARCH_ARG ); ?>" value="<?php echo esc_attr( $data['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search…', 'business-equip-crm' ); ?>">

	<?php foreach ( $be_crm_entity->filters as $be_crm_column ) : ?>
		<?php $be_crm_field = $be_crm_entity->field( $be_crm_column ); ?>
		<label class="screen-reader-text" for="be-crm-filter-<?php echo esc_attr( $be_crm_column ); ?>"><?php echo esc_html( $be_crm_field['label'] ); ?></label>
		<select id="be-crm-filter-<?php echo esc_attr( $be_crm_column ); ?>" name="<?php echo esc_attr( Router::FILTER_ARG . '[' . $be_crm_column . ']' ); ?>">
			<?php /* translators: %s: field label. */ ?>
			<option value=""><?php echo esc_html( sprintf( __( 'All: %s', 'business-equip-crm' ), $be_crm_field['label'] ) ); ?></option>
			<?php foreach ( Fields::choices( $be_crm_field ) as $be_crm_value => $be_crm_choice ) : ?>
				<option value="<?php echo esc_attr( (string) $be_crm_value ); ?>" <?php selected( (string) $be_crm_value, $data['filters'][ $be_crm_column ] ?? '' ); ?>><?php echo esc_html( 'checkbox' === $be_crm_field['type'] ? $be_crm_field['label'] . ': ' . $be_crm_choice['label'] : $be_crm_choice['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php endforeach; ?>

	<?php foreach ( List_State::extra_filters( $be_crm_entity ) as $be_crm_key => $be_crm_filter ) : ?>
		<label class="screen-reader-text" for="be-crm-filter-<?php echo esc_attr( $be_crm_key ); ?>"><?php echo esc_html( $be_crm_filter['label'] ); ?></label>
		<select id="be-crm-filter-<?php echo esc_attr( $be_crm_key ); ?>" name="<?php echo esc_attr( Router::FILTER_ARG . '[' . $be_crm_key . ']' ); ?>">
			<?php /* translators: %s: field label. */ ?>
			<option value=""><?php echo esc_html( sprintf( __( 'All: %s', 'business-equip-crm' ), $be_crm_filter['label'] ) ); ?></option>
			<?php foreach ( $be_crm_filter['choices'] as $be_crm_value => $be_crm_choice ) : ?>
				<option value="<?php echo esc_attr( $be_crm_value ); ?>" <?php selected( $be_crm_value, $data['filters'][ $be_crm_key ] ?? '' ); ?>><?php echo esc_html( $be_crm_choice ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php endforeach; ?>

	<button type="submit" class="be-crm__button"><?php esc_html_e( 'Filter', 'business-equip-crm' ); ?></button>
	<?php if ( '' !== $data['search'] || ! empty( $data['filters'] ) ) : ?>
		<a href="<?php echo esc_url( Router::url( $be_crm_entity->key, 0, array( Router::CLEAR_ARG => 1 ) ) ); ?>"><?php esc_html_e( 'Clear', 'business-equip-crm' ); ?></a>
	<?php endif; ?>
</form>

<?php if ( empty( $data['rows'] ) ) : ?>
	<p class="be-crm__empty"><?php esc_html_e( 'No records found.', 'business-equip-crm' ); ?></p>
<?php else : ?>
	<?php
	\BusinessEquip\CRM\View::output(
		'table',
		array(
			'entity' => $be_crm_entity,
			'rows'   => $data['rows'],
			/**
			 * Filters extra columns shown at the end of a list.
			 *
			 * @param array<string, array{label: string, render: callable}> $columns Columns; render takes the record and returns escaped HTML.
			 * @param Entity                                                $entity  Entity.
			 */
			'extra'  => (array) apply_filters( 'be_crm_list_columns', array(), $be_crm_entity ),
		)
	);
	?>

	<?php if ( $be_crm_pages > 1 ) : ?>
		<nav class="be-crm__pagination" aria-label="<?php esc_attr_e( 'Pagination', 'business-equip-crm' ); ?>">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => esc_url_raw( add_query_arg( Router::PAGE_ARG, '%#%' ) ),
						'format'    => '',
						'current'   => $data['page'],
						'total'     => $be_crm_pages,
						'prev_text' => __( '« Previous', 'business-equip-crm' ),
						'next_text' => __( 'Next »', 'business-equip-crm' ),
					)
				)
			);
			?>
		</nav>
	<?php endif; ?>

	<div class="be-crm__list-footer">
		<p class="be-crm__count">
			<?php
			/* translators: %s: number of records. */
			echo esc_html( sprintf( _n( '%s record', '%s records', $data['total'], 'business-equip-crm' ), number_format_i18n( $data['total'] ) ) );
			?>
		</p>

		<form class="be-crm__per-page" method="get" action="<?php echo esc_url( Router::base_url() ); ?>">
			<input type="hidden" name="<?php echo esc_attr( Router::VIEW_ARG ); ?>" value="<?php echo esc_attr( $be_crm_entity->key ); ?>">
			<label for="be-crm-per-page"><?php esc_html_e( 'Show', 'business-equip-crm' ); ?></label>
			<select id="be-crm-per-page" name="<?php echo esc_attr( Router::PER_PAGE_ARG ); ?>" data-auto-submit>
				<?php foreach ( \BusinessEquip\CRM\List_State::PER_PAGE_CHOICES as $be_crm_choice ) : ?>
					<option value="<?php echo esc_attr( (string) $be_crm_choice ); ?>" <?php selected( $be_crm_choice, (int) $data['per_page'] ); ?>>
						<?php echo esc_html( 0 === $be_crm_choice ? __( 'All', 'business-equip-crm' ) : number_format_i18n( $be_crm_choice ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<span><?php esc_html_e( 'per page', 'business-equip-crm' ); ?></span>
			<noscript><button type="submit" class="be-crm__button be-crm__button--small"><?php esc_html_e( 'Go', 'business-equip-crm' ); ?></button></noscript>
		</form>
	</div>
<?php endif; ?>
