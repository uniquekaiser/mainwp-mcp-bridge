<?php
/** PHPUnit bootstrap with intentionally small WordPress function stubs. */

declare( strict_types=1 );

require_once __DIR__ . '/fixtures/mcp-provider-stubs.php';

define( 'MINUTE_IN_SECONDS', 60 );
define( 'MAINWP_MCP_BRIDGE_VERSION', '0.5.0-test' );
define( 'MAINWP_MCP_BRIDGE_FILE', dirname( __DIR__ ) . '/mainwp-mcp-plugin.php' );
define( 'MAINWP_VERSION', '6.1.8' );

$GLOBALS['mmb_options']                  = array();
$GLOBALS['mmb_transients']               = array();
$GLOBALS['mmb_settings_error']           = array();
$GLOBALS['mmb_uuid_counter']             = 0;
$GLOBALS['mmb_abilities']                = array();
$GLOBALS['mmb_current_user_id']          = 1;
$GLOBALS['mmb_filters']                  = array();
$GLOBALS['mmb_prepared_schema_calls']    = 0;
$GLOBALS['mmb_prepared_schema_override'] = null;

class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	public function __construct( string $code = '', string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function get_option( string $key, $default = false ) { return $GLOBALS['mmb_options'][ $key ] ?? $default; }
function get_site_option( string $key, $default = false ) { return get_option( $key, $default ); }
function add_settings_error( string $setting, string $code, string $message, string $type = 'error' ): void { $GLOBALS['mmb_settings_error'][] = compact( 'setting', 'code', 'message', 'type' ); }
function get_transient( string $key ) {
	if ( ! isset( $GLOBALS['mmb_transients'][ $key ] ) ) return false;
	$item = $GLOBALS['mmb_transients'][ $key ];
	if ( $item['expires'] < time() ) { unset( $GLOBALS['mmb_transients'][ $key ] ); return false; }
	return $item['value'];
}
function set_transient( string $key, $value, int $expiration ): bool { $GLOBALS['mmb_transients'][ $key ] = array( 'value' => $value, 'expires' => time() + $expiration ); return true; }
function delete_transient( string $key ): bool { unset( $GLOBALS['mmb_transients'][ $key ] ); return true; }
function wp_json_encode( $value, int $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_generate_uuid4(): string { ++$GLOBALS['mmb_uuid_counter']; return sprintf( '00000000-0000-4000-8000-%012d', $GLOBALS['mmb_uuid_counter'] ); }
function get_current_blog_id(): int { return 1; }
function home_url( string $path = '' ): string { return 'https://dashboard.example.test' . $path; }
function get_bloginfo( string $show = '' ): string { return '7.1'; }
function is_multisite(): bool { return false; }
function wp_strip_all_tags( string $value ): string { return strip_tags( $value ); }
function get_current_user_id(): int { return (int) $GLOBALS['mmb_current_user_id']; }
function wp_get_ability( string $name ) { return $GLOBALS['mmb_abilities'][ $name ] ?? null; }
function wp_get_abilities(): array { return $GLOBALS['mmb_abilities']; }
function wp_prepare_json_schema_for_client( array $schema, string $schema_profile = 'draft-04' ): array {
	++$GLOBALS['mmb_prepared_schema_calls'];
	return is_array( $GLOBALS['mmb_prepared_schema_override'] ) ? $GLOBALS['mmb_prepared_schema_override'] : $schema;
}
function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['mmb_filters'][ $hook ][ $priority ][] = array( $callback, $accepted_args );
	return true;
}
function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter( $hook, $callback, $priority, $accepted_args );
}
function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}
function do_action( string $hook, ...$args ): void {
	$GLOBALS['mmb_actions'][ $hook ][] = $args;
}
function apply_filters( string $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['mmb_filters'][ $hook ] ) ) return $value;
	ksort( $GLOBALS['mmb_filters'][ $hook ] );
	foreach ( $GLOBALS['mmb_filters'][ $hook ] as $callbacks ) {
		foreach ( $callbacks as $item ) {
			$all   = array_merge( array( $value ), $args );
			$value = $item[0]( ...array_slice( $all, 0, $item[1] ) );
		}
	}
	return $value;
}

require_once dirname( __DIR__ ) . '/includes/class-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-github-updater.php';
require_once dirname( __DIR__ ) . '/includes/class-dependencies.php';
require_once dirname( __DIR__ ) . '/includes/class-policy.php';
require_once dirname( __DIR__ ) . '/includes/class-rate-limiter.php';
require_once dirname( __DIR__ ) . '/includes/class-confirmation-store.php';
require_once dirname( __DIR__ ) . '/includes/class-responses.php';
require_once dirname( __DIR__ ) . '/includes/class-tool-factory.php';
require_once dirname( __DIR__ ) . '/includes/class-ability-exposure.php';
require_once dirname( __DIR__ ) . '/includes/class-prompts.php';
require_once dirname( __DIR__ ) . '/includes/class-resources.php';
require_once dirname( __DIR__ ) . '/includes/class-plugin.php';
