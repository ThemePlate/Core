<?php

namespace Tests\Integration;

use ThemePlate\Core\Field\TypeField;
use ThemePlate\Core\Helper\AssetsHelper;
use ThemePlate\Core\Helper\TypeHelper;
use WP_HTML_Tag_Processor;
use WPDieException;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.GlobalVariablesOverride.Prohibited

class TypeHelperTest extends \WP_UnitTestCase {
	/**
	 * The request a lookup field of this type sends, slashed as WordPress slashes `$_GET`.
	 *
	 * @return array<string, mixed>
	 */
	private function signed_request( string $type, array $options, array $extra = array() ): array {
		$field = new TypeField(
			'test',
			array(
				'type'    => $type,
				'options' => $options,
			)
		);

		ob_start();
		$field->render( array() );

		$tags = new WP_HTML_Tag_Processor( (string) ob_get_clean() );

		$tags->next_tag( array( 'class_name' => 'select2-options' ) );

		return wp_slash(
			array_merge(
				array(
					'search'    => '',
					'_page'     => array( 'paged' => 1 ),
					'options'   => (string) $tags->get_attribute( 'data-options' ),
					'signature' => (string) $tags->get_attribute( 'data-signature' ),
				),
				$extra
			)
		);
	}

	private function log_in( string $role ): void {
		$user = self::factory()->user->create( array( 'role' => $role ) );

		$this->assertIsInt( $user );
		wp_set_current_user( $user );
	}

	public function test_lookup_returns_the_response_for_a_signed_request(): void {
		$this->log_in( 'editor' );

		$post = self::factory()->post->create( array( 'post_title' => 'Listed' ) );

		$this->assertSame(
			array(
				'results'    => array(
					array(
						'id'   => $post,
						'text' => 'Listed',
					),
				),
				'pagination' => array( 'more' => false ),
			),
			TypeHelper::lookup( 'post', $this->signed_request( 'post', array( 'post' ) ) )
		);
	}

