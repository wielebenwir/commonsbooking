<?php

namespace CommonsBooking\Wordpress\Options;

use CommonsBooking\Plugin;
use Exception;

/**
 * This adds the settings pane to the commonsbooking plugin page.
 * It uses CMB2 fields to display settings in a generic way and uses underlying functionality to save them.
 * The structure and contents of all the settings is controlled via the file OptionsArray.
 *
 * @phpstan-type OptionsTabValue string|int|float|bool|array<int|string, mixed>
 * @phpstan-type OptionsTabGroup array{id: string, title?: string, desc?: string, before_row?: string, fields: array<int, array<string, OptionsTabValue>>}
 * @phpstan-type OptionsTabContent array{title: string, id: string, is_top_level?: bool, field_groups: array<string, OptionsTabGroup>}
 */
class OptionsTab {

	public string $option_key = COMMONSBOOKING_PLUGIN_SLUG . '_options';
	public string $id;
	public string $tab_title;
	/** @var OptionsTabContent */
	public array $content;
	/** @var array<string, OptionsTabGroup> */
	public array $groups;

	// Error type for backend error output
	public const ERROR_TYPE = 'commonsbooking-options-error';

	public const SUCCESS_TYPE = 'commonsbooking-options-success';
	/**
	 * @var \CMB2
	 */
	private $metabox;

	/**
	 * @param OptionsTabContent $content
	 */
	public function __construct( string $id, array $content ) {
		$this->id        = $id;
		$this->content   = $content;
		$this->groups    = $content['field_groups'];
		$this->tab_title = $this->content['title'];

		add_action( 'cmb2_admin_init', array( $this, 'register' ) );

		add_action( 'cmb2_save_options-page_fields', array( self::class, 'savePostOptions' ), 10 );
	}

	/**
	 * @return void
	 */
	public function register(): void {
		$this->registerOptionsTab();
		$this->registerOptionsGroups();
	}

	/**
	 * Register Tab
	 *
	 * @return void
	 */
	public function registerOptionsTab(): void {

		$default_args = array(
			'id'           => $this->id,
			'title'        => esc_html__( 'CommonsBooking', 'commonsbooking' ),
			'object_types' => array( 'options-page' ),
			'option_key'   => $this->option_key . '_' . $this->id,
			'tab_group'    => $this->option_key,
			'tab_title'    => $this->tab_title,
			'parent_slug'  => $this->option_key,
		);

		$top_level_args = array(
			'option_key'  => $this->option_key,
			'parent_slug' => 'options-general.php',
		);

		/* set first option as top level parent */
		if ( isset( $this->content['is_top_level'] ) && $this->content['is_top_level'] ) {
			$args = array_merge( $default_args, $top_level_args );
		} else {
			$args = $default_args;
		}

		$this->metabox = new_cmb2_box( $args );
	}

	/**
	 * Register Tab Contents (Groups + Fields)
	 *
	 * @return void
	 */
	public function registerOptionsGroups(): void {

		foreach ( $this->groups as $group ) {
			$group = static::prependTitle( $group ); /* prepend title + description html */

			// Add Fields
			$fields = $group['fields'];
			foreach ( $fields as $field ) {
				$this->metabox->add_field( $field );
			}
		}
	}


	/**
	 * If array contains title or description, create a new row containing this text
	 *
	 * @param OptionsTabGroup $metabox_group
	 *
	 * @return OptionsTabGroup $metabox_group with title + description added as row
	 */
	public static function prependTitle( array $metabox_group ): array {

		if ( isset( $metabox_group['title'] ) or isset( $metabox_group['desc'] ) ) {
			$title      = $metabox_group['title'] ?? '';
			$desc       = $metabox_group['desc'] ?? '';
			$before_row = $metabox_group['before_row'] ?? '';

			$header_html = sprintf(
				'%s<h4>%s</h4>%s',
				$before_row,
				$title,
				$desc
			);

			$header_field = array(
				'id'      => $metabox_group['id'] . '_header',
				'desc'    => $header_html,
				'type'    => 'title',
				'classes' => 'cb_form_title',
			);

			array_unshift( $metabox_group['fields'], $header_field );
		}

		return $metabox_group;
	}

	/**
	 * Actions to be fired after the options page was saved.
	 *
	 * @return void
	 * @throws Exception
	 */
	public static function savePostOptions() {

		// Dev note: At the moment this uses transients, which then are hooked into `admin_notices` action in Plugin.php
		// Why? Transients are used here instead of AdminMessage class, because the hook of savePostOptions
		// (CMB2-Hook 'cmb2_save_options-page_field') is too late for rendering of the admin page.
		// So if you want to refactor this, savePostOptions needs to be hooked into an action which fires earlier.

		if ( array_key_exists( 'action', $_REQUEST ) && $_REQUEST['action'] == 'commonsbooking_options_export' ) {
			// Check for export action
			if ( array_key_exists( 'export-filepath', $_REQUEST ) && $_REQUEST['export-filepath'] !== '' ) {
				if ( ! is_dir( $_REQUEST['export-filepath'] ) ) {
					set_transient(
						self::ERROR_TYPE,
						commonsbooking_sanitizeHTML( __( 'The export path does not exist or is not readable.', 'commonsbooking' ) ),
						45
					);
				}

				if ( ! is_writable( $_REQUEST['export-filepath'] ) ) {
					set_transient(
						self::ERROR_TYPE,
						commonsbooking_sanitizeHTML( __( 'The export path is not writeable.', 'commonsbooking' ) ),
						45
					);
				}
			}
		} elseif ( array_key_exists( 'action', $_REQUEST ) && $_REQUEST['action'] == 'commonsbooking_options_advanced-options' ) {
			// Check for request to clear cache
			if ( array_key_exists( 'submit-cmb', $_REQUEST ) && $_REQUEST['submit-cmb'] == 'clear-cache' ) {
				try {
					Plugin::clearCache();
					set_transient(
						self::SUCCESS_TYPE,
						commonsbooking_sanitizeHTML( __( 'Cache cleared.', 'commonsbooking' ) ),
						45
					);
				} catch ( Exception $e ) {
					if ( WP_DEBUG ) {
						error_log( $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					}
					set_transient(
						self::ERROR_TYPE,
						commonsbooking_sanitizeHTML( __( 'Error while clearing the cache.', 'commonsbooking' ) ),
						45
					);
				}
			}
		}

		// we set transient to be able to flush rewrites at an ini hook in Plugin.php to set permalinks properly
		set_transient( 'commonsbooking_options_saved', 1 );
	}
}
