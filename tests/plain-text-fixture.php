<?php
/** A native renderer double for the isolated save and translation tests. */
declare( strict_types=1 );

namespace Elementor\Core\DynamicTags {
	class Manager {
		public const MODE_REMOVE = 'remove';
		private string $mode = 'render';
		public function get_parsing_mode(): string { return $this->mode; }
		public function set_parsing_mode( string $mode ): void { $this->mode = $mode; }
	}
}

namespace Elementor {
	class Plugin {
		public static $instance;
	}
	Plugin::$instance = (object) array(
		'dynamic_tags' => new Core\DynamicTags\Manager(),
		'db'           => new class {
			public int $renders = 0;
			public bool $fail = false;
			public function get_plain_text_from_data( array $data ): string {
				++$this->renders;
				if ( $this->fail ) {
					ob_start();
					throw new \RuntimeException( 'Widget render failure' );
				}
				if ( Core\DynamicTags\Manager::MODE_REMOVE !== Plugin::$instance->dynamic_tags->get_parsing_mode() ) {
					throw new \RuntimeException( 'Expected native tag removal' );
				}
				return $data[0]['settings']['title'] ?? '';
			}
		},
	);
}
