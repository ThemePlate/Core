<?php

/**
 * Setup a field type
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Core\Field;

use ThemePlate\Core\Field;
use ThemePlate\Core\Helper\AssetsHelper;
use ThemePlate\Core\Helper\MainHelper;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_Term;
use WP_Term_Query;
use WP_User;
use WP_User_Query;

class TypeField extends Field {

	public const MULTIPLE_ABLE = true;

	public const ACTION_PREFIX = 'themeplate_type_';


	private const KIND_MAP = array(
		'user' => array(
			'type_key' => 'role',
			'defaults' => array( 'role' => null ),
		),
		'term' => array(
			'type_key' => 'taxonomy',
			'defaults' => array( 'taxonomy' => null ),
		),
	);


	protected static function get_correct_type( string $type ): string {

		$type = strtolower( $type );

		if ( ! in_array( $type, array( 'post', 'user', 'term' ), true ) ) {
			$type = 'post';
		}

		return $type . 's';
	}


	protected static function get_action_name( string $type ): string {

		return self::ACTION_PREFIX . self::get_correct_type( $type );

	}


	protected static function get_callback( string $type ): callable {

		$type = self::get_correct_type( $type );

		switch ( $type ) {
			case 'users':
				return array( self::class, 'get_users' );
			case 'terms':
				return array( self::class, 'get_terms' );
			case 'posts':
			default:
				return array( self::class, 'get_posts' );
		}

	}


	protected function initialize(): void {

		$hook_name = 'wp_ajax_' . static::get_action_name( $this->get_config( 'type' ) );

		add_action( $hook_name, static::get_callback( $this->get_config( 'type' ) ) );

	}


	protected static function maybe_invalid( string $action ): void {

		check_ajax_referer( AssetsHelper::LOADER_ACTION );

		$hook_name = self::ACTION_PREFIX . 'field_capability_' . $action;

		if ( ! current_user_can( apply_filters( $hook_name, 'publish_posts' ) ) ) {
			wp_die();
		}

	}


	private static function sign( string $action, string $options ): string {

		$message = implode( '|', array( $action, get_current_user_id(), get_current_blog_id(), $options ) );

		return hash_hmac( 'sha256', $message, wp_salt( 'nonce' ) );

	}


	public function render( $value ): void {

		$config_options = $this->get_options();
		$type           = $this->get_config( 'type' );
		$kind           = self::KIND_MAP[ $type ] ?? array(
			'type_key' => 'post_type',
			'defaults' => array( 'post_type' => array( $type ) ),
		);
		$type_key       = $kind['type_key'];

		if ( ! empty( $config_options ) && MainHelper::is_sequential( $config_options ) ) {
			$config_options = array( $type_key => $config_options );
		}

		$args = MainHelper::fool_proof( $kind['defaults'], $config_options );

		if ( empty( $args[ $type_key ] ) ) {
			unset( $args[ $type_key ] );
		}

		echo '<select disabled><option>Loading values...</option></select>';
		echo '<select class="themeplate-select2 select2-hidden-accessible"
				name="' . esc_attr( $this->get_config( 'name' ) ) . ( $this->get_config( 'multiple' ) ? '[]' : '' ) . '"
				id="' . esc_attr( $this->get_config( 'id' ) ) . '"' .
				( $this->get_config( 'multiple' ) ? ' multiple="multiple"' : '' ) .
				( $this->get_config( 'none' ) ? ' data-none="true"' : '' ) .
				$this->required_attr() . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				'>';

		$value = array_filter( (array) $value );

		foreach ( $value as $item ) {
			echo '<option value="' . esc_attr( $item ) . '" selected="selected">' . esc_html( $item ) . '</option>';
		}

		$action  = static::get_action_name( $type );
		$options = (string) wp_json_encode( $args, JSON_NUMERIC_CHECK );

		echo '</select>';
		echo '<div class="select2-options"
				data-action="' . esc_attr( $action ) . '"
				data-options="' . htmlspecialchars( $options, ENT_QUOTES, 'UTF-8' ) . '"' . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Double-encodes and skips the attribute_escape filter, so the signed JSON survives the round trip.
				'
				data-signature="' . esc_attr( self::sign( $action, $options ) ) . '"
				data-value="' . esc_attr( (string) wp_json_encode( array() === $value ? '' : $value, JSON_NUMERIC_CHECK ) ) . '"
				></div>';

	}


	private static int $count = 10;

	/**
	 * @var array<string, array<string, string>>
	 */
	private static array $prefixes = array(
		'post' => array(),
		'user' => array(),
		'term' => array(),
	);


	// phpcs:disable WordPress.Security.NonceVerification
	public static function get_posts(): void {

		self::maybe_invalid( __FUNCTION__ );

		$options   = self::verified_options( 'post' );
		$ids       = self::requested_ids();
		$page      = self::requested_page();
		$paged     = $page['paged'] ?? 0;
		$return    = array(
			'results'    => array(),
			'pagination' => array(
				'more' => false,
			),
		);
		$defaults  = array(
			'post_status'    => 'publish',
			's'              => self::request_search() ?? '',
			'posts_per_page' => null === $ids ? self::$count : -1,
		);
		$post_type = $options['post_type'] ?? array();
		$is_multi  = is_array( $post_type ) && 1 < count( $post_type );

		if ( $is_multi ) {
			$defaults['orderby'] = array(
				'post_type' => 'ASC',
			);
		}

		$query        = new WP_Query();
		$restrict     = static function ( $posts, WP_Query $current ) use ( $query, $ids ) {
			if ( $current !== $query ) {
				return $posts;
			}

			return self::restrict_posts_request( $posts, $current, $ids );
		};
		$unsplit      = static function ( $split, WP_Query $current ) use ( $query ) {
			return $current === $query ? false : $split;
		};
		$restrict_ids = static function ( $request, WP_Query $current ) use ( $query, $ids ) {
			global $wpdb;

			if ( $current !== $query ) {
				return $request;
			}

			// Match no rows when the restriction cannot be placed.
			return self::restricted_request( (string) $request, $ids ) ?? "SELECT {$wpdb->posts}.ID FROM {$wpdb->posts} WHERE 1=0";
		};

		// A split rebuilds the ID query without the restricted request, so the
		// lookup keeps its query whole, and restricts the ID query if a later
		// callback splits it anyway. Both filters run even with `suppress_filters`.
		add_filter( 'posts_pre_query', $restrict, PHP_INT_MAX, 2 );
		add_filter( 'split_the_query', $unsplit, PHP_INT_MAX, 2 );
		add_filter( 'posts_request_ids', $restrict_ids, PHP_INT_MAX, 2 );
		$query->query( array_merge( $defaults, $options, $page ) );
		remove_filter( 'posts_pre_query', $restrict, PHP_INT_MAX );
		remove_filter( 'split_the_query', $unsplit, PHP_INT_MAX );
		remove_filter( 'posts_request_ids', $restrict_ids, PHP_INT_MAX );

		if ( $paged < $query->max_num_pages ) {
			$return['pagination']['more'] = true;
		}

		foreach ( (array) $query->posts as $post ) {
			/** @var WP_Post $post */
			$return['results'][] = array(
				'id'   => $post->ID,
				'text' => self::get_post_text( $post, $is_multi ),
			);
		}

		echo wp_json_encode( $return );

		wp_die();

	}


	private static function get_post_text( WP_Post $post, bool $is_multi ): string {

		if ( ! $is_multi ) {
			return $post->post_title;
		}

		$type = $post->post_type;

		if ( ! array_key_exists( $type, self::$prefixes['post'] ) ) {
			$object = get_post_type_object( $type );

			if ( null === $object ) {
				return $post->post_title;
			}

			self::$prefixes['post'][ $type ] = $object->labels->singular_name;
		}

		return self::$prefixes['post'][ $type ] . ' | ' . $post->post_title;

	}


	public static function get_users(): void {

		self::maybe_invalid( __FUNCTION__ );

		$options  = self::verified_options( 'user' );
		$ids      = self::requested_ids();
		$page     = self::requested_page();
		$paged    = $page['paged'] ?? 0;
		$search   = self::request_search();
		$return   = array(
			'results'    => array(),
			'pagination' => array(
				'more' => false,
			),
		);
		$defaults = array(
			'search' => null !== $search ? '*' . $search . '*' : '',
			'number' => null === $ids ? self::$count : -1,
		);
		$roles    = $options['role'] ?? array();
		$is_multi = empty( $roles ) ? true : is_array( $roles ) && 1 < count( $roles );
		$query    = new WP_User_Query();
		$narrow   = static function ( WP_User_Query $current ) use ( $query, $ids ): void {
			global $wpdb;

			if ( $current === $query ) {
				$current->query_where .= " AND {$wpdb->users}.ID IN (" . implode( ',', (array) $ids ) . ')';
			}
		};

		if ( null !== $ids ) {
			add_action( 'pre_user_query', $narrow, PHP_INT_MAX );
		}

		$query->prepare_query( array_merge( $defaults, $options, $page ) );
		remove_action( 'pre_user_query', $narrow, PHP_INT_MAX );
		$query->query();

		if ( $paged < ceil( $query->get_total() / self::$count ) ) {
			$return['pagination']['more'] = true;
		}

		foreach ( $query->get_results() as $user ) {
			/** @var WP_User $user */
			$return['results'][] = array(
				'id'   => $user->ID,
				'text' => self::get_user_text( $user, $roles, $is_multi ),
			);
		}

		echo wp_json_encode( $return );

		wp_die();

	}


	/**
	 * @param string[] $roles
	 */
	private static function get_user_text( WP_User $user, array $roles, bool $is_multi ): string {

		if ( ! $is_multi ) {
			return $user->display_name;
		}

		if ( empty( self::$prefixes['user'] ) ) {
			self::$prefixes['user'] = wp_roles()->get_names();
		}

		if ( array() === $roles ) {
			$roles = $user->roles;
		}

		foreach ( $roles as $role ) {
			if ( array_key_exists( $role, self::$prefixes['user'] ) ) {
				return self::$prefixes['user'][ $role ] . ' | ' . $user->display_name;
			}
		}

		return $user->display_name;

	}


	public static function get_terms(): void {

		self::maybe_invalid( __FUNCTION__ );

		$options  = self::verified_options( 'term' );
		$ids      = self::requested_ids();
		$paged    = self::requested_page()['paged'] ?? 0;
		$return   = array(
			'results'    => array(),
			'pagination' => array(
				'more' => false,
			),
		);
		$defaults = array(
			'search' => self::request_search() ?? '',
			'number' => null === $ids ? self::$count : 0,
			'offset' => ( $paged > 0 ) ? self::$count * ( $paged - 1 ) : 0,
		);
		$total    = wp_count_terms( $options );
		$taxonomy = $options['taxonomy'] ?? array();
		$is_multi = empty( $taxonomy ) ? true : is_array( $taxonomy ) && 1 < count( $taxonomy );
		$marker   = self::ACTION_PREFIX . 'ids__in';
		$narrow   = static function ( array $clauses, $taxonomies, array $args ) use ( $marker, $ids ): array {
			if ( ( $args[ $marker ] ?? null ) === $ids ) {
				$clauses['where'] .= ( '' === $clauses['where'] ? '' : ' AND ' ) . 't.term_id IN (' . implode( ',', (array) $ids ) . ')';
			}

			return $clauses;
		};

		if ( null !== $ids ) {
			$options[ $marker ] = $ids;

			add_filter( 'terms_clauses', $narrow, PHP_INT_MAX, 3 );
		}

		$terms = ( new WP_Term_Query() )->query( array_merge( $defaults, $options ) );

		remove_filter( 'terms_clauses', $narrow, PHP_INT_MAX );

		if ( ! $total instanceof WP_Error && $paged < ceil( (int) $total / self::$count ) ) {
			$return['pagination']['more'] = true;
		}

		foreach ( (array) $terms as $term ) {
			/** @var WP_Term $term */
			$return['results'][] = array(
				'id'   => $term->term_id,
				'text' => self::get_term_text( $term, $is_multi ),
			);
		}

		echo wp_json_encode( $return );

		wp_die();

	}


	private static function get_term_text( WP_Term $term, bool $is_multi ): string {

		if ( ! $is_multi ) {
			return $term->name;
		}

		$tax = $term->taxonomy;

		if ( ! array_key_exists( $tax, self::$prefixes['term'] ) ) {
			$object = get_taxonomy( $tax );

			if ( false === $object ) {
				return $term->name;
			}

			self::$prefixes['term'][ $tax ] = $object->labels->singular_name;
		}

		return self::$prefixes['term'][ $tax ] . ' | ' . $term->name;

	}


	/**
	 * Verifies the options against the signature printed with them, then
	 * rebuilds the arguments the legacy request delivered.
	 *
	 * @return array<mixed>
	 */
	private static function verified_options( string $type ): array {

		$options   = $_GET['options'] ?? null;
		$signature = $_GET['signature'] ?? null;

		if ( ! is_string( $options ) || ! is_string( $signature ) ) {
			wp_die( -1, 403 );
		}

		$options = wp_unslash( $options );

		if ( ! hash_equals( self::sign( static::get_action_name( $type ), $options ), wp_unslash( $signature ) ) ) {
			wp_die( -1, 403 );
		}

		$args = self::legacy_value( json_decode( $options ) );

		return is_array( $args ) ? wp_slash( $args ) : array();

	}


	/**
	 * Converts decoded options the way the legacy request did: the browser
	 * decoded the attribute, jQuery's `$.param()` serialized the parsed JSON,
	 * and PHP parsed the query string.
	 *
	 * @param mixed $value
	 * @return array<mixed>|string
	 */
	private static function legacy_value( $value ) {

		if ( is_object( $value ) ) {
			$result = array();

			foreach ( self::js_key_order( get_object_vars( $value ) ) as $key => $item ) {
				$item = self::legacy_value( $item );

				if ( array() !== $item ) {
					$result[ self::legacy_string( (string) $key ) ] = $item;
				}
			}

			return $result;
		}

		if ( is_array( $value ) ) {
			$result = array();

			foreach ( $value as $index => $item ) {
				$item = self::legacy_value( $item );

				// `$.param()` gives nested items their index and appends scalars with `[]`.
				if ( ! is_array( $item ) ) {
					$result[] = $item;
				} elseif ( array() !== $item ) {
					$result[ $index ] = $item;
				}
			}

			return $result;
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return self::js_number( (float) $value );
		}

		return self::legacy_string( (string) $value );

	}


	/**
	 * JavaScript enumerates array-index keys first, in ascending order.
	 *
	 * @param array<mixed> $values
	 * @return array<mixed>
	 */
	private static function js_key_order( array $values ): array {

		$indexes = array();
		$others  = array();

		foreach ( $values as $key => $value ) {
			if ( is_int( $key ) && 0 <= $key && $key < 4294967295 ) {
				$indexes[ $key ] = $value;
			} else {
				$others[ $key ] = $value;
			}
		}

		ksort( $indexes );

		return $indexes + $others;

	}


	/**
	 * Formats a number as JavaScript's `String()` does.
	 */
	private static function js_number( float $number ): string {

		if ( 0.0 === $number ) {
			return '0';
		}

		$scientific = sprintf( '%.16e', $number );

		for ( $precision = 0; $precision < 16; $precision++ ) {
			$shorter = sprintf( '%.' . $precision . 'e', $number );

			if ( (float) $shorter === $number ) {
				$scientific = $shorter;
				break;
			}
		}

		list( $mantissa, $exponent ) = explode( 'e', $scientific );

		$sign   = $number < 0 ? '-' : '';
		$digits = rtrim( str_replace( array( '-', '.' ), '', $mantissa ), '0' );
		$length = strlen( $digits );
		$point  = (int) $exponent + 1;

		if ( $length <= $point && $point <= 21 ) {
			return $sign . $digits . str_repeat( '0', $point - $length );
		}

		if ( 0 < $point && $point <= 21 ) {
			return $sign . substr( $digits, 0, $point ) . '.' . substr( $digits, $point );
		}

		if ( -6 < $point && $point <= 0 ) {
			return $sign . '0.' . str_repeat( '0', -$point ) . $digits;
		}

		$mantissa = 1 === $length ? $digits : $digits[0] . '.' . substr( $digits, 1 );

		return $sign . $mantissa . 'e' . ( $point > 0 ? '+' : '-' ) . abs( $point - 1 );

	}


	/**
	 * Decodes character references as the browser did after `esc_attr()`.
	 */
	private static function legacy_string( string $value ): string {

		return html_entity_decode( wp_kses_normalize_entities( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	}


	private static function request_search(): ?string {

		if ( ! isset( $_GET['search'] ) ) {
			return null;
		}

		return is_scalar( $_GET['search'] ) ? (string) $_GET['search'] : '';

	}


	/**
	 * Ends the lookup with no results when `ids__in` is sent but holds no
	 * valid ID, so a saved-value load never falls back to a plain listing.
	 *
	 * @return non-empty-array<int>|null Null when the request sends no `ids__in`.
	 */
	private static function requested_ids(): ?array {

		if ( ! isset( $_GET['ids__in'] ) ) {
			return null;
		}

		$ids = $_GET['ids__in'];
		$ids = array_map( 'intval', array_filter( is_array( $ids ) ? $ids : array( $ids ), 'is_scalar' ) );
		$ids = array_values( array_unique( array_filter( $ids, fn( int $id ): bool => 0 < $id ) ) );

		if ( array() === $ids ) {
			echo wp_json_encode(
				array(
					'results'    => array(),
					'pagination' => array(
						'more' => false,
					),
				)
			);

			wp_die();
		}

		return $ids;

	}


	/**
	 * @return array{paged?: int}
	 */
	private static function requested_page(): array {

		$paged = $_GET['_page']['paged'] ?? 0;
		$paged = is_scalar( $paged ) ? (int) $paged : 0;

		return 0 < $paged ? array( 'paged' => $paged ) : array();

	}


	/**
	 * Adds the visibility clause, and the requested IDs, to the lookup's own
	 * SQL. `posts_pre_query` runs even when the field sets `suppress_filters`.
	 *
	 * @param mixed      $posts
	 * @param int[]|null $ids
	 * @return array{}|null
	 */
	private static function restrict_posts_request( $posts, WP_Query $query, ?array $ids ): ?array {

		$request = null === $posts ? self::restricted_request( (string) $query->request, $ids ) : null;

		// Another callback answered the query, or rewrote it beyond recognition.
		if ( null === $request ) {
			$query->found_posts   = 0;
			$query->max_num_pages = 0;

			return array();
		}

		$query->request = $request;

		return null;

	}


	/**
	 * Places the visibility clause, and the requested IDs, at the request's
	 * first `WHERE 1=1`.
	 *
	 * @param int[]|null $ids
	 * @return string|null Null when the request has no `WHERE 1=1`.
	 */
	private static function restricted_request( string $request, ?array $ids ): ?string {

		global $wpdb;

		$anchor   = 'WHERE 1=1';
		$position = strpos( $request, $anchor );

		if ( false === $position ) {
			return null;
		}

		$where = $anchor . ' AND ' . self::post_visibility_sql();

		if ( null !== $ids ) {
			$where .= " AND {$wpdb->posts}.ID IN (" . implode( ',', $ids ) . ')';
		}

		return substr_replace( $request, $where, $position, strlen( $anchor ) );

	}


	/**
	 * Another user's private post needs its type's `read_private_posts`; any
	 * other non-public status needs `edit_others_posts`. Attachments count by
	 * the status `get_post_status()` resolves for them.
	 */
	private static function post_visibility_sql(): string {

		global $wpdb;

		$posts    = $wpdb->posts;
		$status   = self::effective_status_sql();
		$public   = get_post_stati( array( 'public' => true ) );
		$known    = array();
		$readable = array();
		$editable = array();

		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			$known[] = $type->name;

			if ( current_user_can( $type->cap->read_private_posts ) ) {
				$readable[] = $type->name;
			}

			if ( current_user_can( $type->cap->edit_others_posts ) ) {
				$editable[] = $type->name;
			}
		}

		$allowed = array( "{$posts}.post_author = " . get_current_user_id() );

		if ( array() !== $public ) {
			$allowed[] = "{$status} IN (" . self::sql_list( $public ) . ')';
		}

		if ( array() !== $readable ) {
			$allowed[] = "({$posts}.post_type IN (" . self::sql_list( $readable ) . ") AND {$status} = 'private')";
		}

		if ( array() !== $editable ) {
			$allowed[] = "({$posts}.post_type IN (" . self::sql_list( $editable ) . ") AND {$status} NOT IN (" . self::sql_list( array_merge( $public, array( 'private' ) ) ) . '))';
		}

		return "({$posts}.post_type IN (" . self::sql_list( $known ) . ') AND (' . implode( ' OR ', $allowed ) . '))';

	}


	/**
	 * Mirrors `get_post_status()`: an inherit attachment takes its parent's
	 * status, or the parent's status before trashing, and counts as published
	 * without a parent.
	 */
	private static function effective_status_sql(): string {

		global $wpdb;

		$posts = $wpdb->posts;
		$meta  = $wpdb->postmeta;

		$trashed = "(SELECT tp_meta.meta_value FROM {$meta} AS tp_meta WHERE tp_meta.post_id = tp_parent.ID AND tp_meta.meta_key = '_wp_trash_meta_status' ORDER BY tp_meta.meta_id LIMIT 1)";
		$parent  = "(SELECT CASE WHEN tp_parent.post_status = 'trash' THEN COALESCE(NULLIF(NULLIF({$trashed}, ''), '0'), 'publish') ELSE tp_parent.post_status END FROM {$posts} AS tp_parent WHERE tp_parent.ID = {$posts}.post_parent AND tp_parent.ID <> {$posts}.ID)";

		return "(CASE WHEN {$posts}.post_type = 'attachment' AND {$posts}.post_status = 'inherit' THEN COALESCE({$parent}, 'publish')"
			. " WHEN {$posts}.post_type = 'attachment' AND {$posts}.post_status NOT IN ('private', 'trash', 'auto-draft') THEN 'publish'"
			. " ELSE {$posts}.post_status END)";

	}


	/**
	 * @param string[] $values
	 */
	private static function sql_list( array $values ): string {

		global $wpdb;

		return (string) $wpdb->prepare( implode( ', ', array_fill( 0, count( $values ), '%s' ) ), $values );

	}

}
