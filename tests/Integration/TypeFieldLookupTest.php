<?php

namespace Tests\Integration;

use ReflectionMethod;
use ThemePlate\Core\Field\TypeField;
use ThemePlate\Core\Helper\AssetsHelper;
use WP_HTML_Tag_Processor;
use WP_Query;
use WP_Term_Query;
use WP_User_Query;
use WPDieException;

// phpcs:disable WordPress.Security.NonceVerification, WordPress.DB.SlowDBQuery, WordPress.WP.GlobalVariablesOverride.Prohibited
class TypeFieldLookupTest extends \WP_UnitTestCase {
	/**
	 * Legacy data-options text as the browser read it, and the query string
	 * jQuery 3.7.1's `$.param()` built from it (WordPress's bundled jQuery,
	 * run over `JSON.parse()` of that text).
	 */
	private const LEGACY = array(
		'post'      => array(
			'{"post_type":["post","page"],"posts_per_page":5,"ignore_sticky_posts":true,"cache_results":false,"post_parent":null,"meta_query":{"relation":"OR","0":{"key":"note","value":"say \"hi\" \\\\ there","compare":"!="},"1":{"key":"rank","value":[1,2.5,3],"compare":"IN","type":"NUMERIC"}},"tax_query":[],"mixed":["a",[],{"k":"v"},7,null,["x",true],""],"orderby":{"menu_order":"ASC","title":"DESC"},"sparse":{"5":"five","1":"one","z":"zed"},"numbers":[1.0e+21,1.0e-7,123456789.125,0,7,9007199254740993,-2.5e-7,1000000000000000]}',
			'options%5Bpost_type%5D%5B%5D=post&options%5Bpost_type%5D%5B%5D=page&options%5Bposts_per_page%5D=5&options%5Bignore_sticky_posts%5D=true&options%5Bcache_results%5D=false&options%5Bpost_parent%5D=&options%5Bmeta_query%5D%5B0%5D%5Bkey%5D=note&options%5Bmeta_query%5D%5B0%5D%5Bvalue%5D=say%20%22hi%22%20%5C%20there&options%5Bmeta_query%5D%5B0%5D%5Bcompare%5D=!%3D&options%5Bmeta_query%5D%5B1%5D%5Bkey%5D=rank&options%5Bmeta_query%5D%5B1%5D%5Bvalue%5D%5B%5D=1&options%5Bmeta_query%5D%5B1%5D%5Bvalue%5D%5B%5D=2.5&options%5Bmeta_query%5D%5B1%5D%5Bvalue%5D%5B%5D=3&options%5Bmeta_query%5D%5B1%5D%5Bcompare%5D=IN&options%5Bmeta_query%5D%5B1%5D%5Btype%5D=NUMERIC&options%5Bmeta_query%5D%5Brelation%5D=OR&options%5Bmixed%5D%5B%5D=a&options%5Bmixed%5D%5B2%5D%5Bk%5D=v&options%5Bmixed%5D%5B%5D=7&options%5Bmixed%5D%5B%5D=&options%5Bmixed%5D%5B5%5D%5B%5D=x&options%5Bmixed%5D%5B5%5D%5B%5D=true&options%5Bmixed%5D%5B%5D=&options%5Borderby%5D%5Bmenu_order%5D=ASC&options%5Borderby%5D%5Btitle%5D=DESC&options%5Bsparse%5D%5B1%5D=one&options%5Bsparse%5D%5B5%5D=five&options%5Bsparse%5D%5Bz%5D=zed&options%5Bnumbers%5D%5B%5D=1e%2B21&options%5Bnumbers%5D%5B%5D=1e-7&options%5Bnumbers%5D%5B%5D=123456789.125&options%5Bnumbers%5D%5B%5D=0&options%5Bnumbers%5D%5B%5D=7&options%5Bnumbers%5D%5B%5D=9007199254740992&options%5Bnumbers%5D%5B%5D=-2.5e-7&options%5Bnumbers%5D%5B%5D=1000000000000000',
		),
		'user'      => array(
			'{"role__in":["editor","author"],"role__not_in":["subscriber"],"orderby":"display_name","count_total":true,"number":20,"meta_query":[{"key":"nickname","value":"O\'Brien \"Bob\" \\\\","compare":"!="}]}',
			'options%5Brole__in%5D%5B%5D=editor&options%5Brole__in%5D%5B%5D=author&options%5Brole__not_in%5D%5B%5D=subscriber&options%5Borderby%5D=display_name&options%5Bcount_total%5D=true&options%5Bnumber%5D=20&options%5Bmeta_query%5D%5B0%5D%5Bkey%5D=nickname&options%5Bmeta_query%5D%5B0%5D%5Bvalue%5D=O\'Brien%20%22Bob%22%20%5C&options%5Bmeta_query%5D%5B0%5D%5Bcompare%5D=!%3D',
		),
		'term'      => array(
			'{"taxonomy":["category","post_tag"],"hide_empty":false,"exclude":[1],"child_of":0,"name__like":"Cat","note":"a\\\\b \"q\""}',
			'options%5Btaxonomy%5D%5B%5D=category&options%5Btaxonomy%5D%5B%5D=post_tag&options%5Bhide_empty%5D=false&options%5Bexclude%5D%5B%5D=1&options%5Bchild_of%5D=0&options%5Bname__like%5D=Cat&options%5Bnote%5D=a%5Cb%20%22q%22',
		),
		'roundtrip' => array(
			'{"post_type":["post"],"meta_key":"label","meta_value":"A&B<C>","note":"say \"hi\" \\\\ there"}',
			'options%5Bpost_type%5D%5B%5D=post&options%5Bmeta_key%5D=label&options%5Bmeta_value%5D=A%26B%3CC%3E&options%5Bnote%5D=say%20%22hi%22%20%5C%20there',
		),
	);

