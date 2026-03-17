<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers the `wealth-market` custom post type and `wealth-market-category` taxonomy.
 * Also seeds the default category terms on activation (handled by Activator).
 */
class LTV_Sync_CPT {

    const POST_TYPE = 'wealth-market';
    const TAXONOMY  = 'wealth-market-category';

    /**
     * The five seeded categories used by the archive design.
     * Key = term slug, value = display name.
     */
    public static $default_terms = array(
        'travel'    => 'Travel',
        'dining'    => 'Dining',
        'lifestyle' => 'Lifestyle',
        'hotels'    => 'Hotels',
        'wellness'  => 'Wellness',
    );

    public function __construct() {
//        add_action( 'init', array( $this, 'register_post_type' ), 5 );
//        add_action( 'init', array( $this, 'register_taxonomy' ),  5 );
    }

    public function register_post_type() {
        $labels = array(
            'name'               => 'Wealth Market',
            'singular_name'      => 'Wealth Market Entity',
            'add_new'            => 'Add New',
            'add_new_item'       => 'Add New Wealth Market Entity',
            'edit_item'          => 'Edit Wealth Market Entity',
            'new_item'           => 'New Wealth Market Entity',
            'view_item'          => 'View Wealth Market Entity',
            'search_items'       => 'Search Wealth Market',
            'not_found'          => 'No wealth market entities found.',
            'not_found_in_trash' => 'No wealth market entities in trash.',
            'menu_name'          => 'Wealth Market',
        );

        register_post_type( self::POST_TYPE, array(
            'labels'              => $labels,
            'public'              => true,
            'show_in_rest'        => true,
            'has_archive'         => true,
            'menu_position'       => 25,
            'menu_icon'           => 'dashicons-store',
            'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
            'rewrite'             => array( 'slug' => 'wealth-market', 'with_front' => false ),
            'exclude_from_search' => false,
        ) );
    }

    public function register_taxonomy() {
        $labels = array(
            'name'              => 'Wealth Market Categories',
            'singular_name'     => 'Wealth Market Category',
            'search_items'      => 'Search Categories',
            'all_items'         => 'All Categories',
            'edit_item'         => 'Edit Category',
            'update_item'       => 'Update Category',
            'add_new_item'      => 'Add New Category',
            'new_item_name'     => 'New Category Name',
            'menu_name'         => 'Categories',
        );

        register_taxonomy( self::TAXONOMY, array( self::POST_TYPE ), array(
            'labels'            => $labels,
            'hierarchical'      => true,
            'public'            => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'rewrite'           => array( 'slug' => 'wealth-market-category' ),
        ) );
    }

    /**
     * Seed the default category terms. Called from Activator.
     */
    public static function seed_default_terms() {
        // Make sure the taxonomy exists for this call (we may run before `init`).
        if ( ! taxonomy_exists( self::TAXONOMY ) ) {
            register_taxonomy( self::TAXONOMY, array( self::POST_TYPE ), array(
                'hierarchical' => true,
                'public'       => true,
                'rewrite'      => array( 'slug' => 'wealth-market-category' ),
            ) );
        }

        foreach ( self::$default_terms as $slug => $name ) {
            if ( ! term_exists( $slug, self::TAXONOMY ) ) {
                wp_insert_term( $name, self::TAXONOMY, array( 'slug' => $slug ) );
            }
        }
    }
}
