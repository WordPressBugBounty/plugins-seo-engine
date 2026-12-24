<?php

/**
 * What was changed in the title and description Google shows, page by page: to put an old one back, and to
 * see what a change brought. It listens to the meta itself, so the panel, the editor and the agents all count.
 */
class Meow_MWSEO_Modules_Changes
{
	const META = '_mwseo_change';
	const KEPT = 10; // For each page.

	private $core = null;
	private $fields = [];
	private $by = 'user';

	public function __construct( $core )
	{
		$this->core = $core;
		$this->fields = [ $core->meta_key_seo_title => 'title', $core->meta_key_seo_excerpt => 'description' ];
		// The three run before the write: the old text is still there.
		add_action( 'add_post_meta', function( $post_id, $key, $value ) { $this->record( $post_id, $key, $value ); }, 10, 3 );
		add_action( 'update_post_meta', function( $meta_id, $post_id, $key, $value ) { $this->record( $post_id, $key, $value ); }, 10, 4 );
		add_action( 'delete_post_meta', function( $meta_ids, $post_id, $key ) { $this->record( $post_id, $key, '' ); }, 10, 3 );
	}

	// Who writes from now on: 'user', 'ai' or 'agent'. Null writes nothing down (an import changes thousands of pages).
	public function set_author( $by )
	{
		$this->by = $by;
	}

	private function record( $post_id, $key, $value )
	{
		if ( !isset( $this->fields[ $key ] ) || $this->by === null || defined( 'WP_IMPORTING' ) ) {
			return;
		}
		// Google has not seen the others yet.
		if ( get_post_status( $post_id ) !== 'publish' ) {
			return;
		}
		$from = (string) get_post_meta( $post_id, $key, true );
		$to = is_string( $value ) ? $value : '';
		if ( $from === $to ) {
			return;
		}
		$change = [ 'at' => time(), 'field' => $this->fields[ $key ], 'from' => $from, 'to' => $to, 'by' => $this->by ];
		add_post_meta( $post_id, self::META, wp_slash( $change ) );

		global $wpdb;
		$old = $wpdb->get_col( $wpdb->prepare(
			"SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT %d, 100",
			$post_id, self::META, self::KEPT
		) );
		foreach ( $old as $meta_id ) {
			delete_metadata_by_mid( 'post', (int) $meta_id );
		}
	}

	/**
	 * The last changes, newest first, of one page or of all of them.
	 * A title and a description saved together are one change.
	 */
	public function get( $post_id = 0, $limit = 50 )
	{
		global $wpdb;
		$where = $post_id ? $wpdb->prepare( 'AND m.post_id = %d', $post_id ) : '';
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT m.meta_id, m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = %s AND p.post_status = 'publish' $where ORDER BY m.meta_id DESC LIMIT %d", self::META, $limit * 2
		) );

		$changes = [];
		foreach ( $rows as $row ) {
			$change = maybe_unserialize( $row->meta_value );
			if ( !is_array( $change ) || empty( $change['field'] ) ) {
				continue;
			}
			$id = (int) $row->post_id;
			$last = count( $changes ) - 1;
			if ( $last < 0 || $changes[ $last ]['post_id'] !== $id || $changes[ $last ]['by'] !== $change['by'] || abs( $changes[ $last ]['at'] - $change['at'] ) > 5
				|| isset( $changes[ $last ]['texts'][ $change['field'] ] ) ) {
				if ( count( $changes ) >= $limit ) {
					break;
				}
				$changes[] = [ 'id' => (int) $row->meta_id, 'post_id' => $id, 'at' => (int) $change['at'], 'day' => wp_date( 'Y-m-d', $change['at'] ), 'by' => $change['by'], 'texts' => [] ];
				$last++;
			}
			$changes[ $last ]['texts'][ $change['field'] ] = [ 'from' => (string) $change['from'], 'to' => (string) $change['to'] ];
		}

		foreach ( $changes as &$change ) {
			$change['title'] = html_entity_decode( get_the_title( $change['post_id'] ), ENT_QUOTES );
			$change['url'] = get_permalink( $change['post_id'] );
			// Can this one still be put back? Not once another text took its place.
			$change['is_now'] = true;
			foreach ( $change['texts'] as $field => $text ) {
				$key = array_search( $field, $this->fields, true );
				if ( (string) get_post_meta( $change['post_id'], $key, true ) !== $text['to'] ) {
					$change['is_now'] = false;
				}
			}
		}
		return $changes;
	}
}