	/**
	 * The field options the legacy texts above were printed from.
	 */
	private const CONFIGS = array(
		'post'      => array(
			'post_type'           => array( 'post', 'page' ),
			'posts_per_page'      => '5',
			'ignore_sticky_posts' => true,
			'cache_results'       => false,
			'post_parent'         => null,
			'meta_query'          => array(
				'relation' => 'OR',
				array(
					'key'     => 'note',
					'value'   => 'say "hi" \\ there',
					'compare' => '!=',
				),
				array(
					'key'     => 'rank',
					'value'   => array( '1', '2.50', 3 ),
					'compare' => 'IN',
					'type'    => 'NUMERIC',
				),
			),
			'tax_query'           => array(),
			'mixed'               => array( 'a', array(), array( 'k' => 'v' ), 7, null, array( 'x', true ), '' ),
			'orderby'             => array(
				'menu_order' => 'ASC',
				'title'      => 'DESC',
			),
			'sparse'              => array(
				5   => 'five',
				1   => 'one',
				'z' => 'zed',
			),
			'numbers'             => array( '1e21', '0.0000001', '123456789.125', '-0', '007', '9007199254740993', '-2.5e-7', '1e15' ),
		),
		'user'      => array(
			'role__in'     => array( 'editor', 'author' ),
			'role__not_in' => array( 'subscriber' ),
			'orderby'      => 'display_name',
			'count_total'  => true,
			'number'       => '20',
			'meta_query'   => array(
				array(
					'key'     => 'nickname',
					'value'   => 'O\'Brien "Bob" \\',
					'compare' => '!=',
				),
			),
		),
		'term'      => array(
			'taxonomy'   => array( 'category', 'post_tag' ),
			'hide_empty' => false,
			'exclude'    => array( '1' ),
			'child_of'   => 0,
			'name__like' => 'Cat',
			'note'       => 'a\\b "q"',
		),
		'roundtrip' => array(
			'post_type'  => array( 'post' ),
			'meta_key'   => 'label',
			'meta_value' => 'A&amp;B<C>',
			'note'       => 'say "hi" \\ there',
		),
	);

	private static int $author;
	private static int $other;
	private static int $editor;

	/**
	 * Whether a lookup handler is running.
	 */
	private bool $in_lookup = false;

	/**
	 * Split ID queries of lookups that reached the end of `posts_request_ids`.
	 */
	private int $split_id_queries = 0;

	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		self::$other  = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function tear_down(): void {
		$_GET = array();
		unset( $_REQUEST['_ajax_nonce'] );
		_unregister_post_type( 'tp_book' );

		parent::tear_down();
	}

	/**
	 * Renders a lookup field and reads its options element as a browser would.
	 *
	 * @return array{action: string, options: string, signature: string, value: string}
	 */
	private function render( string $type, array $options, array $value = array() ): array {
		$field = new TypeField(
			'test',
			array(
				'type'    => $type,
				'options' => $options,
			)
		);

		$field->set_id( 'test' );
		$field->set_name( 'test' );
		ob_start();
		$field->render( $value );

		$tags = new WP_HTML_Tag_Processor( (string) ob_get_clean() );

		$tags->next_tag( array( 'class_name' => 'select2-options' ) );

		return array(
			'action'    => (string) $tags->get_attribute( 'data-action' ),
			'options'   => (string) $tags->get_attribute( 'data-options' ),
			'signature' => (string) $tags->get_attribute( 'data-signature' ),
			'value'     => (string) $tags->get_attribute( 'data-value' ),
		);
	}

