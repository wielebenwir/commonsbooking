<?php

namespace CommonsBooking\Service;

use CommonsBooking\Map\MapShortcode;
use CommonsBooking\View\Calendar;
use CommonsBooking\Settings\Settings;
use Exception;
use CMB2_Field;
use CommonsBooking\Symfony\Component\Cache\Adapter\FilesystemTagAwareAdapter;
use CommonsBooking\Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;
use CommonsBooking\Symfony\Component\Cache\Adapter\TagAwareAdapter;
use CommonsBooking\Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use CommonsBooking\Symfony\Component\Cache\Adapter\NullAdapter;
use CommonsBooking\Symfony\Component\Cache\Exception\CacheException;

/**
 * Cache service wrapper around Symfony Cache Adapters.
 * Fails silently on exceptions during read or write operations.
 *
 * Use via {@see Cache::getCache()}, {@see Cache::getCacheItem()} and {@see Cache::setCacheItem()}.
 */
trait Cache {

	// TODO: #1842 fix this when issue is closed
	// TODO #1842 fix this when issue is closed
	// TODO: phpunit/phpunit:>3.0
	// TODO: php:>3.0
	// TODO: php:>=6.0
	// TODO: >2.10 has change after in 2.10
	// TODO: <3.0.0 do this when still below 3.0

	/**
	 * TODO: php:>=8.2 Refactor to constant after PHP 8.2
	 *
	 * @var string
	 */
	private static string $clearCacheHook = COMMONSBOOKING_PLUGIN_SLUG . '_clear_cache';

	/**
	 * Returns cache item based on calling class, function and args.
	 *
	 * @param mixed|null $custom_id
	 *
	 * @return mixed
	 */
	public static function getCacheItem( $custom_id = null ) {
		if ( WP_DEBUG ) {
			return false;
		}

		try {
			$cacheKey  = self::getCacheId( $custom_id );
			$cacheItem = self::getCache()->getItem( $cacheKey );
			if ( $cacheItem->isHit() ) {
				return $cacheItem->get();
			}
		} catch ( \CommonsBooking\Psr\Cache\CacheException $exception ) {
			commonsbooking_write_log( sprintf( 'Could not get cache item (params $custom_id = %s): message: %s, traceback %s', $custom_id, $exception->getMessage(), $exception->getTraceAsString() ) );
		} catch ( Exception $exception ) {
			commonsbooking_write_log( sprintf( 'Could not get cache item (params $custom_id = %s): message: %s, traceback %s', $custom_id, $exception->getMessage(), $exception->getTraceAsString() ) );
		}

		return false;
	}

	/**
	 * Returns cache id, based on calling class, function and args.
	 *
	 * @param mixed|null $custom_id
	 *
	 * @return string
	 * @since 2.7.2 added Plugin_Dir to Namespace to avoid conflicts on multiple instances on same server
	 * @since 2.9.4 added support for multisite caches
	 */
	public static function getCacheId( $custom_id = null ): string {
		$backtrace     = debug_backtrace()[2];
		$backtrace     = self::sanitizeArgsArray( $backtrace );
		$namespace     = COMMONSBOOKING_VERSION; // To account for changes in the installed plugin versions
		$namespace    .= COMMONSBOOKING_PLUGIN_DIR; // To account for multiple instances on same server
		$namespace    .= '_' . get_current_blog_id(); // To account for WP Multisite
		$namespace    .= '_' . str_replace( '\\', '_', strtolower( $backtrace['class'] ) );
		$namespace    .= '_' . $backtrace['function'];
		$backtraceArgs = $backtrace['args'];
		$namespace    .= '_' . serialize( $backtraceArgs );
		if ( $custom_id ) {
			$namespace .= $custom_id;
		}

		return md5( $namespace );
	}

	/**
	 * @param array<string, mixed> $backtrace
	 *
	 * @return array<string, mixed>
	 */
	private static function sanitizeArgsArray( array $backtrace ): array {
		if ( array_key_exists( 'args', $backtrace ) &&
			count( $backtrace['args'] ) &&
			is_array( $backtrace['args'][0] )
		) {
			if ( array_key_exists( 'taxonomy', $backtrace['args'][0] ) ) {
				unset( $backtrace['args'][0]['taxonomy'] );
			}
			if ( array_key_exists( 'term', $backtrace['args'][0] ) ) {
				unset( $backtrace['args'][0]['term'] );
			}
			if ( array_key_exists( 'category_slug', $backtrace['args'][0] ) ) {
				unset( $backtrace['args'][0]['category_slug'] );
			}
		}

		return $backtrace;
	}

