<?php
/**
 * Event toolbar: search, filters, and view switcher in one bar.
 *
 * @package WP Events
 * @version 1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$current_category  = isset( $_GET['event_category'] ) ? sanitize_text_field( wp_unslash( $_GET['event_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
$current_timeframe = isset( $_GET['timeframe'] ) ? sanitize_text_field( wp_unslash( $_GET['timeframe'] ) ) : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
$current_search    = isset( $_GET['event_search'] ) ? sanitize_text_field( wp_unslash( $_GET['event_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
$view_query        = isset( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.

if ( ! in_array( $view_query, array( 'list', 'calendar', 'compact' ), true ) ) {
	$view_query = '';
}

$current_view = $view_query ? $view_query : 'grid';

$base_url = '';
if ( is_tax( 'event_category' ) || is_tax( 'event_tag' ) ) {
	$term = get_queried_object();
	if ( $term instanceof WP_Term ) {
		$term_link = get_term_link( $term );
		if ( ! is_wp_error( $term_link ) ) {
			$base_url = $term_link;
		}
	}
} elseif ( is_post_type_archive( 'event' ) ) {
	$base_url = get_post_type_archive_link( 'event' );
}

if ( ! is_string( $base_url ) || '' === $base_url ) {
	$base_url = get_post_type_archive_link( 'event' );
}

$show_category     = ! is_tax( 'event_category' );
$show_view_switcher = is_post_type_archive( 'event' );

$views = array();
if ( $show_view_switcher ) {
	$archive_url = get_post_type_archive_link( 'event' );
	$preserved   = array();
	$safe_params = array( 'event_category', 'timeframe', 'event_search', 'paged' );

	foreach ( $safe_params as $param ) {
		if ( ! isset( $_GET[ $param ] ) || ! is_string( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
			continue;
		}
		$value = sanitize_text_field( wp_unslash( $_GET[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public archive filter.
		if ( '' !== $value ) {
			$preserved[ $param ] = $value;
		}
	}

	$views = array(
		'grid'     => array(
			'label' => __( 'Rutenett', 'wp-events' ),
			'icon'  => 'agenda',
			'url'   => add_query_arg( $preserved, $archive_url ),
		),
		'calendar' => array(
			'label' => __( 'Kalender', 'wp-events' ),
			'icon'  => 'grid',
			'url'   => add_query_arg( array_merge( $preserved, array( 'view' => 'calendar' ) ), $archive_url ),
		),
		'list'     => array(
			'label' => __( 'Liste', 'wp-events' ),
			'icon'  => 'list',
			'url'   => add_query_arg( array_merge( $preserved, array( 'view' => 'list' ) ), $archive_url ),
		),
		'compact'  => array(
			'label' => __( 'Kompakt', 'wp-events' ),
			'icon'  => 'compact',
			'url'   => add_query_arg( array_merge( $preserved, array( 'view' => 'compact' ) ), $archive_url ),
		),
	);
}

wp_enqueue_script(
	'wp-events-frontend-js',
	WPEVENTS_PLUGIN_URL . 'assets/wp-events-frontend.js',
	array(),
	WPEVENTS_VERSION,
	true
);
?>

<div class="wp-events-toolbar">
	<form method="get" action="<?php echo esc_url( $base_url ); ?>" class="event-filters-form wp-events-toolbar__bar" aria-label="<?php esc_attr_e( 'Filtrér events', 'wp-events' ); ?>">
		<?php if ( $view_query ) : ?>
			<input type="hidden" name="view" value="<?php echo esc_attr( $view_query ); ?>">
		<?php endif; ?>

		<div class="wp-events-toolbar__search">
			<label class="wp-events-toolbar__label" for="event-search-filter">
				<?php esc_html_e( 'Søg', 'wp-events' ); ?>
			</label>
			<span class="wp-events-toolbar__icon wp-events-toolbar__icon--search">
				<?php echo wpevents_toolbar_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			</span>
			<input
				type="search"
				id="event-search-filter"
				class="wp-events-toolbar__input"
				name="event_search"
				value="<?php echo esc_attr( $current_search ); ?>"
				placeholder="<?php esc_attr_e( 'Søg i events...', 'wp-events' ); ?>"
			>
		</div>

		<span class="wp-events-toolbar__divider" aria-hidden="true"></span>

		<?php if ( $show_category ) : ?>
			<div class="wp-events-toolbar__field">
				<label class="wp-events-toolbar__label" for="event-category-filter">
					<?php esc_html_e( 'Kategori', 'wp-events' ); ?>
				</label>
				<span class="wp-events-toolbar__icon wp-events-toolbar__icon--field">
					<?php echo wpevents_toolbar_icon( 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				</span>
				<select id="event-category-filter" class="wp-events-toolbar__select" name="event_category">
					<option value=""><?php esc_html_e( 'Alle kategorier', 'wp-events' ); ?></option>
					<?php
					$categories = get_terms(
						array(
							'taxonomy'   => 'event_category',
							'hide_empty' => true,
						)
					);
					if ( $categories && ! is_wp_error( $categories ) ) :
						foreach ( $categories as $category ) :
							?>
							<option value="<?php echo esc_attr( $category->slug ); ?>" <?php selected( $current_category, $category->slug ); ?>>
								<?php echo esc_html( $category->name ); ?> (<?php echo (int) $category->count; ?>)
							</option>
							<?php
						endforeach;
					endif;
					?>
				</select>
				<span class="wp-events-toolbar__icon wp-events-toolbar__icon--chevron">
					<?php echo wpevents_toolbar_icon( 'expand' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				</span>
			</div>

			<span class="wp-events-toolbar__divider" aria-hidden="true"></span>
		<?php endif; ?>

		<div class="wp-events-toolbar__field">
			<label class="wp-events-toolbar__label" for="event-timeframe-filter">
				<?php esc_html_e( 'Tidspunkt', 'wp-events' ); ?>
			</label>
			<span class="wp-events-toolbar__icon wp-events-toolbar__icon--field">
				<?php echo wpevents_toolbar_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			</span>
			<select id="event-timeframe-filter" class="wp-events-toolbar__select" name="timeframe">
				<option value="upcoming" <?php selected( $current_timeframe, 'upcoming' ); ?>>
					<?php esc_html_e( 'Kommende events', 'wp-events' ); ?>
				</option>
				<option value="today" <?php selected( $current_timeframe, 'today' ); ?>>
					<?php esc_html_e( 'I dag', 'wp-events' ); ?>
				</option>
				<option value="this-week" <?php selected( $current_timeframe, 'this-week' ); ?>>
					<?php esc_html_e( 'Denne uge', 'wp-events' ); ?>
				</option>
				<option value="this-month" <?php selected( $current_timeframe, 'this-month' ); ?>>
					<?php esc_html_e( 'Denne måned', 'wp-events' ); ?>
				</option>
				<option value="past" <?php selected( $current_timeframe, 'past' ); ?>>
					<?php esc_html_e( 'Tidligere events', 'wp-events' ); ?>
				</option>
				<option value="all" <?php selected( $current_timeframe, 'all' ); ?>>
					<?php esc_html_e( 'Alle events', 'wp-events' ); ?>
				</option>
			</select>
			<span class="wp-events-toolbar__icon wp-events-toolbar__icon--chevron">
				<?php echo wpevents_toolbar_icon( 'expand' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			</span>
		</div>

		<div class="wp-events-toolbar__actions">
			<button type="submit" class="wp-events-toolbar__submit">
				<?php echo wpevents_toolbar_icon( 'filter' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<span><?php esc_html_e( 'Filtrér', 'wp-events' ); ?></span>
			</button>
			<a class="wp-events-toolbar__reset" href="<?php echo esc_url( $base_url ); ?>" title="<?php esc_attr_e( 'Nulstil filtre', 'wp-events' ); ?>">
				<?php echo wpevents_toolbar_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<span><?php esc_html_e( 'Nulstil', 'wp-events' ); ?></span>
			</a>
		</div>

		<?php if ( $show_view_switcher && $views ) : ?>
			<span class="wp-events-toolbar__divider" aria-hidden="true"></span>
			<nav class="wp-events-toolbar__views" aria-label="<?php esc_attr_e( 'Visningstype', 'wp-events' ); ?>">
				<?php foreach ( $views as $view_key => $view_data ) : ?>
					<?php $is_current = ( $view_key === $current_view ); ?>
					<a
						class="wp-events-toolbar__view<?php echo $is_current ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( $view_data['url'] ); ?>"
						title="<?php echo esc_attr( $view_data['label'] ); ?>"
						aria-label="<?php echo esc_attr( $view_data['label'] ); ?>"
						<?php echo $is_current ? 'aria-current="page"' : ''; ?>
					>
						<?php echo wpevents_toolbar_icon( $view_data['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</form>
</div>