	/**
	 * Calls a lookup with the request slashed, as WordPress slashes `$_GET`.
	 *
	 * @return array|string The decoded response, or "die:<status>:<message>".
	 */
	private function lookup( string $type, array $request ) {
		$_GET                    = wp_slash( $request );
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( AssetsHelper::LOADER_ACTION );

		$handler = array( TypeField::class, 'get_' . $type . 's' );

		ob_start();

		$this->in_lookup = true;

		try {
			if ( is_callable( $handler ) ) {
				$handler();
			}
		} catch ( WPDieException $e ) {
			if ( 0 !== $e->getCode() ) {
				ob_end_clean();

				return 'die:' . $e->getCode() . ':' . $e->getMessage();
			}
		} finally {
			$this->in_lookup = false;
		}

		return json_decode( (string) ob_get_clean(), true );
	}

	private function request( array $field, array $extra = array() ): array {
		return array_merge(
			array(
				'search'  => '',
				'_page'   => array( 'paged' => 1 ),
				'action'  => $field['action'],
				'options' => $field['options'],
			),
			array( 'signature' => $field['signature'] ),
			$extra
		);
	}

	/**
	 * @param array|string $response
	 */
	private function response( $response ): array {
		$this->assertIsArray( $response );

		return (array) $response;
	}

	/**
	 * @param array|string $response
	 * @return int[]
	 */
	private function ids( $response, bool $sort = true ): array {
		$ids = array_column( $this->response( $response )['results'], 'id' );

		if ( $sort ) {
			sort( $ids );
		}

		return $ids;
	}

	/**
	 * @return array|string
	 */
	private function find( string $type, array $options, int $user, array $extra = array() ) {
		wp_set_current_user( $user );

		return $this->lookup( $type, $this->request( $this->render( $type, $options ), $extra ) );
	}

	private function post( int $author, string $status, array $args = array() ): int {
		if ( 'future' === $status ) {
			$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		}

		return self::factory()->post->create(
			array_merge(
				array(
					'post_author' => $author,
					'post_status' => $status,
					'post_title'  => $status,
				),
				$args
			)
		);
	}

	/**
	 * @return array<string, int>
	 */
	private function posts_in_every_status( int $author, string $type = 'post' ): array {
		$ids = array();

		foreach ( array( 'publish', 'private', 'draft', 'pending', 'future', 'trash', 'auto-draft' ) as $status ) {
			$ids[ $status ] = $this->post( $author, $status, array( 'post_type' => $type ) );
		}

		return $ids;
	}

	/**
	 * Lookups still pass `hide_empty => false` as the truthy string "false",
	 * so each term gets a post.
	 *
	 * @return int[]
	 */
	private function terms( string $taxonomy, int $count, array $args = array() ): array {
		$ids = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$ids[] = self::factory()->term->create( array_merge( array( 'taxonomy' => $taxonomy ), $args ) );

			wp_set_object_terms( $this->post( self::$other, 'publish' ), end( $ids ), $taxonomy );
		}

