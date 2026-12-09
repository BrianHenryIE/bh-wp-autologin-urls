<?php
/**
 * Read and write the plugin's rows in `wp_options`, exactly as they are stored, so E2E tests can
 * arrange the settings and assert what the settings page saved.
 *
 * The values are the raw `option_value` column, i.e. strings, serialized where WordPress serializes
 * them. `get_option()` is deliberately not used to read: it applies filters and returns whatever
 * type is in the object cache.
 *
 * `GET /wp-json/bh-wp-autologin-urls-development/v1/options`
 * `PUT /wp-json/bh-wp-autologin-urls-development/v1/options` `{ "options": { "name": "value" | null } }`
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Development_Plugin\REST;

use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerInterface;
use WP_Error;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use wpdb;

/**
 * Registers `bh-wp-autologin-urls-development/v1/options`.
 */
class Options_REST_Controller {

	const REST_NAMESPACE = 'bh-wp-autologin-urls-development/v1';
	const REST_BASE      = 'options';

	/**
	 * Only rows whose name begins with this may be read or written.
	 */
	const OPTION_NAME_PREFIX = 'bh_wp_autologin_urls_';

	/**
	 * @param LoggerInterface $logger The plugin's logger, to record the changes made.
	 * @param wpdb            $wpdb   To read the rows without `get_option()`'s filters and cache.
	 */
	public function __construct(
		protected LoggerInterface $logger,
		protected wpdb $wpdb,
	) {
	}

	/**
	 * Add the hook which registers the routes.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * @hooked rest_api_init
	 * @see Options_REST_Controller::register_hooks()
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_BASE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'options' => array(
							'description'          => 'Raw `option_value`s keyed by option name. `null` deletes the row.',
							'type'                 => 'object',
							'required'             => true,
							'additionalProperties' => array(
								'type' => array( 'string', 'null' ),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Only administrators may read or write the options.
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Every one of the plugin's rows in `wp_options`, as stored.
	 *
	 * @param WP_REST_Request $request Unused.
	 *
	 * @phpstan-param WP_REST_Request<array<string,mixed>> $request
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( (object) $this->get_raw_options() );
	}

	/**
	 * Set or delete rows, then return every row as stored.
	 *
	 * @param WP_REST_Request $request The raw values, keyed by option name.
	 *
	 * @phpstan-param WP_REST_Request<array{options:array<string,string|null>}> $request
	 */
	public function update_items( WP_REST_Request $request ): WP_REST_Response|WP_Error {

		/** @var array<string,string|null> $options */
		$options = $request->get_param( 'options' );

		foreach ( array_keys( $options ) as $option_name ) {
			if ( ! str_starts_with( (string) $option_name, self::OPTION_NAME_PREFIX ) ) {
				return new WP_Error(
					'rest_invalid_param',
					sprintf( 'Option names must begin with "%s".', self::OPTION_NAME_PREFIX ),
					array( 'status' => WP_Http::BAD_REQUEST )
				);
			}
		}

		foreach ( $options as $option_name => $raw_value ) {
			if ( null === $raw_value ) {
				delete_option( $option_name );
				$this->logger->info( 'Deleted option {option_name}', array( 'option_name' => $option_name ) );
				continue;
			}

			update_option( $option_name, maybe_unserialize( $raw_value ) );
			$this->logger->info(
				'Set option {option_name} to {option_value}',
				array(
					'option_name'  => $option_name,
					'option_value' => $raw_value,
				)
			);
		}

		return new WP_REST_Response( (object) $this->get_raw_options() );
	}

	/**
	 * The plugin's rows, straight from the database.
	 *
	 * @return array<string,string> Raw `option_value` keyed by `option_name`.
	 */
	protected function get_raw_options(): array {

		// WordPress's coding standard only recognises prepared queries on a variable named `$wpdb`.
		$wpdb = $this->wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		/** @var array<object{option_name:string, option_value:string}> $rows */
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s ORDER BY option_name',
				$wpdb->options,
				$wpdb->esc_like( self::OPTION_NAME_PREFIX ) . '%'
			)
		);
		// phpcs:enable

		$raw_options = array();
		foreach ( $rows as $row ) {
			$raw_options[ $row->option_name ] = $row->option_value;
		}

		return $raw_options;
	}
}
