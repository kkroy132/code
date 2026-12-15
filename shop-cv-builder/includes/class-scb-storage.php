<?php
/**
 * Saved CVs: a private custom post type (no front-end, no REST) with the CV
 * JSON and order details (price, paid, notes) kept in post meta.
 */

defined( 'ABSPATH' ) || exit;

class SCB_Storage {

	const POST_TYPE = 'scb_cv';

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array( 'name' => 'CVs', 'singular_name' => 'CV' ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'supports'            => array( 'title' ),
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'post',
			)
		);
	}

	/** @return array|null */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$json = get_post_meta( $post->ID, '_scb_data', true );
		$data = SCB_Data::sanitize( json_decode( (string) $json, true ) );
		return array(
			'id'       => $post->ID,
			'data'     => $data,
			'price'    => (float) get_post_meta( $post->ID, '_scb_price', true ),
			'paid'     => (bool) get_post_meta( $post->ID, '_scb_paid', true ),
			'paid_at'  => (int) get_post_meta( $post->ID, '_scb_paid_at', true ),
			'notes'    => (string) get_post_meta( $post->ID, '_scb_notes', true ),
			'modified' => $post->post_modified,
			'created'  => $post->post_date,
		);
	}

	/**
	 * Create (id = 0) or update a CV.
	 *
	 * @return int|WP_Error Post ID.
	 */
	public static function save( $id, array $data, $price, $paid, $notes ) {
		$args = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => SCB_Data::display_name( $data ),
		);
		if ( $id ) {
			if ( ! self::get( $id ) ) {
				return new WP_Error( 'scb_missing', 'This CV no longer exists.' );
			}
			$args['ID'] = (int) $id;
			$id         = wp_update_post( wp_slash( $args ), true );
		} else {
			$id = wp_insert_post( wp_slash( $args ), true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_scb_data', wp_slash( wp_json_encode( $data ) ) );
		update_post_meta( $id, '_scb_price', max( 0, round( (float) $price, 2 ) ) );
		update_post_meta( $id, '_scb_notes', sanitize_textarea_field( $notes ) );
		self::set_paid( $id, $paid );
		return (int) $id;
	}

	public static function set_paid( $id, $paid ) {
		$was = (bool) get_post_meta( $id, '_scb_paid', true );
		update_post_meta( $id, '_scb_paid', $paid ? 1 : 0 );
		if ( $paid && ! $was ) {
			update_post_meta( $id, '_scb_paid_at', time() );
		} elseif ( ! $paid ) {
			delete_post_meta( $id, '_scb_paid_at' );
		}
	}

	public static function delete( $id ) {
		$cv = self::get( $id );
		if ( ! $cv ) {
			return false;
		}
		wp_delete_post( $cv['id'], true );
		self::purge_orphan_photos();
		return true;
	}

	public static function duplicate( $id ) {
		$cv = self::get( $id );
		if ( ! $cv ) {
			return 0;
		}
		$data = $cv['data'];
		if ( '' !== $data['personal']['photo'] ) {
			$data['personal']['photo'] = SCB_Photo::copy( $data['personal']['photo'] );
		}
		$data['personal']['full_name'] = trim( $data['personal']['full_name'] . ' (copy)' );
		$new                           = self::save( 0, $data, $cv['price'], false, $cv['notes'] );
		return is_wp_error( $new ) ? 0 : $new;
	}

	/**
	 * @return array { ids: int[], total: int, pages: int }
	 */
	public static function query( $search = '', $paged = 1, $per_page = 20 ) {
		$q = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => max( 1, (int) $paged ),
				's'              => $search,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		return array(
			'ids'   => array_map( 'intval', $q->posts ),
			'total' => (int) $q->found_posts,
			'pages' => (int) $q->max_num_pages,
		);
	}

	/** Money summary for the dashboard cards. */
	public static function totals() {
		$ids   = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$out   = array( 'count' => count( $ids ), 'month' => 0.0, 'today' => 0.0, 'unpaid' => 0.0, 'unpaid_count' => 0 );
		$month = strtotime( gmdate( 'Y-m-01 00:00:00', current_time( 'timestamp', true ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$day   = strtotime( gmdate( 'Y-m-d 00:00:00', current_time( 'timestamp', true ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		foreach ( $ids as $id ) {
			$price = (float) get_post_meta( $id, '_scb_price', true );
			if ( get_post_meta( $id, '_scb_paid', true ) ) {
				$at = (int) get_post_meta( $id, '_scb_paid_at', true );
				if ( $at >= $month ) {
					$out['month'] += $price;
				}
				if ( $at >= $day ) {
					$out['today'] += $price;
				}
			} elseif ( $price > 0 ) {
				$out['unpaid']      += $price;
				$out['unpaid_count']++;
			}
		}
		return $out;
	}

	/** Remove photo files that no saved CV refers to (and that are older than an hour). */
	public static function purge_orphan_photos() {
		$used = array();
		$ids  = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$d = json_decode( (string) get_post_meta( $id, '_scb_data', true ), true );
			if ( ! empty( $d['personal']['photo'] ) ) {
				$used[ basename( $d['personal']['photo'] ) ] = true;
			}
		}
		foreach ( (array) glob( SCB_Plugin::private_dir( 'photos' ) . '/*.jpg' ) as $f ) {
			if ( ! isset( $used[ basename( $f ) ] ) && filemtime( $f ) < time() - HOUR_IN_SECONDS ) {
				wp_delete_file( $f );
			}
		}
	}
}