		return $ids;
	}

	private function sorted( array $ids ): array {
		sort( $ids );

		return $ids;
	}

	/**
	 * Acts as another plugin that makes WordPress split post queries into an
	 * ID query and a fetch by ID. "requested" asks for the split before the
	 * lookup's own callbacks run; "late" asks for it after them; "replaced"
	 * asks before them and replaces the split ID query after them. Every split
	 * ID query a lookup runs is counted.
	 */
	private function split_by_another_plugin( string $when ): void {
		if ( 'late' !== $when ) {
			add_filter( 'split_the_query', '__return_true' );
		}

		$id_query = function ( string $request ) use ( $when ): string {
			global $wpdb;

			// Creating posts runs queries too; only those of a lookup count.
			if ( ! $this->in_lookup ) {
				return $request;
			}

			++$this->split_id_queries;

			return 'replaced' === $when ? "SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} WHERE {$wpdb->posts}.post_type = 'post'" : $request;
		};

		// Callbacks added again while each query runs come after the lookup's own.
		add_action(
			'pre_get_posts',
			function () use ( $when, $id_query ): void {
				if ( 'late' === $when ) {
					remove_filter( 'split_the_query', '__return_true', PHP_INT_MAX );
					add_filter( 'split_the_query', '__return_true', PHP_INT_MAX );
				}

				remove_filter( 'posts_request_ids', $id_query, PHP_INT_MAX );
				add_filter( 'posts_request_ids', $id_query, PHP_INT_MAX );
			}
		);
	}

	/**
	 * @param mixed ...$args
	 * @return mixed
	 */
	private static function invoke( string $method, ...$args ) {
		$reflection = new ReflectionMethod( TypeField::class, $method );

		$reflection->setAccessible( true );

		return $reflection->invoke( null, ...$args );
	}

	public function for_each_lookup(): array {
		return array(
			'post' => array( 'post', array( 'post' ), 'themeplate_type_users' ),
			'user' => array( 'user', array( 'editor' ), 'themeplate_type_terms' ),
			'term' => array( 'term', array( 'category' ), 'themeplate_type_posts' ),
		);
	}

	/**
	 * @dataProvider for_each_lookup
	 */
	public function test_lookup_rejects_requests_without_a_matching_signature( string $type, array $options, string $other_action ): void {
		wp_set_current_user( self::$editor );

		$field   = $this->render( $type, $options );
		$denied  = 'die:403:-1';
		$altered = str_replace( '}', ',"meta_key":"x"}', $field['options'] );

		$this->assertIsArray( $this->lookup( $type, $this->request( $field ) ) );

		$request = $this->request( $field );
		unset( $request['signature'] );
		$this->assertSame( $denied, $this->lookup( $type, $request ), 'missing signature' );

		unset( $request['options'] );
		$this->assertSame( $denied, $this->lookup( $type, $request ), 'no options at all' );

		$this->assertSame( $denied, $this->lookup( $type, $this->request( $field, array( 'options' => $altered ) ) ), 'other options' );
		$this->assertSame( $denied, $this->lookup( $type, $this->request( $field, array( 'signature' => self::invoke( 'sign', $other_action, $field['options'] ) ) ) ), 'other action' );

		wp_set_current_user( self::$author );
		$this->assertSame( $denied, $this->lookup( $type, $this->request( $field ) ), 'other user' );
	}

	public function test_signature_failure_dies_like_a_failed_nonce(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', fn() => array( $this, 'wp_die_handler' ) );
		wp_set_current_user( self::$editor );

		$request = $this->request( $this->render( 'post', array( 'post' ) ) );

		$_GET = wp_slash( $request );

		$_REQUEST['_ajax_nonce'] = 'invalid';

		try {
			TypeField::get_posts();
			$this->fail( 'The nonce check did not die.' );
		} catch ( WPDieException $e ) {
			$nonce = 'die:' . $e->getCode() . ':' . $e->getMessage();
		}

		$request['signature'] = 'invalid';

		$this->assertSame( 'die:403:-1', $nonce );
		$this->assertSame( $nonce, $this->lookup( 'post', $request ) );
	}

	public function test_post_lookup_shows_authors_only_published_posts_of_others_whatever_the_request_adds(): void {
		$others = $this->posts_in_every_status( self::$other );
		$extra  = array(
			'_page'       => array(
				'paged'       => 1,
				'post_status' => 'any',
				'author'      => self::$other,
			),
			'post_status' => 'private',
			'perm'        => 'editable',
		);

		wp_set_current_user( self::$author );

		$field = $this->render( 'post', array( 'post' ) );

		$this->assertSame( 'die:403:-1', $this->lookup( 'post', $this->request( $field, array( 'options' => '{"post_type":["post"],"post_status":"any"}' ) ) ) );
		$this->assertSame( array( $others['publish'] ), $this->ids( $this->lookup( 'post', $this->request( $field, $extra ) ) ) );
	}

	public function for_post_status_any(): array {
		return array(
			'default filters'  => array( array() ),
			'suppress_filters' => array( array( 'suppress_filters' => true ) ),
		);
	}

	/**
	 * @dataProvider for_post_status_any
	 */
	public function test_post_status_any_shows_others_restricted_posts_only_to_capable_users( array $config ): void {
		$where = 0;

		if ( array() !== $config ) {
			add_filter(
				'posts_where',
				function ( string $sql ) use ( &$where ): string {
					++$where;

					return $sql . ' AND 1=0';
				}
			);
		}

		$others  = $this->posts_in_every_status( self::$other );
		$own     = $this->posts_in_every_status( self::$author );
		$options = array_merge(
			array(
				'post_type'      => array( 'post' ),
				'post_status'    => 'any',
				'posts_per_page' => 50,
			),
			$config
		);
		$visible = array( 'publish', 'private', 'draft', 'pending', 'future' );

		$this->assertSame(
			$this->sorted( array_merge( array( $others['publish'] ), array_values( array_intersect_key( $own, array_flip( $visible ) ) ) ) ),
			$this->ids( $this->find( 'post', $options, self::$author ) )
		);
		$this->assertSame(
			$this->sorted( array_merge( array_values( array_intersect_key( $others, array_flip( $visible ) ) ), array_values( array_intersect_key( $own, array_flip( $visible ) ) ) ) ),
			$this->ids( $this->find( 'post', $options, self::$editor ) )
		);
		$this->assertSame( 0, $where, 'posts_where stays suppressed' );
	}

	/**
	 * @dataProvider for_post_status_any
	 */
	public function test_visibility_is_checked_per_post_type( array $config ): void {
		register_post_type(
			'tp_book',
			array(
				'capability_type' => 'book',
				'map_meta_cap'    => true,
			)
		);

		$posts   = $this->posts_in_every_status( self::$other );
		$books   = $this->posts_in_every_status( self::$other, 'tp_book' );
		$own     = $this->post( self::$editor, 'draft', array( 'post_type' => 'tp_book' ) );
		$options = array_merge(
			array(
				'post_type'      => array( 'post', 'tp_book' ),
				'post_status'    => 'any',
				'posts_per_page' => 50,
			),
			$config
		);
		$visible = array_flip( array( 'publish', 'private', 'draft', 'pending', 'future' ) );

		$book = get_post_type_object( 'tp_book' );

		$this->assertNotNull( $book );
		$this->assertFalse( $book && user_can( self::$editor, $book->cap->read_private_posts ) );
		$this->assertSame(
			$this->sorted( array_merge( array_values( array_intersect_key( $posts, $visible ) ), array( $books['publish'], $own ) ) ),
			$this->ids( $this->find( 'post', $options, self::$editor ) )
		);
		$this->assertSame(
			$this->sorted( array( $posts['publish'], $books['publish'] ) ),
			$this->ids( $this->find( 'post', $options, self::$author ) )
		);
	}

	/**
	 * @dataProvider for_post_status_any
	 */
	public function test_attachments_take_the_status_of_their_parent( array $config ): void {
		$draft     = $this->post( self::$other, 'draft' );
		$published = $this->post( self::$other, 'publish' );
		$trashed   = $this->post( self::$other, 'draft' );
		$restored  = $this->post( self::$other, 'publish' );

		wp_trash_post( $trashed );
		wp_trash_post( $restored );

		$attach = function ( int $parent_id ): int {
			return self::factory()->attachment->create_object(
				array(
					'file'           => 'image-' . $parent_id . '.jpg',
					'post_parent'    => $parent_id,
					'post_author'    => self::$other,
					'post_mime_type' => 'image/jpeg',
				)
			);
		};

		$hidden = array( $attach( $draft ), $attach( $trashed ) );
		$shown  = array( $attach( 0 ), $attach( $published ), $attach( $restored ), $attach( 999999 ) );
		$own    = self::factory()->attachment->create_object(
			array(
				'file'           => 'own.jpg',
				'post_parent'    => $draft,
				'post_author'    => self::$author,
				'post_mime_type' => 'image/jpeg',
			)
		);

		$options = array_merge(
			array(
				'post_type'      => array( 'attachment' ),
				'post_status'    => 'any',
				'posts_per_page' => 50,
			),
			$config
		);

		$this->assertSame( 'draft', get_post_status( $hidden[1] ) );
		$this->assertSame( 'publish', get_post_status( $shown[3] ) );
		$this->assertSame( $this->sorted( array_merge( $shown, array( $own ) ) ), $this->ids( $this->find( 'post', $options, self::$author ) ) );
		$this->assertSame( $this->sorted( array_merge( $shown, $hidden, array( $own ) ) ), $this->ids( $this->find( 'post', $options, self::$editor ) ) );
	}

	public function test_pages_hold_only_visible_posts_when_hidden_ones_sort_first(): void {
		$visible = array();

		for ( $i = 0; $i < 15; $i++ ) {
			$visible[] = $this->post( self::$other, 'publish', array( 'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '2020-01-01' ) - $i * HOUR_IN_SECONDS ) ) );
		}

		for ( $i = 0; $i < 12; $i++ ) {
			$this->post( self::$other, 'draft', array( 'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '2021-01-01' ) - $i * HOUR_IN_SECONDS ) ) );
		}

		wp_set_current_user( self::$author );

		$field = $this->render(
			'post',
			array(
				'post_type'   => array( 'post' ),
				'post_status' => 'any',
			)
		);
		$first = $this->response( $this->lookup( 'post', $this->request( $field ) ) );
		$last  = $this->response( $this->lookup( 'post', $this->request( $field, array( '_page' => array( 'paged' => 2 ) ) ) ) );

		$this->assertSame( array_slice( $visible, 0, 10 ), $this->ids( $first, false ) );
		$this->assertTrue( $first['pagination']['more'] );
		$this->assertSame( array_slice( $visible, 10 ), $this->ids( $last, false ) );
		$this->assertFalse( $last['pagination']['more'] );
	}

	public function test_post_lookup_returns_nothing_when_another_callback_answers_the_query(): void {
		$draft = $this->post( self::$other, 'draft' );

		$this->post( self::$other, 'publish' );
		add_filter( 'posts_pre_query', fn() => array( get_post( $draft ) ) );

		$this->assertSame( array(), $this->ids( $this->find( 'post', array( 'post' ), self::$author ) ) );
	}

	public function for_split_by_another_plugin(): array {
		return array(
			'split requested, default filters'            => array( 'requested', array() ),
			'split requested, suppress_filters'           => array( 'requested', array( 'suppress_filters' => true ) ),
			'late split, default filters'                 => array( 'late', array() ),
			'late split, suppress_filters'                => array( 'late', array( 'suppress_filters' => true ) ),
			'late ID query replacement, default filters'  => array( 'replaced', array() ),
			'late ID query replacement, suppress_filters' => array( 'replaced', array( 'suppress_filters' => true ) ),
		);
	}

	/**
	 * Each lookup starts with an empty cache, since a cached result of the
	 * same lookup would skip the query.
	 *
	 * @dataProvider for_split_by_another_plugin
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_splits_the_query( string $when, array $config ): void {
		$others  = $this->posts_in_every_status( self::$other );
		$own     = $this->posts_in_every_status( self::$author );
		$options = array_merge(
			array(
				'post_type'      => array( 'post' ),
				'post_status'    => 'any',
				'posts_per_page' => 50,
			),
			$config
		);
		$visible = array_values( array_intersect_key( $own, array_flip( array( 'publish', 'private', 'draft', 'pending', 'future' ) ) ) );
		$saved   = array( $others['publish'], $others['private'], $others['draft'], $own['draft'] );
		$splits  = 'late' === $when ? 1 : 0;

		$this->split_by_another_plugin( $when );

		wp_cache_flush();
		$this->assertSame( $this->sorted( array_merge( array( $others['publish'] ), $visible ) ), $this->ids( $this->find( 'post', $options, self::$author ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the lookup' );

		$this->split_id_queries = 0;

		wp_cache_flush();
		$this->assertSame( $this->sorted( array( $others['publish'], $own['draft'] ) ), $this->ids( $this->find( 'post', $options, self::$author, array( 'ids__in' => $saved ) ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the saved-value load' );
	}

	public function for_split_pages(): array {
		return array(
			'split requested' => array( 'requested', 0 ),
			'late split'      => array( 'late', 2 ),
		);
	}

	/**
	 * Pages match those of the unsplit lookup; one split ID query runs per
	 * page in the late case.
	 *
	 * @dataProvider for_split_pages
	 */
	public function test_pages_hold_only_visible_posts_when_another_plugin_splits_the_query( string $when, int $splits ): void {
		$this->split_by_another_plugin( $when );
		$this->test_pages_hold_only_visible_posts_when_hidden_ones_sort_first();
		$this->assertSame( $splits, $this->split_id_queries );
	}

	public function test_post_lookup_returns_nothing_when_another_callback_rewrites_its_split_id_query(): void {
		$this->post( self::$other, 'draft' );
		$this->post( self::$other, 'publish' );
		$this->split_by_another_plugin( 'late' );
		add_filter( 'posts_request_ids', fn( string $request ): string => str_replace( 'WHERE 1=1', 'WHERE 2=2', $request ) );

		$this->assertSame( array(), $this->ids( $this->find( 'post', array( 'post' ), self::$author ) ) );
		$this->assertSame( 1, $this->split_id_queries );
	}

	public function test_signed_options_survive_the_attribute_round_trip(): void {
		list( $json, $query ) = self::LEGACY['roundtrip'];

		$labelled = $this->post( self::$other, 'publish' );

		$this->post( self::$other, 'publish' );
		add_post_meta( $labelled, 'label', 'A&B<C>' );
		wp_set_current_user( self::$editor );

		$field = $this->render( 'post', self::CONFIGS['roundtrip'] );

		$this->assertSame( $json, $this->legacy_attribute( 'roundtrip' ) );
		$this->assertSame( array( $labelled ), $this->legacy_results( 'post', $query ) );
		$this->assertSame( array( $labelled ), $this->ids( $this->lookup( 'post', $this->request( $field ) ) ) );
	}

	public function test_options_that_made_invalid_legacy_json_keep_their_restrictions(): void {
		$options = array(
			'post_type' => array( 'page' ),
			'note'      => 'x&quot;y',
		);
		$page    = $this->post( self::$other, 'publish', array( 'post_type' => 'page' ) );

		$this->post( self::$other, 'publish' );
		wp_set_current_user( self::$editor );

		$tags = new WP_HTML_Tag_Processor( '<div data-options="' . esc_attr( (string) wp_json_encode( $options, JSON_NUMERIC_CHECK ) ) . '"></div>' );
		$tags->next_tag();
		$this->assertNull( json_decode( (string) $tags->get_attribute( 'data-options' ) ) );

		$field = $this->render( 'post', $options );

		$_GET = wp_slash( $this->request( $field ) );
		$this->assertSame( wp_slash( array_merge( $options, array( 'note' => 'x"y' ) ) ), self::invoke( 'verified_options', 'post' ) );
		$this->assertSame( array( $page ), $this->ids( $this->lookup( 'post', $this->request( $field ) ) ) );
	}

	public function test_user_lookup_stays_on_the_configured_roles(): void {
		$editors = self::factory()->user->create_many( 2, array( 'role' => 'editor' ) );
		$extra   = array(
			'_page' => array(
				'paged'          => 1,
				'role'           => 'author',
				'search_columns' => array( 'user_email' ),
			),
			'role'  => 'author',
		);

		$this->assertSame(
			$this->sorted( array_merge( $editors, array( self::$editor ) ) ),
			$this->ids( $this->find( 'user', array( 'editor' ), self::$author, $extra ) )
		);
	}

	public function test_term_lookup_stays_on_the_configured_taxonomy(): void {
		$categories = $this->terms( 'category', 2 );

		$this->terms( 'post_tag', 2 );

		$options = array(
			'taxonomy'   => array( 'category' ),
			'hide_empty' => false,
			'exclude'    => array( get_option( 'default_category' ) ),
		);
		$extra   = array(
			'_page'    => array(
				'paged'    => 1,
				'taxonomy' => 'post_tag',
			),
			'taxonomy' => 'post_tag',
		);

		$this->assertSame( $this->sorted( $categories ), $this->ids( $this->find( 'term', $options, self::$author, $extra ) ) );
	}

	public function test_term_pages_count_the_configured_query(): void {
		$terms   = $this->terms( 'category', 12 );
		$options = array(
			'taxonomy'   => array( 'category' ),
			'hide_empty' => false,
			'exclude'    => array_merge( array( get_option( 'default_category' ) ), array_slice( $terms, 10 ) ),
		);

		$found = $this->response( $this->find( 'term', $options, self::$author ) );

		$this->assertCount( 10, $found['results'] );
		$this->assertFalse( $found['pagination']['more'] );

		$options['exclude'] = array( get_option( 'default_category' ) );

		$this->assertTrue( $this->response( $this->find( 'term', $options, self::$author ) )['pagination']['more'] );
	}

	public function test_requested_post_ids_only_narrow_the_configured_query(): void {
		list( $a, $b, $c ) = self::factory()->post->create_many( 3, array( 'post_author' => self::$other ) );

		$draft = $this->post( self::$other, 'draft' );
		$ids   = array( 'ids__in' => array( $a, $b, $draft ) );
		$find  = fn( array $options, array $extra = array() ) => $this->ids( $this->find( 'post', array_merge( array( 'post_type' => array( 'post' ) ), $options ), self::$author, array() === $extra ? $ids : $extra ) );

		$this->assertSame( array( $a, $b ), $find( array() ) );
		$this->assertSame( array( $b ), $find( array( 'post__not_in' => array( $a ) ) ) );
		$this->assertSame( array( $b ), $find( array( 'post__in' => array( $b, $c ) ) ) );
		$this->assertSame(
			array( $a ),
			$find(
				array(
					'post__in'     => array( $a ),
					'post__not_in' => array( $a ),
				)
			)
		);
	}

	/**
	 * @dataProvider for_each_lookup
	 */
	public function test_requested_ids_that_sanitize_to_nothing_match_nothing( string $type, array $options ): void {
		$this->post( self::$other, 'publish' );
		$this->terms( 'category', 1 );
		wp_set_current_user( self::$author );

		$field = $this->render( $type, $options, array( 'first', 'second' ) );
		$saved = json_decode( $field['value'], true );
		$none  = array(
			'results'    => array(),
			'pagination' => array(
				'more' => false,
			),
		);

		$this->assertSame( array( 'first', 'second' ), $saved, 'the saved-value load sends the parsed data-value' );
		$this->assertSame( $none, $this->lookup( $type, $this->request( $field, array( 'ids__in' => $saved ) ) ) );
		$this->assertSame( $none, $this->lookup( $type, $this->request( $field, array( 'ids__in' => array( '0', '-3', array( 5 ) ) ) ) ) );
		$this->assertSame( $none, $this->lookup( $type, $this->request( $field, array( 'ids__in' => '' ) ) ) );
		$this->assertNotEmpty( $this->ids( $this->lookup( $type, $this->request( $field ) ) ), 'without ids__in the lookup lists as usual' );
	}

	public function test_requested_user_ids_only_narrow_the_configured_query(): void {
		list( $a, $b, $c ) = self::factory()->user->create_many( 3, array( 'role' => 'editor' ) );

		$find = fn( array $options ) => $this->ids( $this->find( 'user', array_merge( array( 'role' => array( 'editor' ) ), $options ), self::$author, array( 'ids__in' => array( $a, $b, self::$author ) ) ) );

		$this->assertSame( array( $a, $b ), $find( array() ) );
		$this->assertSame( array( $b ), $find( array( 'exclude' => array( $a ) ) ) );
		$this->assertSame( array( $b ), $find( array( 'include' => array( $b, $c ) ) ) );
		$this->assertSame(
			array( $a ),
			$find(
				array(
					'include' => array( $a ),
					'exclude' => array( $a ),
				)
			)
		);
	}

	public function test_requested_term_ids_only_narrow_the_configured_query(): void {
		list( $a, $b, $c ) = $this->terms( 'category', 3 );

		list( $child ) = $this->terms( 'category', 1, array( 'parent' => $a ) );
		list( $tag )   = $this->terms( 'post_tag', 1 );
		$find          = fn( array $options ) => $this->ids(
			$this->find(
				'term',
				array_merge(
					array(
						'taxonomy'   => array( 'category' ),
						'hide_empty' => false,
					),
					$options
				),
				self::$author,
				array( 'ids__in' => array( $a, $b, $child, $tag ) )
			)
		);

		$this->assertSame( $this->sorted( array( $a, $b, $child ) ), $find( array() ) );
		$this->assertSame( $this->sorted( array( $b, $child ) ), $find( array( 'exclude' => array( $a ) ) ) );
		$this->assertSame( array( $b ), $find( array( 'exclude_tree' => array( $a ) ) ) );
		$this->assertSame( array( $b ), $find( array( 'include' => array( $b, $c ) ) ) );
		$this->assertSame(
			array( $a ),
			$find(
				array(
					'include'      => array( $a ),
					'exclude_tree' => array( $a ),
				)
			)
		);
	}

	public function for_parity(): array {
		return array(
			'post' => array( 'post' ),
			'user' => array( 'user' ),
			'term' => array( 'term' ),
		);
	}

	/**
	 * @dataProvider for_parity
	 */
	public function test_signed_options_reach_the_query_as_the_legacy_request_did( string $type ): void {
		list( $json, $query ) = self::LEGACY[ $type ];

		parse_str( $query, $legacy );
		wp_set_current_user( self::$editor );

		$_GET = wp_slash( $this->request( $this->render( $type, self::CONFIGS[ $type ] ) ) );

		$this->assertSame( $json, $this->legacy_attribute( $type ) );
		$this->assertSame( wp_slash( $legacy['options'] ), self::invoke( 'verified_options', $type ) );
	}

	/**
	 * @dataProvider for_parity
	 */
	public function test_signed_lookup_returns_the_legacy_results( string $type ): void {
		list( , $query ) = self::LEGACY[ $type ];

		$ranked = function ( string $status, string $post_type, string $rank ): int {
			$post = $this->post( self::$other, $status, array( 'post_type' => $post_type ) );

			add_post_meta( $post, 'rank', $rank );

			return $post;
		};
		$ranked( 'publish', 'post', '1' );
		$ranked( 'publish', 'page', '3' );
		$ranked( 'private', 'page', '3' );
		$ranked( 'publish', 'post', '4' );
		$this->terms( 'category', 1, array( 'name' => 'Cat one' ) );
		$this->terms( 'category', 1, array( 'name' => 'Dog' ) );
		$this->terms( 'post_tag', 1, array( 'name' => 'Catalog' ) );
		self::factory()->category->create( array( 'name' => 'Cat empty' ) );

		$expected = $this->legacy_results( $type, $query );

		$this->assertNotEmpty( $expected );
		$this->assertSame( $expected, $this->ids( $this->find( $type, self::CONFIGS[ $type ], self::$editor ) ) );
	}

	/**
	 * The legacy attribute, `esc_attr()` over the JSON, as a browser reads it.
	 */
	private function legacy_attribute( string $name ): string {
		$json = $this->render( 'roundtrip' === $name ? 'post' : $name, self::CONFIGS[ $name ] )['options'];
		$tags = new WP_HTML_Tag_Processor( '<div data-options="' . esc_attr( $json ) . '"></div>' );

		$tags->next_tag();

		return (string) $tags->get_attribute( 'data-options' );
	}

	/**
	 * Runs the query the legacy handler built from the legacy request.
	 *
	 * @return int[]
	 */
	private function legacy_results( string $type, string $query ): array {
		parse_str( $query, $legacy );

		$options = (array) wp_slash( $legacy['options'] );

		switch ( $type ) {
			case 'user':
				$found = ( new WP_User_Query(
					array_merge(
						array(
							'search'  => '**',
							'number'  => 10,
							'include' => '',
						),
						$options,
						array( 'paged' => 1 )
					)
				) )->get_results();
				$ids   = wp_list_pluck( $found, 'ID' );
				break;
			case 'term':
				$found = ( new WP_Term_Query(
					array_merge(
						array(
							'search'  => '',
							'number'  => 10,
							'include' => '',
							'offset'  => 0,
						),
						$options
					)
				) )->get_terms();
				$ids   = wp_list_pluck( (array) $found, 'term_id' );
				break;
			default:
				$defaults = array(
					'post_status'    => 'publish',
					's'              => '',
					'posts_per_page' => 10,
					'post__in'       => '',
				);

				if ( 1 < count( (array) ( $options['post_type'] ?? array() ) ) ) {
					$defaults['orderby'] = array( 'post_type' => 'ASC' );
				}

				$ids = wp_list_pluck( (array) ( new WP_Query( array_merge( $defaults, $options, array( 'paged' => 1 ) ) ) )->posts, 'ID' );
		}

		$ids = array_map( 'intval', $ids );

		sort( $ids );

		return $ids;
	}
}
