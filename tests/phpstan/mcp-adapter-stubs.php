<?php
/** Static-analysis-only declarations for the optional external MCP Adapter. */

namespace WP\MCP\Core {
	class McpAdapter {
		public const VERSION = '0.5.0';
		public static function instance(): self {}
		public function create_server( string $id, string $namespace, string $route, string $name, string $description, string $version, array $transports, ?string $error_handler, ?string $observability_handler = null, array $tools = array(), array $resources = array(), array $prompts = array(), ?callable $permission = null ) {}
	}
}

namespace WP\MCP\Transport { class HttpTransport {} }
namespace WP\MCP\Infrastructure\ErrorHandling { class ErrorLogMcpErrorHandler {} }
namespace WP\MCP\Infrastructure\Observability { class NullMcpObservabilityHandler {} }
namespace WP\MCP\Domain\Tools { class McpTool { public static function fromArray( array $config ) {} } }
namespace WP\MCP\Domain\Resources { class McpResource { public static function fromArray( array $config ) {} } }
namespace WP\MCP\Domain\Prompts { class McpPrompt { public static function fromArray( array $config ) {} } }