	/**
	 * Returns an opinionated cache instance based on user settings or defaults.
	 * Falls back to filebased cache with default settings on {@see \Psr\Cache\CacheException}.
	 *
	 * Cache location and cache adapter can be configured via user {@see Settings}.
	 *
	 * @param string $namespace
	 * @param int    $defaultLifetime
	 * @param string $location Depending on the type of adapter, this can be a filesystem path, a REDIS DSN,...
	 *
	 * @return TagAwareAdapterInterface
	 */
	public static function getCache( string $namespace = '', int $defaultLifetime = 0, string $location = '' ): TagAwareAdapterInterface {

		if ( $location === '' ) {
			$location = commonsbooking_sanitizeArrayorString( Settings::getOption( COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options', 'cache_location' ) );
		}
		$identifier = Settings::getOption( COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options', 'cache_adapter' ) ?: 'filesystem';
		try {
			$adapter = self::getAdapter(
				$identifier,
				$namespace,
				$defaultLifetime,
				$location
			);
		} catch ( \CommonsBooking\Psr\Cache\CacheException $e ) {
			// fall back to generic filesystem adapter, if it fails
			try {
				commonsbooking_write_log( $e->getMessage() . '\n' . 'Falling back to Filesystem adapter' );
				$adapter = new FilesystemTagAwareAdapter( $namespace, $defaultLifetime );
			} catch ( \Exception $e ) {
				commonsbooking_write_log( 'Falling back to filesystem adapter failed with error message' . '\n' . $e->getMessage() . '\n' . 'Cache has been disabled' );
				$adapter = self::getNullAdapter();
			}
		}
		return $adapter;
	}

	/**
	 * Will get all the available adapters for the cache.
	 * Adapters need to implement the AdapterInterface.
	 * When we select it from a menu, we only need to pass the labels.
	 *
	 * @param bool $onlyLabels Will get associative array with adapter identifier as key and translated label as value
	 * @return ($onlyLabels is true ? array<string, string> : array<string, array{label: string, factory: callable}>)
	 */
	public static function getAdapters( bool $onlyLabels = false ): array {
		$adapters = [
			'filesystem' => [
				'label' => __( 'Filesystem', 'commonsbooking' ),
				'factory' => function ( array $config ) {
					$location = $config['cacheLocation'] ?: sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'symfony-cache';
					if ( ! is_writable( $location ) ) {
						throw new CacheException(
							// translators: %s directory path of the operating system
							sprintf( commonsbooking_sanitizeHTML( __( 'Directory %s could not be written to.', 'commonsbooking' ) ), $config['cacheLocation'] )
						);
					}
					return new FilesystemTagAwareAdapter(
						$config['namespace'],
						$config['defaultLifetime'],
						$config['cacheLocation']
					);
				},
			],
			'redis' => [
				'label' => __( 'Redis', 'commonsbooking' ),
				'factory' => function ( array $config ) {
					return new RedisTagAwareAdapter(
						RedisTagAwareAdapter::createConnection( $config['cacheLocation'] ),
						$config['namespace'],
						$config['defaultLifetime']
					);
				},
			],
			'disabled' => [
				'label' => __( 'Disabled', 'commonsbooking' ),
				'factory' => \Closure::fromCallable( [ self::class, 'getNullAdapter' ] ),
			],
		];

		if ( $onlyLabels ) {
			$labels = [];
			foreach ( $adapters as $identifier => $label ) {
				$labels[ $identifier ] = $label['label'];
			}
			return $labels;
		} else {
			return $adapters;
		}
	}

	/**
	 * This will get an adapter by the adapter identifier.
	 *
	 * @param string $identifier
	 * @param string $namespace
	 * @param int    $defaultLifetime
	 * @param string $cacheLocation
	 * @return TagAwareAdapterInterface
	 * @throws \CommonsBooking\Psr\Cache\CacheException
	 */
	public static function getAdapter( string $identifier, string $namespace, int $defaultLifetime, string $cacheLocation = '' ): TagAwareAdapterInterface {
		if ( self::isDisabled() ) {
			return self::getNullAdapter();
		}
		$adapters = self::getAdapters();
		if ( ! array_key_exists( $identifier, $adapters ) ) {
			throw new CacheException( sprintf( 'Adapter %s not found', $identifier ) ); // Not translated bc this is a developer error
		}
		try {
			return $adapters[ $identifier ]['factory'](
				[
					'namespace' => $namespace,
					'defaultLifetime' => $defaultLifetime,
					'cacheLocation' => $cacheLocation,
				]
			);
		} catch ( Exception $e ) { // Symfony adapters do not always throw CacheException, for example the REDIS adapter can throw InvalidArgumentException
			throw new CacheException( $e->getMessage() . $e->getTraceAsString() );
		}
	}

	/**
	 * Returns a NullAdapter wrapped in TagAwareAdapterInterface.
	 * This is the adapter used when caching is disabled.
	 *
	 * @return TagAwareAdapterInterface
	 */
	private static function getNullAdapter(): TagAwareAdapterInterface {
		return new TagAwareAdapter( new NullAdapter() );
	}

	/**
	 * Saves cache item based on calling class, function and args.
	 *
	 * @param mixed                  $value
	 * @param array<int, int|string> $tags
	 * @param mixed|null             $custom_id
	 * @param string|null            $expirationString set expiration as timestamp or string 'midnight' to set expiration to 00:00 next day
	 *
	 * @return bool
	 */
	public static function setCacheItem( $value, array $tags, $custom_id = null, ?string $expirationString = null ): bool {
		try {
			// Set a default expiration to make sure, that we get rid of stale items, if there are some
			// too much space
			$expiration = 604800; // 7 days

			$tags = array_map( 'strval', $tags );
			$tags = array_filter( $tags );

			if ( ! count( $tags ) ) {
				$tags = [ 'misc' ];
			}

			if ( is_numeric( $expirationString ) ) {
				$expiration = intval( $expirationString );
			} elseif ( $expirationString === 'midnight' ) {
				// if expiration is set to 'midnight' we calculate the duration in seconds until midnight
				$datetime   = current_time( 'timestamp' );
				$expiration = strtotime( 'tomorrow', $datetime ) - $datetime;
			}

			$cache     = self::getCache( '', intval( $expiration ) );
			$cacheKey  = self::getCacheId( $custom_id );
			$cacheItem = $cache->getItem( $cacheKey );
			$cacheItem->tag( $tags );
			$cacheItem->set( $value );
			$cacheItem->expiresAfter( intval( $expiration ) );

			return $cache->save( $cacheItem );
		} catch ( \CommonsBooking\Psr\Cache\CacheException $e ) {
			commonsbooking_write_log( sprintf( 'Could not set cache item (params $val = %s, $tags = %s, $custom_id = %s, $expirationString = %s): message: %s, traceback: %s', $value, implode( ', ', $tags ), $custom_id, $expirationString, $e->getMessage(), $e->getTraceAsString() ) );
		} catch ( Exception $e ) {
			commonsbooking_write_log( sprintf( 'Could not set cache item (params $val = %s, $tags = %s, $custom_id = %s, $expirationString = %s): message: %s, traceback: %s', $value, implode( ', ', $tags ), $custom_id, $expirationString, $e->getMessage(), $e->getTraceAsString() ) );
		}
		return false;
	}

	/**
	 * Deletes cache entries.
	 *
	 * @param array<int, int|string> $tags
	 *
	 * @return void
	 *
	 * @throws \CommonsBooking\Psr\Cache\InvalidArgumentException
	 */
	public static function clearCache( array $tags = [] ): void {
		if ( ! count( $tags ) ) {
			self::getCache()->clear();
		} else {
			self::getCache()->invalidateTags( $tags );
		}

		// Delete expired cache items (only for Pruneable Interfaces)
		if ( is_a( self::getCache(), 'CommonsBooking\Symfony\Component\Cache\PruneableInterface' ) ) {
			self::getCache()->prune();
		}

		set_transient( 'clearCacheHasBeenDone', true, 45 );
	}

	/**
	 * Calls clearCache using WP Cron.
	 * Why? ClearCache can be resource intensive on larger instances and should be offloaded.
	 *
	 * @param array<int, int|string> $tags to clear cache for
	 *
	 * @return void
	 */
	public static function scheduleClearCache( array $tags = [] ): void {
		$event = wp_schedule_single_event( time(), self::$clearCacheHook, [ $tags ], true );
		// TODO document why only on wp-error, why this can fail, why we don't re-try or do other things, instead of forcing the execution of this resource intensive task?
		if ( is_wp_error( $event ) ) {
			// runs the event right away, when scheduling fails
			self::clearCache( $tags );
		}
	}

	/**
	 * Add js to frontend on cache clear.
	 *
	 * @return void
	 */
	public static function addWarmupAjaxToOutput() {
		if ( get_transient( 'clearCacheHasBeenDone' ) ) {
			delete_transient( 'clearCacheHasBeenDone' );
			wp_add_inline_script(
				'cb-scripts-public',
				'
				jQuery.ajax({
		            url: cb_ajax_cache_warmup.ajax_url,
		            method: "POST",
		            data: {
		                _ajax_nonce: cb_ajax_cache_warmup.nonce,
		                action: "cb_cache_warmup"
		            }
				});'
			);
		}
	}

	/**
	 * Warms up the cache by executing all supported shortcode calls found on published pages.
	 *
	 * @return void
	 */
	public static function warmupCache(): void {
		try {
			check_ajax_referer( 'cb_cache_warmup' );   // dies with 403 on invalid/missing nonce
			global $wpdb;
			$table_posts = $wpdb->prefix . 'posts';

			// First get all pages with cb shortcodes
			$sql   = "SELECT post_content FROM $table_posts WHERE
			  post_content LIKE '%[cb_%]%' AND
			  post_type = 'page' AND
			  post_status = 'publish'";
			$pages = $wpdb->get_results( $sql );

			$shortcodeNamesToCache = array_keys( self::$cbShortCodeFunctions );

			$regex = get_shortcode_regex( $shortcodeNamesToCache ); // robust shortcode-regex generator from WordPress

			// Now extract shortcode calls including attributes and bodies
			$shortCodeCalls = [];
			foreach ( $pages as $page ) {
				preg_match_all( "/$regex/", $page->post_content, $shortcodeMatches, PREG_SET_ORDER );

				// Process each matched shortcode
				foreach ( $shortcodeMatches as $match ) {
					$shortCode        = $match[2]; // shortcode name e.g., "cb_search"
					$attributesString = isset( $match[3] ) ? $match[3] : ''; // e.g., " id=123"

					$shortCodeCalls[] = [
						'shortcode'  => $shortCode,
						'attributes' => self::getShortcodeAndAttributes( $shortCode . $attributesString )[1],
						'body'       => isset( $match[5] ) ? trim( $match[5] ) : '',
					];
				}
			}

			// Filter duplicate calls
			$shortCodeCalls = array_unique( $shortCodeCalls, SORT_REGULAR );

			self::runShortcodeCalls( $shortCodeCalls );
		} catch ( \Exception $exception ) {
			if ( WP_DEBUG ) {
				wp_send_json(
					array(
						'success' => false,
						'error'   => true,
						'message' => sprintf( 'cache warmup failed with message: %s, trace: %s', $exception->getMessage(), $exception->getTraceAsString() ),
					)
				);
			} else {
				wp_send_json(
					array(
						'success' => false,
						'error'   => true,
						'message' => 'cache warmup failed',
					)
				);
			}
		}
		wp_send_json(
			array(
				'success' => true,
				'error'   => false,
				'message' => 'cache successfully warmed up',
			)
		);
	}

	/**
	 * Renders connection status information for the cache adapter settings view.
	 *
	 * @param array<string, mixed> $field_args
	 * @param CMB2_Field           $field
	 *
	 * @return void
	 */
	public static function renderCacheStatus( array $field_args, CMB2_Field $field ): void {
		$success           = true;
		$errorMessage      = '';
		$adapterIdentifier = Settings::getOption( COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options', 'cache_adapter' );
		try {
			$adapter = self::getAdapter(
				$adapterIdentifier,
				'',
				0,
				commonsbooking_sanitizeArrayorString( Settings::getOption( COMMONSBOOKING_PLUGIN_SLUG . '_options_advanced-options', 'cache_location' ) )
			);
		} catch ( CacheException $e ) {
			$success      = false;
			$errorMessage = commonsbooking_sanitizeArrayorString( $e->getMessage() );
		}
		?>
		<div class="cmb-row cmb-type-text table-layout">
			<div class="cmb-th">
				<?php echo __( 'Connection status:', 'commonsbooking' ); ?>
			</div>
			<div class="cmb-th">
				<?php
				if ( self::isDisabled() ) {
					echo '<div style="color:orange">';
					echo __( 'Cache was disabled through external setting. Please see the documentation for more information.', 'commonsbooking' );
				} elseif ( $adapterIdentifier === 'disabled' ) {
					echo '<div style="color:orange">';
					echo __( 'Cache is disabled.', 'commonsbooking' );
				} elseif ( $success ) {
					echo '<div style="color:green">';
					echo __( 'Cache adapter successfully connected.', 'commonsbooking' );
				} else {
					echo '<div style="color:red">';
					echo $errorMessage;
				}
				echo '</div>';

				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the "clear cache" button row for the cache settings view.
	 *
	 * @param array<string, mixed> $field_args
	 * @param CMB2_Field           $field
	 *
	 * @return void
	 */
	public static function renderClearCacheButton( array $field_args, CMB2_Field $field ): void {
		?>
		<div class="cmb-row cmb-type-text ">
			<div class="cmb-th">
				<label for="clear-cache-button"><?php echo esc_html__( 'Clear all cache items', 'commonsbooking' ); ?></label>
			</div>
			<div class="cmb-td">
				<button type="submit" id="clear-cache-button" class="button button-secondary" name="submit-cmb"
						value="clear-cache">
					<?php echo esc_html__( 'Clear Cache', 'commonsbooking' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Iterates through array and statically executes given functions.
	 *
	 * @param array<int, array{shortcode: string, attributes: array<string, string>, body: string}> $shortCodeCalls array of tuples of shortcode name strings and tuples of class + static function.
	 *
	 * @return void
	 */
	private static function runShortcodeCalls( array $shortCodeCalls ): void {
		foreach ( $shortCodeCalls as $shortCodeCall ) {
			$shortcodeFunction = $shortCodeCall['shortcode'];
			$attributes        = $shortCodeCall['attributes'];
			$shortcodeBody     = $shortCodeCall['body'];

			if ( array_key_exists( $shortcodeFunction, self::$cbShortCodeFunctions ) ) {
				list($class, $function) = self::$cbShortCodeFunctions[ $shortcodeFunction ];

				try {
					$class::$function( $attributes, $shortcodeBody );
				} catch ( Exception $e ) {
					// Writes error to log anyway
					error_log( (string) $e ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}
	}

	/**
	 * Extracts shortcode and attributes from shortcode string.
	 *
	 * @param string $shortCode
	 *
	 * @return array{0: string|null, 1: array<string, string>}
	 */
	private static function getShortcodeAndAttributes( string $shortCode ): array {
		$shortCodeParts = explode( ' ', $shortCode );
		$shortCodeParts = array_map(
			function ( $part ) {
				$trimmed = trim( $part );
				$trimmed = str_replace( "\xc2\xa0", '', $trimmed );
				return $trimmed;
			},
			$shortCodeParts
		);

		$shortCode = array_shift( $shortCodeParts );

		$args = [];
		foreach ( $shortCodeParts as $part ) {
			$parts = explode( '=', $part );
			$key   = $parts[0];
			$value = '';
			if ( count( $parts ) > 1 ) {
				$value = $parts[1];
				if ( preg_match( '/^".*"$/', $value ) ) {
					$value = substr( $value, 1, -1 );
				}
			}

			$args[ $key ] = $value;
		}

		return [ $shortCode, $args ];
	}

	/**
	 * Maps supported shortcode names to the tuple of class and static method used for cache warmup.
	 *
	 * @var array<string, array{0: class-string, 1: string}>
	 */
	private static array $cbShortCodeFunctions = [
		'cb_items' => array( \CommonsBooking\View\Item::class, 'shortcode' ),
		'cb_bookings' => array( \CommonsBooking\View\Booking::class, 'shortcode' ),
		'cb_locations' => array( \CommonsBooking\View\Location::class, 'shortcode' ),
		'cb_map' => array( MapShortcode::class, 'execute' ),
		'cb_search' => array( \CommonsBooking\Map\SearchShortcode::class, 'execute' ),
		'cb_items_table' => array( Calendar::class, 'renderTable' ),
	];

	/**
	 * Tells if the cache is disabled externally.
	 * This is usually the case, when WP_DEBUG is enabled or the commonsbooking_disableCache filter is
	 * used as an override. This is sometimes necessary when the filesystem adapter,
	 * which is the default adapter, crashes upon initialization. (Causes fatal error).
	 *
	 * When the user has selected "disabled" as cache adapter,
	 * this will return false bc this function only considers external disablement.
	 *
	 * @return bool
	 */
	private static function isDisabled(): bool {
		$isDisabled = WP_DEBUG;

		return apply_filters( 'commonsbooking_disableCache', $isDisabled );
	}
}
