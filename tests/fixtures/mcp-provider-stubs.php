<?php
/** Test doubles for standalone and Novamira-scoped MCP Adapter providers. */

declare( strict_types=1 );

namespace MainWP\MCP\Bridge\Tests\Fixtures {
	class Component {
		/** @var array<string, mixed> */
		public array $config;

		/** @param array<string, mixed> $config */
		public function __construct( array $config ) {
			$this->config = $config;
		}

		/** @param array<string, mixed> $config */
		public static function fromArray( array $config ): self {
			return new static( $config );
		}
	}
}

namespace WP\MCP\Core {
	final class McpAdapter {
		public const VERSION = '0.6.1';
		/** @var array<int, mixed> */
		public array $server_args = array();

		public static function instance(): self {
			return new self();
		}

		/** @return self */
		/** @param mixed ...$args @return self */
		public function create_server( ...$args ) {
			$this->server_args = $args;
			return $this;
		}
	}
}

namespace WP\MCP\Transport {
	class HttpTransport {}
}

namespace WP\MCP\Infrastructure\ErrorHandling {
	class ErrorLogMcpErrorHandler {}
}

namespace WP\MCP\Infrastructure\Observability {
	class NullMcpObservabilityHandler {}
}

namespace WP\MCP\Domain\Tools {
	class McpTool extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}

namespace WP\MCP\Domain\Resources {
	class McpResource extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}

namespace WP\MCP\Domain\Prompts {
	class McpPrompt extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}

namespace Novamira\Vendor\WP\MCP\Core {
	final class McpAdapter {
		public const VERSION = '0.6.1';
		/** @var array<int, mixed> */
		public array $server_args = array();

		public static function instance(): self {
			return new self();
		}

		/** @return self */
		/** @param mixed ...$args @return self */
		public function create_server( ...$args ) {
			$this->server_args = $args;
			return $this;
		}
	}
}

namespace Novamira\Vendor\WP\MCP\Transport {
	class HttpTransport {}
}

namespace Novamira\Vendor\WP\MCP\Infrastructure\ErrorHandling {
	class ErrorLogMcpErrorHandler {}
}

namespace Novamira\Vendor\WP\MCP\Infrastructure\Observability {
	class NullMcpObservabilityHandler {}
}

namespace Novamira\Vendor\WP\MCP\Domain\Tools {
	class McpTool extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}

namespace Novamira\Vendor\WP\MCP\Domain\Resources {
	class McpResource extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}

namespace Novamira\Vendor\WP\MCP\Domain\Prompts {
	class McpPrompt extends \MainWP\MCP\Bridge\Tests\Fixtures\Component {}
}
