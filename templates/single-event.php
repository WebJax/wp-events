<?php
/**
 * Template for displaying single Event posts
 * 
 * This file can be overridden by copying it to yourtheme/wp-events/single-event.php
 * 
 * @package WP Events
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header(); ?>

<div class="wp-events-single-page">
    <?php while ( have_posts() ) : the_post();
        $event_id = get_the_ID();
        $organizer_ids = get_post_meta( $event_id, 'event_organizer', true );

        $categories = get_the_terms( $event_id, 'event_category' );
        $tags = get_the_terms( $event_id, 'event_tag' );
    ?>
    <?php if ( has_post_thumbnail() ) : ?>
    <div class="event-featured-image">
        <?php the_post_thumbnail( 'large' ); ?>
    </div>
    <?php endif; ?>
        <div class="ddk-container">
			<article class="single-event">
                <header class="event-header">

                    
                    <h1 class="event-title"><?php the_title(); ?><?php wpevents_the_status_badge(); ?></h1>
                    
                    <div class="event-meta">
                        <?php if ( wpevents_get_schedule() ) : ?>
                            <div class="event-date-container">
                                <div class="event-date">
                                    <span class="icon-calendar"></span>
                                    <?php wpevents_the_schedule(); ?>
                                </div>
                                <?php \WPEvents\ICal::add_ical_button(); ?>
                            </div>
                        <?php endif; ?>

                        <?php wpevents_the_venue(); ?>
                        <div class="event-org-tax">
                        <?php if ( is_array( $organizer_ids ) && ! empty( $organizer_ids ) ) : ?>
                            <div class="event-organizers">
                                <h5><?php esc_html_e( 'Organizer', 'wp-events' ); ?></h5>
                                <?php 
                                $organizer_links = array();
                                foreach ( $organizer_ids as $organizer_id ) {
                                    $organizer = get_post( $organizer_id );
                                    if ( $organizer ) {
                                        $organizer_links[] = '<a href="' . esc_url( get_permalink( $organizer_id ) ) . '">' . esc_html( $organizer->post_title ) . '</a>';
                                    }
                                }
                                echo wp_kses(
                                    implode( ', ', $organizer_links ),
                                    array(
                                        'a' => array(
                                            'href' => true,
                                        ),
                                    )
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                        <?php if ( ( $categories && ! is_wp_error( $categories ) ) || ( $tags && ! is_wp_error( $tags ) ) ) : ?>
                            <div class="event-taxonomy">
                                <?php if ( $categories && ! is_wp_error( $categories ) ) : ?>
                                    <div class="event-categories">
                                        <h5><?php esc_html_e( 'Categories', 'wp-events' ); ?></h5>
                                        <?php foreach ( $categories as $category ) : ?>
                                            <span class="event-category">
                                                <a href="<?php echo esc_url( get_term_link( $category ) ); ?>">
                                                    <?php echo esc_html( $category->name ); ?>
                                                </a>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ( $tags && ! is_wp_error( $tags ) ) : ?>
                                    <div class="event-tags">
                                        <h5><?php esc_html_e( 'Tags', 'wp-events' ); ?></h5>
                                        <?php foreach ( $tags as $tag ) : ?>
                                            <span class="event-tag">
                                                <a href="<?php echo esc_url( get_term_link( $tag ) ); ?>">
                                                    #<?php echo esc_html( $tag->name ); ?>
                                                </a>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
						</div>
                    </div>
                </header>

                <div class="event-content">
                    <?php the_content(); ?>
                </div>
                
                <footer class="event-footer">
                    <div class="event-navigation">
                        <?php
                        $prev_event = get_previous_post();
                        $next_event = get_next_post();
                        ?>
                        
                        <?php if ( $prev_event ) : ?>
                            <div class="prev-event wp-block-button">
                                <a href="<?php echo esc_url( get_permalink( $prev_event->ID ) ); ?>" rel="prev" class="wp-block-button__link wp-element-button">
                                    <span class="nav-subtitle"><?php esc_html_e( 'Previous Event', 'wp-events' ); ?></span>
                                    <span class="nav-title"><?php echo esc_html( get_the_title( $prev_event->ID ) ); ?></span>
                                </a>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ( $next_event ) : ?>
                            <div class="next-event wp-block-button">
                                <a href="<?php echo esc_url( get_permalink( $next_event->ID ) ); ?>" rel="next" class="wp-block-button__link wp-element-button">
                                    <span class="nav-subtitle"><?php esc_html_e( 'Next Event', 'wp-events' ); ?></span>
                                    <span class="nav-title"><?php echo esc_html( get_the_title( $next_event->ID ) ); ?></span>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="back-to-events wp-block-button">
                        <a href="<?php echo esc_url( get_post_type_archive_link( 'event' ) ); ?>" class="wp-block-button__link wp-element-button">
                            <?php esc_html_e( '← Back to all events', 'wp-events' ); ?>
                        </a>
                    </div>
                </footer>
            </article>
        </div>
    <?php endwhile; ?>
</div>

<?php get_footer(); ?>
