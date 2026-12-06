<?php
/**
 * Write to and empty the plugin's log, so E2E tests can arrange what the logs page shows.
 *
 * `POST   /wp-json/bh-wp-autologin-urls-development/v1/logs` `{ "message": "…", "level": "notice" }`
 * `DELETE /wp-json/bh-wp-autologin-urls-development/v1/logs`
 *
 * @package brianhenryie/bh-wp-autologin-urls
 */

declare( strict_types = 1 );

namespace BrianHenryIE\WP_Autologin_URLs\Development_Plugin\REST;

use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LoggerInterface;
use BrianHenryIE\WP_Autologin_URLs\Psr\Log\LogLevel;
use BrianHenryIE\WP_Autologin_URLs\WP_Logger\API_Interface as Logger_API_Interface;
use WP_Http;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers `bh-wp-autologin-urls-development/v1/logs`.
 */
class Logs_REST_Controller {

	const REST_NAMESPACE = 'bh-wp-autologin-urls-development/v1';
	const REST_BASE      = 'logs';

	/**
	 * @param LoggerInterface      $logger     The plugin's logger, to write entries with.
	 * @param Logger_API_Interface $logger_api The logger's API, to delete the log files with.
	 */
	public function __construct(
		protected LoggerInterface $logger,
		protected Logger_API_Interface $logger_api,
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
	 * @see Logs_REST_Controller::register_hooks()
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_BASE,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'message' => array(
							'description'       => 'The log message.',
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'level'   => array(
							'description' => 'The PSR-3 level. The plugin only records entries at or above its configured level.',
							'type'        => 'string',
							'default'     => LogLevel::NOTICE,
							'enum'        => array(
								LogLevel::DEBUG,
								LogLevel::INFO,
								LogLevel::NOTICE,
								LogLevel::WARNING,
								LogLevel::ERROR,
							),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_items' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Only administrators may write to or empty the log.
	 */
	public function permissions_check(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Write one entry to the plugin's log.
	 *
	 * @param WP_REST_Request $request The message and level.
	 *
	 * @phpstan-param WP_REST_Request<array{message:string, level:string}> $request
	 */
	public function create_item( WP_REST_Request $request ): WP_REST_Response {

		/** @var string $message */
		$message = $request->get_param( 'message' );
		/** @var string $level */
		$level = $request->get_param( 'level' );

		$this->logger->log( $level, $message );

		return new WP_REST_Response(
			array(
				'message' => $message,
				'level'   => $level,
			),
			WP_Http::CREATED
		);
	}

	/**
	 * Delete all the plugin's log files.
	 *
	 * @param WP_REST_Request $request Unused.
	 *
	 * @phpstan-param WP_REST_Request<array<string,mixed>> $request
	 */
	public function delete_items( WP_REST_Request $request ): WP_REST_Response {

		$result = $this->logger_api->delete_all_logs();

		return new WP_REST_Response(
			array(
				'success'       => $result['success'],
				'deleted_count' => count( $result['deleted_files'] ),
			),
			$result['success'] ? WP_Http::OK : WP_Http::INTERNAL_SERVER_ERROR
		);
	}
}
