<?php

namespace Tests\Integration;

use ReflectionMethod;
use ThemePlate\Core\Field\TypeField;
use ThemePlate\Core\Helper\AssetsHelper;
use ThemePlate\Core\Helper\TypeHelper;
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

	/**
	 * A field that lists posts in every status.
	 */
	private const ANY_STATUS = array(
		'post_type'      => array( 'post' ),
		'post_status'    => 'any',
		'posts_per_page' => 50,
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

	/**
	 * Lookup meta queries whose join another plugin changed.
	 */
	private int $meta_join_calls = 0;

	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		self::$author = $factory->user->create( array( 'role' => 'author' ) );
		self::$other  = $factory->user->create( array( 'role' => 'author' ) );
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function tear_down(): void {
		$_GET = array();
		unset( $_REQUEST['_ajax_nonce'] );
		_unregister_post_type( 'tp_book' );
		_unregister_taxonomy( 'tp_group' );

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
	 * Another user's and the Author's posts in every status, and the IDs an
	 * `ANY_STATUS` lookup shows the Author and an Editor.
	 *
	 * @return array{others: array<string, int>, own: array<string, int>, author: int[], editor: int[]}
	 */
	private function visibility_fixture(): array {
		$others  = $this->posts_in_every_status( self::$other );
		$own     = $this->posts_in_every_status( self::$author );
		$visible = array_flip( array( 'publish', 'private', 'draft', 'pending', 'future' ) );
		$own_ids = array_values( array_intersect_key( $own, $visible ) );

		return array(
			'others' => $others,
			'own'    => $own,
			'author' => $this->sorted( array_merge( array( $others['publish'] ), $own_ids ) ),
			'editor' => $this->sorted( array_merge( array_values( array_intersect_key( $others, $visible ) ), $own_ids ) ),
		);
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
	 * Acts as another plugin that joins its own table to lookup queries.
	 */
	private function join_by_another_plugin( string $join ): void {
		add_filter( 'posts_join', fn( string $sql ): string => $this->in_lookup ? $sql . ' ' . $join : $sql );
	}

	/**
	 * A join whose derived table has its own `WHERE 1=1`.
	 */
	private static function derived_table_join(): string {
		global $wpdb;

		return "LEFT JOIN (SELECT ID AS tp_extra_id FROM {$wpdb->posts} WHERE 1=1) AS tp_extra ON tp_extra.tp_extra_id = {$wpdb->posts}.ID";
	}

	/**
	 * Looks up posts and fails on any database error the lookup caused.
	 *
	 * @return array|string
	 */
	private function find_cleanly( array $options, int $user, array $extra = array() ) {
		$GLOBALS['EZSQL_ERROR'] = array();

		wp_cache_flush();

		$found = $this->find( 'post', $options, $user, $extra );

		$this->assertSame( array(), $GLOBALS['EZSQL_ERROR'], 'database errors' );

		return $found;
	}

	/**
	 * @param mixed ...$args
	 * @return mixed
	 */
	private static function invoke( string $method, ...$args ) {
		$reflection = new ReflectionMethod( TypeHelper::class, $method );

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

	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_joins_a_table_with_its_own_where(): void {
		$posts = $this->visibility_fixture();
		$saved = array( $posts['others']['publish'], $posts['others']['private'], $posts['others']['draft'], $posts['own']['draft'] );

		$this->join_by_another_plugin( self::derived_table_join() );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
		$this->assertSame( $posts['editor'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$editor ) ) );
		$this->assertSame( $this->sorted( array( $posts['others']['publish'], $posts['own']['draft'] ) ), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author, array( 'ids__in' => $saved ) ) ) );
		$this->assertSame( array( $posts['others']['publish'] ), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author, array( 'ids__in' => array( $posts['others']['publish'] ) ) ) ) );
		$this->assertSame( $this->sorted( $saved ), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$editor, array( 'ids__in' => $saved ) ) ) );
	}

	public function for_joins_by_another_plugin(): array {
		global $wpdb;

		return array(
			'subquery with a comment holding a parenthesis' => array( "LEFT JOIN (SELECT ID AS tp_extra_id /* ) */ FROM {$wpdb->posts} WHERE 1=1) AS tp_extra ON tp_extra.tp_extra_id = {$wpdb->posts}.ID" ),
			'quoted value'              => array( "LEFT JOIN {$wpdb->postmeta} AS tp_extra ON (tp_extra.post_id = {$wpdb->posts}.ID AND tp_extra.meta_key = 'WHERE 1=1')" ),
			'EXISTS subquery in its ON' => array( "LEFT JOIN {$wpdb->postmeta} AS tp_extra ON (tp_extra.post_id = {$wpdb->posts}.ID AND tp_extra.meta_key = 'tp_extra' AND EXISTS (SELECT 1 FROM {$wpdb->posts} AS tp_any WHERE 1=1))" ),
		);
	}

	/**
	 * @dataProvider for_joins_by_another_plugin
	 */
	public function test_post_lookup_keeps_its_visibility_rules_whatever_shape_another_plugins_join_has( string $join ): void {
		$posts = $this->visibility_fixture();

		$this->join_by_another_plugin( $join );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
	}

	/**
	 * @dataProvider for_split_pages
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_joins_a_table_and_splits_the_query( string $when ): void {
		$posts  = $this->visibility_fixture();
		$saved  = array( $posts['others']['publish'], $posts['others']['private'], $posts['own']['draft'] );
		$splits = 'late' === $when ? 1 : 0;

		$this->join_by_another_plugin( self::derived_table_join() );
		$this->split_by_another_plugin( $when );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the lookup' );

		$this->split_id_queries = 0;

		$this->assertSame( $this->sorted( array( $posts['others']['publish'], $posts['own']['draft'] ) ), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author, array( 'ids__in' => $saved ) ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the saved-value load' );
	}

	/**
	 * @dataProvider for_split_pages
	 */
	public function test_pages_hold_only_visible_posts_when_another_plugin_joins_a_table_and_splits_the_query( string $when, int $splits ): void {
		$this->join_by_another_plugin( self::derived_table_join() );
		$this->flush_cache_before_each_lookup();
		$this->test_pages_hold_only_visible_posts_when_another_plugin_splits_the_query( $when, $splits );
	}

	public function test_pages_hold_only_visible_posts_when_another_plugin_joins_a_table(): void {
		$this->join_by_another_plugin( self::derived_table_join() );
		$this->flush_cache_before_each_lookup();
		$this->test_pages_hold_only_visible_posts_when_hidden_ones_sort_first();
	}

	/**
	 * For tests that reuse a test whose lookups keep the cache.
	 */
	private function flush_cache_before_each_lookup(): void {
		add_action(
			'pre_get_posts',
			function (): void {
				if ( $this->in_lookup ) {
					wp_cache_flush();
				}
			}
		);
	}

	public function for_harmless_additions(): array {
		global $wpdb;

		return array(
			'condition with a subquery'          => array( 'posts_where', fn( string $sql ): string => $sql . " AND {$wpdb->posts}.ID IN (SELECT ID FROM {$wpdb->posts} WHERE 1=1)" ),
			'condition ending in a line comment' => array( 'posts_where', fn( string $sql ): string => $sql . ' AND 1=1 -- checked by another plugin' ),
			'top-level OR that matches nothing'  => array( 'posts_where', fn( string $sql ): string => $sql . ' OR 1=0' ),
			'comment added to the request'       => array( 'posts_request', fn( string $sql ): string => '/* another plugin */ ' . $sql ),
		);
	}

	/**
	 * @dataProvider for_harmless_additions
	 */
	public function test_post_lookup_keeps_its_results_when_another_plugin_adds_harmless_sql( string $hook, callable $callback ): void {
		$posts = $this->visibility_fixture();

		add_filter( $hook, fn( string $sql ): string => $this->in_lookup ? $callback( $sql ) : $sql );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
		$this->assertSame( $posts['editor'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$editor ) ) );
	}

	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_adds_a_top_level_or(): void {
		global $wpdb;

		$posts = $this->visibility_fixture();

		add_filter( 'posts_where', fn( string $sql ): string => $this->in_lookup ? $sql . " OR {$wpdb->posts}.post_status = 'private'" : $sql );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
	}

	/**
	 * @dataProvider for_post_status_any
	 */
	public function test_post_lookup_finds_a_search_for_sql_text( array $config ): void {
		$found = $this->post( self::$other, 'publish', array( 'post_title' => 'Notes on WHERE 1=1' ) );

		$this->post( self::$other, 'draft', array( 'post_title' => 'Draft on WHERE 1=1' ) );
		$this->post( self::$other, 'publish' );

		$this->assertSame( array( $found ), $this->ids( $this->find_cleanly( array_merge( self::ANY_STATUS, $config ), self::$author, array( 'search' => 'WHERE 1=1' ) ) ) );
	}

	public function for_suppressed_and_turned_back_on(): array {
		return array(
			'turned back on'  => array( true ),
			'left suppressed' => array( false ),
		);
	}

	/**
	 * @dataProvider for_suppressed_and_turned_back_on
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_turns_filters_back_on( bool $turn_on ): void {
		$posts   = $this->visibility_fixture();
		$options = array_merge( self::ANY_STATUS, array( 'suppress_filters' => true ) );
		$saved   = array( $posts['others']['publish'], $posts['others']['private'], $posts['own']['draft'] );
		$joined  = 0;

		add_action(
			'pre_get_posts',
			function ( WP_Query $query ) use ( $turn_on ): void {
				if ( $turn_on && $this->in_lookup ) {
					$query->set( 'suppress_filters', false );
				}
			}
		);
		add_filter(
			'posts_join',
			function ( string $sql ) use ( &$joined ): string {
				++$joined;

				return $sql . ' ' . self::derived_table_join();
			}
		);

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( $this->sorted( array( $posts['others']['publish'], $posts['own']['draft'] ) ), $this->ids( $this->find_cleanly( $options, self::$author, array( 'ids__in' => $saved ) ) ) );
		$this->assertSame( $turn_on ? 2 : 0, $joined, 'the join ran only with filters on' );
	}

	public function for_rewrites_by_another_plugin(): array {
		global $wpdb;

		$plain = "SELECT {$wpdb->posts}.* FROM {$wpdb->posts} WHERE 1=1 AND {$wpdb->posts}.post_type = 'post'";

		return array(
			'WHERE rebuilt after the lookup'         => array( 'posts_clauses_request', fn( array $clauses ): array => array_merge( $clauses, array( 'where' => " AND {$wpdb->posts}.post_type = 'post'" ) ), '' ),
			'WHERE rebuilt after the lookup, joined' => array( 'posts_clauses_request', fn( array $clauses ): array => array_merge( $clauses, array( 'where' => " AND {$wpdb->posts}.post_type = 'post'" ) ), self::derived_table_join() ),
			'request replaced'                       => array( 'posts_request', fn(): string => $plain, '' ),
		);
	}

	/**
	 * Each rewrite runs after the lookup's own callbacks.
	 *
	 * @dataProvider for_rewrites_by_another_plugin
	 */
	public function test_post_lookup_returns_nothing_when_another_plugin_rewrites_its_query( string $hook, callable $rewrite, string $join ): void {
		$posts = $this->visibility_fixture();

		if ( '' !== $join ) {
			$this->join_by_another_plugin( $join );
		}

		add_action(
			'pre_get_posts',
			function () use ( $hook, $rewrite ): void {
				remove_filter( $hook, $rewrite, PHP_INT_MAX );
				add_filter( $hook, $rewrite, PHP_INT_MAX );
			}
		);

		$this->assertNotEmpty( $posts['author'] );
		$this->assertSame( array(), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
	}

	public function test_post_lookup_returns_nothing_when_another_plugin_replaces_its_split_id_query_first(): void {
		global $wpdb;

		$posts = $this->visibility_fixture();

		$this->split_by_another_plugin( 'late' );
		add_filter( 'posts_request_ids', fn( string $request ): string => $this->in_lookup ? "SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} WHERE 1=1 AND {$wpdb->posts}.post_type = 'post'" : $request );

		$this->assertNotEmpty( $posts['author'] );
		$this->assertSame( array(), $this->ids( $this->find_cleanly( self::ANY_STATUS, self::$author ) ) );
		$this->assertSame( 1, $this->split_id_queries );
	}

	/**
	 * Another user's posts in four statuses plus a second published one, and
	 * the two published posts an Author may see.
	 *
	 * @return array{others: array<string, int>, published: int[]}
	 */
	private function two_published_posts(): array {
		$others = array();

		foreach ( array( 'publish', 'private', 'draft', 'pending' ) as $status ) {
			$others[ $status ] = $this->post( self::$other, $status );
		}

		return array(
			'others'    => $others,
			'published' => $this->sorted( array( $others['publish'], $this->post( self::$other, 'publish' ) ) ),
		);
	}

	/**
	 * Acts as another plugin that changes the join of lookups' meta queries,
	 * and counts its calls in `$meta_join_calls`.
	 *
	 * @param callable(int, string): string $join Gets the call count, from 1, and the join; returns the new join.
	 */
	private function meta_join_by_another_plugin( callable $join ): void {
		add_filter(
			'get_meta_sql',
			function ( $sql, $queries, $type, $table, $column, $context ) use ( $join ) {
				if ( ! $this->in_lookup || ! $context instanceof WP_Query || ! is_array( $sql ) ) {
					return $sql;
				}

				$sql['join'] = $join( ++$this->meta_join_calls, $sql['join'] );

				return $sql;
			},
			10,
			6
		);
	}

	/**
	 * An `ANY_STATUS` field whose meta query asks for posts without the key.
	 */
	private static function meta_query_options( array $config, string $key = 'tp_missing' ): array {
		return array_merge(
			self::ANY_STATUS,
			array(
				'meta_query' => array(
					array(
						'key'     => $key,
						'compare' => 'NOT EXISTS',
					),
				),
			),
			$config
		);
	}

	/**
	 * A join to a derived table with its own `WHERE 1=1`, named apart by the
	 * suffix.
	 */
	private static function derived_meta_join( string $suffix = '' ): string {
		global $wpdb;

		return " LEFT JOIN (SELECT post_id AS tp_meta_id FROM {$wpdb->postmeta} WHERE 1=1 AND meta_key = 'tp_none') AS tp_meta{$suffix} ON tp_meta{$suffix}.tp_meta_id = {$wpdb->posts}.ID";
	}

	public function for_meta_queries_holding_where(): array {
		return array(
			'NOT EXISTS key, suppress_filters'             => array( 'key', array( 'suppress_filters' => true ), '' ),
			'NOT EXISTS key, default filters'              => array( 'key', array(), '' ),
			'meta join by another plugin, suppress_filters' => array( 'join', array( 'suppress_filters' => true ), '' ),
			'meta join by another plugin, default filters' => array( 'join', array(), '' ),
			'meta join by another plugin, late split, suppressed' => array( 'join', array( 'suppress_filters' => true ), 'late' ),
		);
	}

	/**
	 * @dataProvider for_meta_queries_holding_where
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_its_meta_query_holds_where( string $source, array $config, string $split ): void {
		$posts   = $this->two_published_posts();
		$options = self::meta_query_options( $config, 'key' === $source ? 'WHERE 1=1' : 'tp_missing' );
		$splits  = '' === $split ? 0 : 1;

		if ( 'join' === $source ) {
			$this->meta_join_by_another_plugin( fn( int $call, string $join ): string => $join . self::derived_meta_join() );
		}

		if ( '' !== $split ) {
			$this->split_by_another_plugin( $split );
		}

		$this->assertSame( $posts['published'], $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the lookup' );

		$this->split_id_queries = 0;

		$this->assertSame( array( $posts['published'][0] ), $this->ids( $this->find_cleanly( $options, self::$author, array( 'ids__in' => array( $posts['published'][0], $posts['others']['draft'] ) ) ) ) );
		$this->assertSame( $splits, $this->split_id_queries, 'split ID queries of the saved-value load' );
	}

	public function for_meta_joins_that_change(): array {
		return array(
			'text changing per call'       => array( fn( int $call, string $join ): string => $join . self::derived_meta_join( (string) $call ), array( true, true, true ) ),
			'empty on later calls'         => array( fn( int $call, string $join ): string => 1 === $call ? $join . self::derived_meta_join() : '', array( true, false, false ) ),
			'added on the first call only' => array( fn( int $call, string $join ): string => 1 === $call ? $join . self::derived_meta_join() : $join, array( true, true, true ) ),
		);
	}

	/**
	 * Each lookup makes one meta query call for its query; a lookup that
	 * cannot place its rules returns nothing.
	 *
	 * @dataProvider for_meta_joins_that_change
	 * @param callable(int, string): string $join   Gets the call count and the join, returns the new join.
	 * @param bool[]                        $listed Whether each of three lookups lists its posts.
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugins_meta_join_changes( callable $join, array $listed ): void {
		$posts   = $this->two_published_posts();
		$options = self::meta_query_options( array( 'suppress_filters' => true ) );

		$this->meta_join_by_another_plugin( $join );

		foreach ( $listed as $index => $lists ) {
			$this->assertSame( $lists ? $posts['published'] : array(), $this->ids( $this->find_cleanly( $options, self::$author ) ), 'lookup ' . ( $index + 1 ) );
			$this->assertSame( $index + 1, $this->meta_join_calls, 'meta query calls after lookup ' . ( $index + 1 ) );
		}
	}

	public function for_query_parts_another_plugin_extends(): array {
		return array(
			'meta query, default filters'  => array( 'get_meta_sql', array() ),
			'meta query, suppress_filters' => array( 'get_meta_sql', array( 'suppress_filters' => true ) ),
			'date query, default filters'  => array( 'get_date_sql', array() ),
			'date query, suppress_filters' => array( 'get_date_sql', array( 'suppress_filters' => true ) ),
		);
	}

	/**
	 * @dataProvider for_query_parts_another_plugin_extends
	 */
	public function test_post_lookup_keeps_its_visibility_rules_when_another_plugin_adds_a_top_level_or_to_part_of_its_query( string $hook, array $config ): void {
		global $wpdb;

		$posts   = $this->two_published_posts();
		$or      = " OR {$wpdb->posts}.post_status = 'private'";
		$options = self::meta_query_options( array_merge( array( 'date_query' => array( array( 'after' => '2000-01-01' ) ) ), $config ) );

		add_filter(
			$hook,
			function ( $sql ) use ( $or ) {
				if ( ! $this->in_lookup ) {
					return $sql;
				}

				if ( is_array( $sql ) ) {
					$sql['where'] .= $or;
				} else {
					$sql .= $or;
				}

				return $sql;
			}
		);

		$this->assertSame( $posts['published'], $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( array( $posts['published'][0] ), $this->ids( $this->find_cleanly( $options, self::$author, array( 'ids__in' => array( $posts['published'][0], $posts['others']['private'] ) ) ) ) );
	}

	public function test_post_lookup_returns_nothing_when_another_plugin_adds_a_meta_join_after_the_lookup_records_it(): void {
		$posts   = $this->two_published_posts();
		$options = self::meta_query_options( array( 'suppress_filters' => true ) );
		$late    = function ( $sql ) {
			if ( $this->in_lookup && is_array( $sql ) ) {
				$sql['join'] .= self::derived_meta_join();
			}

			return $sql;
		};

		add_action(
			'pre_get_posts',
			function () use ( $late ): void {
				remove_filter( 'get_meta_sql', $late, PHP_INT_MAX );
				add_filter( 'get_meta_sql', $late, PHP_INT_MAX );
			}
		);

		$this->assertNotEmpty( $posts['published'] );
		$this->assertSame( array(), $this->ids( $this->find_cleanly( $options, self::$author ) ) );
	}

	/**
	 * WordPress joins each attachment's parent to check its status when a
	 * custom taxonomy query selects attachments.
	 */
	public function test_attachment_lookup_keeps_its_visibility_rules_with_a_meta_query_and_the_parent_join(): void {
		register_taxonomy( 'tp_group', 'attachment' );

		$group    = self::factory()->term->create( array( 'taxonomy' => 'tp_group' ) );
		$draft    = $this->post( self::$other, 'draft' );
		$attach   = function ( int $parent_id, string $file ) use ( $group ): int {
			$id = self::factory()->attachment->create_object(
				array(
					'file'           => $file,
					'post_parent'    => $parent_id,
					'post_author'    => self::$other,
					'post_mime_type' => 'image/jpeg',
				)
			);

			wp_set_object_terms( $id, $group, 'tp_group' );

			return $id;
		};
		$hidden   = $attach( $draft, 'hidden.jpg' );
		$shown    = $attach( 0, 'shown.jpg' );
		$requests = array();
		$options  = array(
			'post_type'        => array( 'attachment' ),
			'post_status'      => 'any',
			'suppress_filters' => true,
			'tax_query'        => array(
				array(
					'taxonomy' => 'tp_group',
					'terms'    => array( $group ),
				),
			),
			'meta_query'       => array(
				array(
					'key'     => 'tp_missing',
					'compare' => 'NOT EXISTS',
				),
			),
		);

		add_filter(
			'posts_pre_query',
			function ( $posts, WP_Query $query ) use ( &$requests ) {
				if ( $this->in_lookup ) {
					$requests[] = (string) $query->request;
				}

				return $posts;
			},
			10,
			2
		);
		$this->meta_join_by_another_plugin( fn( int $call, string $join ): string => $join . self::derived_meta_join() );

		$this->assertSame( array( $shown ), $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( $this->sorted( array( $shown, $hidden ) ), $this->ids( $this->find_cleanly( $options, self::$editor ) ) );
		$this->assertCount( 2, $requests );
		$this->assertStringContainsString( self::derived_meta_join() . ' LEFT JOIN ' . $GLOBALS['wpdb']->posts . ' AS p2 ON (', $requests[0], 'the meta join comes right before the post-status parent join' );
	}

	public function for_plain_queries(): array {
		return array(
			'meta query' => array(
				array(
					'meta_query' => array(
						array(
							'key'     => 'tp_missing',
							'compare' => 'NOT EXISTS',
						),
					),
				),
			),
			'tax query'  => array(
				array(
					'tax_query' => array(
						array(
							'taxonomy' => 'category',
							'terms'    => array( (int) get_option( 'default_category' ) ),
						),
					),
				),
			),
		);
	}

	/**
	 * @dataProvider for_plain_queries
	 */
	public function test_post_lookup_keeps_its_results_with_suppressed_filters_and_a_plain_query( array $query ): void {
		$posts   = $this->visibility_fixture();
		$options = array_merge( self::ANY_STATUS, array( 'suppress_filters' => true ), $query );

		$this->assertSame( $posts['author'], $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( $posts['editor'], $this->ids( $this->find_cleanly( $options, self::$editor ) ) );
	}

	public function for_earlier_joins(): array {
		return array(
			'request'          => array( 'posts_pre_query' ),
			'split ID request' => array( 'posts_request_ids' ),
		);
	}

	/**
	 * @dataProvider for_earlier_joins
	 */
	public function test_post_lookup_returns_nothing_with_suppressed_filters_when_an_earlier_callback_joins_a_table( string $hook ): void {
		global $wpdb;

		$posts   = $this->visibility_fixture();
		$options = array_merge( self::ANY_STATUS, array( 'suppress_filters' => true ) );
		$join    = fn( string $sql ): string => str_replace( "FROM {$wpdb->posts} ", "FROM {$wpdb->posts} " . self::derived_table_join() . ' ', $sql );

		if ( 'posts_pre_query' === $hook ) {
			add_filter(
				$hook,
				function ( $found, WP_Query $query ) use ( $join ) {
					if ( $this->in_lookup ) {
						$query->request = $join( (string) $query->request );
					}

					return $found;
				},
				10,
				2
			);
		} else {
			$this->split_by_another_plugin( 'late' );
			add_filter( $hook, fn( string $request ): string => $this->in_lookup ? $join( $request ) : $request );
		}

		$this->assertNotEmpty( $posts['author'] );
		$this->assertSame( array(), $this->ids( $this->find_cleanly( $options, self::$author ) ) );
		$this->assertSame( 'posts_pre_query' === $hook ? 0 : 1, $this->split_id_queries );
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
		$this->assertSame( wp_slash( array_merge( $options, array( 'note' => 'x"y' ) ) ), self::invoke( 'verified_options', $_GET, 'themeplate_type_posts' ) );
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

	/**
	 * An Editor with a distinct value in each column a user search can look at.
	 */
	private function listed_user( string $name, string $display_name ): int {
		return self::factory()->user->create(
			array(
				'role'          => 'editor',
				'user_login'    => $name . '-handle',
				'user_nicename' => $name . '-slug',
				'user_email'    => $name . '-inbox@mail.example',
				'user_url'      => 'https://' . $name . '-home.example',
				'display_name'  => $display_name,
			)
		);
	}

	/**
	 * @return int[]
	 */
	private function search_users( string $term, int $user, array $options = array() ): array {
		$options = array_merge( array( 'role' => array( 'editor' ) ), $options );

		return $this->ids( $this->find( 'user', $options, $user, array( 'search' => $term ) ) );
	}

	public function for_users_who_cannot_list_users(): array {
		return array(
			'author' => array( 'author' ),
			'editor' => array( 'editor' ),
		);
	}

	/**
	 * @dataProvider for_users_who_cannot_list_users
	 */
	public function test_user_search_leaves_out_email_and_website_for_users_who_cannot_list_users( string $role ): void {
		$user    = 'editor' === $role ? self::$editor : self::$author;
		$target  = $this->listed_user( 'alpha', 'Alpha Person' );
		$with_at = $this->listed_user( 'bravo', 'Front @ Desk' );

		$this->assertFalse( user_can( $user, 'list_users' ) );

		foreach ( array( 'Alpha Person', 'alpha-handle', 'alpha-slug', (string) $target ) as $term ) {
			$this->assertContains( $target, $this->search_users( $term, $user ), $term );
		}

		foreach ( array( 'alpha-inbox@', 'alpha-inbox', 'mail.example', 'bravo-inbox@mail.example', 'alpha-home', 'https://alpha-home.example' ) as $term ) {
			$this->assertSame( array(), $this->search_users( $term, $user ), $term );
		}

		$this->assertContains( $with_at, $this->search_users( 'Front @', $user ) );
	}

	public function test_user_search_ignores_search_columns_sent_with_the_request(): void {
		$this->listed_user( 'alpha', 'Alpha Person' );

		$extra = array(
			'search' => 'alpha-inbox@mail.example',
			'_page'  => array(
				'paged'          => 1,
				'search_columns' => array( 'user_email' ),
			),
		);

		$this->assertSame( array(), $this->ids( $this->find( 'user', array( 'role' => array( 'editor' ) ), self::$author, $extra ) ) );
	}

	public function test_user_search_uses_the_columns_the_field_configures(): void {
		$target = $this->listed_user( 'alpha', 'Alpha Person' );

		$this->assertSame( array( $target ), $this->search_users( 'alpha-inbox@mail.example', self::$author, array( 'search_columns' => array( 'user_email' ) ) ) );
		$this->assertSame( array(), $this->search_users( 'alpha-handle', self::$author, array( 'search_columns' => array( 'display_name' ) ) ) );
	}

	public function for_search_columns_naming_no_column(): array {
		return array(
			'unknown names' => array( array( 'tp_first', 'tp_second' ) ),
			'null'          => array( null ),
			'empty string'  => array( '' ),
		);
	}

	public function for_search_columns_naming_no_column_or_an_unknown_string(): array {
		return array_merge( $this->for_search_columns_naming_no_column(), array( 'unknown string' => array( 'tp_first' ) ) );
	}

	/**
	 * @dataProvider for_search_columns_naming_no_column_or_an_unknown_string
	 * @param mixed $columns
	 */
	public function test_search_columns_naming_no_column_count_as_not_configured( $columns ): void {
		$target  = $this->listed_user( 'alpha', 'Alpha Person' );
		$options = array( 'search_columns' => $columns );

		$this->assertSame( array(), $this->search_users( 'alpha-inbox@mail.example', self::$author, $options ) );
		$this->assertSame( array( $target ), $this->search_users( 'Alpha Person', self::$author, $options ) );
	}

	/**
	 * @dataProvider for_search_columns_naming_no_column
	 * @param mixed $columns
	 */
	public function test_search_columns_naming_no_column_keep_the_full_search_for_users_who_can_list_users( $columns ): void {
		$target = $this->listed_user( 'alpha', 'Alpha Person' );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assertTrue( user_can( $admin, 'list_users' ) );
		$this->assertSame( array( $target ), $this->search_users( 'alpha-inbox@mail.example', $admin, array( 'search_columns' => $columns ) ) );
	}

	public function test_user_search_keeps_email_and_website_for_users_who_can_list_users(): void {
		$target = $this->listed_user( 'alpha', 'Alpha Person' );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assertTrue( user_can( $admin, 'list_users' ) );

		foreach ( array( 'alpha-inbox@', 'alpha-inbox', 'alpha-home' ) as $term ) {
			$this->assertSame( array( $target ), $this->search_users( $term, $admin ), $term );
		}
	}

	public function test_saved_users_load_for_users_who_cannot_list_users(): void {
		$alpha = $this->listed_user( 'alpha', 'Alpha Person' );
		$bravo = $this->listed_user( 'bravo', 'Bravo Person' );

		$this->listed_user( 'charlie', 'Charlie Person' );

		$found = $this->find( 'user', array( 'role' => array( 'editor' ) ), self::$author, array( 'ids__in' => array( $alpha, $bravo ) ) );

		$this->assertSame( $this->sorted( array( $alpha, $bravo ) ), $this->ids( $found ) );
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
		$this->assertSame( wp_slash( $legacy['options'] ), self::invoke( 'verified_options', $_GET, 'themeplate_type_' . $type . 's' ) );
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
