<?php
/**
 * Custom post type registration.
 *
 * @package WPEvents
 */

namespace WPEvents;

use WPEvents\Admin\Settings;

/**
 * Registers event, organizer, and venue post types.
 */
class PostTypes {

	/**
	 * Register CPTs.
	 */
	public static function register() {
		register_post_type(
			'event',
			array(
				'label'           => __( 'Events', 'wp-events' ),
				'labels'          => array(
					'name'          => __( 'Events', 'wp-events' ),
					'singular_name' => __( 'Event', 'wp-events' ),
					'menu_name'     => __( 'WP Events', 'wp-events' ),
					'add_new'       => __( 'Tilføj Event', 'wp-events' ),
					'add_new_item'  => __( 'Tilføj Event', 'wp-events' ),
					'archives'      => Settings::archive_title() ? Settings::archive_title() : __( 'Events', 'wp-events' ),
				),
				'public'          => true,
				'show_in_rest'    => true,
				// custom-fields: the posts REST controller only exposes registered
				// meta when the post type supports it. Without that, the block
				// editor drops event_sticky on save and the sticky checkbox clears.
				'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
				'has_archive'     => Settings::archive_slug(),
				'rewrite'         => array(
					'slug'       => Settings::single_slug(),
					'with_front' => true,
				),
				'menu_icon'       => 'dashicons-calendar-alt',
				'taxonomies'      => array( 'event_category', 'event_tag' ),
				'capability_type' => 'event',
				'map_meta_cap'    => true,
			)
		);

		register_post_type(
			'organizer',
			array(
				'label'        => __( 'Organizers', 'wp-events' ),
				'labels'       => array(
					'name'          => __( 'Organizers', 'wp-events' ),
					'singular_name' => __( 'Organizer', 'wp-events' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title' ),
				'rewrite'      => array( 'slug' => 'organizers' ),
				'show_in_menu' => 'edit.php?post_type=event',
				'taxonomies'   => array( 'organizer_category' ),
			)
		);

		register_post_type(
			'venue',
			array(
				'label'        => __( 'Venues', 'wp-events' ),
				'labels'       => array(
					'name'          => __( 'Venues', 'wp-events' ),
					'singular_name' => __( 'Venue', 'wp-events' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'thumbnail' ),
				'rewrite'      => array( 'slug' => 'venues' ),
				'show_in_menu' => 'edit.php?post_type=event',
				'taxonomies'   => array( 'venue_category' ),
			)
		);
	}
}