	public function for_each_type(): array {
		return array(
			'post' => array( 'post', array( 'post' ), 'themeplate_type_posts' ),
			'user' => array( 'user', array( 'editor' ), 'themeplate_type_users' ),
			'term' => array( 'term', array( 'category' ), 'themeplate_type_terms' ),
		);
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_lookup_returns_null_for_a_request_without_a_matching_signature( string $type, array $options, string $action ): void {
		$this->log_in( 'editor' );

		$request  = $this->signed_request( $type, $options );
		$unsigned = $request;
		$bare     = $request;

		unset( $unsigned['signature'], $bare['signature'], $bare['options'] );

		$this->assertIsArray( TypeHelper::lookup( $type, $request ) );
		$this->assertIsArray( TypeHelper::lookup( $type, $request, $action ), 'the own action, named' );
		$this->assertNull( TypeHelper::lookup( $type, $unsigned ), 'no signature' );
		$this->assertNull( TypeHelper::lookup( $type, $bare ), 'no options either' );
		$this->assertNull( TypeHelper::lookup( $type, array( 'options' => array( 'x' ) ) + $request ), 'options not a string' );
		$this->assertNull( TypeHelper::lookup( $type, array( 'options' => str_replace( '}', ',"number":1}', $request['options'] ) ) + $request ), 'other options' );
		$printed = wp_unslash( $request['options'] );

		$this->assertIsString( $printed );
		$this->assertNull( TypeHelper::lookup( $type, array( 'signature' => TypeHelper::sign( 'other', $printed ) ) + $request ), 'signed for another action' );
		$this->assertNull( TypeHelper::lookup( $type, $request, 'other' ), 'checked against another action' );
		$this->assertNull( TypeHelper::lookup( $type, array( 'ids__in' => array( 'x' ) ) + $unsigned ), 'no signature, before the IDs' );
	}

	public function test_lookup_verifies_against_the_action_it_is_given(): void {
		$this->log_in( 'editor' );

		$options = (string) wp_json_encode( array( 'post_type' => array( 'post' ) ) );
		$request = wp_slash(
			array(
				'options'   => $options,
				'signature' => TypeHelper::sign( 'custom_action', $options ),
			)
		);

		$this->assertIsArray( TypeHelper::lookup( 'post', $request, 'custom_action' ) );
		$this->assertNull( TypeHelper::lookup( 'post', $request ) );
	}

	public function test_lookup_reads_an_unknown_type_as_post(): void {
		$this->log_in( 'editor' );

		$post = self::factory()->post->create( array( 'post_title' => 'Listed' ) );

		$this->assertSame( array( $post ), array_column( $this->results( TypeHelper::lookup( 'POSTS', $this->signed_request( 'post', array( 'post' ) ) ) ), 'id' ) );
	}

	private function results( ?array $response ): array {
		$this->assertIsArray( $response );

		return $response['results'];
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_lookup_returns_no_results_for_ids_that_sanitize_to_nothing( string $type, array $options ): void {
		$this->log_in( 'editor' );
		self::factory()->post->create();

		$this->assertSame(
			array(
				'results'    => array(),
				'pagination' => array( 'more' => false ),
			),
			TypeHelper::lookup( $type, $this->signed_request( $type, $options, array( 'ids__in' => array( 'a', '-1', array( 2 ) ) ) ) )
		);
	}

	public function test_lookup_labels_are_read_per_lookup(): void {
		$this->log_in( 'editor' );
		register_post_type( 'tp_book', array( 'labels' => array( 'singular_name' => 'Book' ) ) );
		self::factory()->post->create( array( 'post_title' => 'Listed' ) );

		$request = $this->signed_request( 'post', array( 'post', 'tp_book' ) );

		$this->assertSame( array( 'Post | Listed' ), array_column( $this->results( TypeHelper::lookup( 'post', $request ) ), 'text' ) );

		$object = get_post_type_object( 'post' );

		$this->assertNotNull( $object );

		$object->labels->singular_name = 'Article';

		$this->assertSame( array( 'Article | Listed' ), array_column( $this->results( TypeHelper::lookup( 'post', $request ) ), 'text' ) );
	}

	/**
	 * Fires the AJAX action with `TypeHelper`'s entry point hooked, as WordPress would.
	 *
	 * @return string The output, or "die:<status>:<message>".
	 */
	private function fire( string $type, array $request, ?string $nonce = null ): string {
		$hook     = 'wp_ajax_themeplate_type_' . $type . 's';
		$callback = match ( $type ) {
			'user' => array( TypeHelper::class, 'get_users' ),
			'term' => array( TypeHelper::class, 'get_terms' ),
			default => array( TypeHelper::class, 'get_posts' ),
		};

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );
		add_action( $hook, $callback );

		$_GET                    = $request;
		$_REQUEST['_ajax_nonce'] = $nonce ?? wp_create_nonce( AssetsHelper::LOADER_ACTION );

		ob_start();

		try {
			do_action( $hook );
			$result = 'no die';
		} catch ( WPDieException $e ) {
			$result = 0 === $e->getCode() ? '' : 'die:' . $e->getCode() . ':' . $e->getMessage();
		} finally {
			$output = (string) ob_get_clean();

			remove_action( $hook, $callback );
			remove_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}

		return '' === $result ? $output : $result;
	}

	public function die_handler(): callable {
		return array( $this, 'wp_die_handler' );
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_hooked_entry_points_answer_their_own_action( string $type, array $options ): void {
		$this->log_in( 'editor' );

		$request = $this->signed_request( $type, $options );
		$answer  = (string) wp_json_encode( TypeHelper::lookup( $type, $request ) );

		$this->assertStringStartsWith( '{"results":', $answer );
		$this->assertSame( $answer, $this->fire( $type, $request ) );
		$this->assertSame( 'die:403:-1', $this->fire( $type, array( 'signature' => 'x' ) + $request ) );
		$this->assertSame( '{"results":[],"pagination":{"more":false}}', $this->fire( $type, $this->signed_request( $type, $options, array( 'ids__in' => 'x' ) ) ) );
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_hooked_entry_points_check_the_nonce_first( string $type, array $options ): void {
		$this->log_in( 'editor' );

		$request = $this->signed_request( $type, $options );

		$this->assertSame( 'die:403:-1', $this->fire( $type, $request, 'invalid' ) );
		$this->assertSame( 'die:403:-1', $this->fire( $type, $request, wp_create_nonce( 'other' ) ), 'a nonce for another action' );

		$this->log_in( 'subscriber' );

		$this->assertSame( 'die:403:-1', $this->fire( $type, $request, 'invalid' ), 'before the capability' );
	}

	/**
	 * @dataProvider for_each_type
	 */
	public function test_hooked_entry_points_keep_their_capability_filters( string $type, array $options ): void {
		$this->log_in( 'subscriber' );

		$request = $this->signed_request( $type, $options );
		$filter  = 'themeplate_type_field_capability_get_' . $type . 's';
		$allow   = fn() => 'read';

		$this->assertSame( '', $this->fire( $type, $request ), 'gated' );
		$this->assertSame( '', $this->fire( $type, array( 'signature' => 'x' ) + $request ), 'gated before the signature' );

		add_filter( $filter, $allow );
		$answer = $this->fire( $type, $request );
		remove_filter( $filter, $allow );

		$this->assertStringStartsWith( '{"results":', $answer );
	}

	public function tear_down(): void {
		$_GET = array();
		unset( $_REQUEST['_ajax_nonce'] );
		_unregister_post_type( 'tp_book' );

		$object = get_post_type_object( 'post' );

		if ( null !== $object ) {
			$object->labels->singular_name = 'Post';
		}

		parent::tear_down();
	}
}
