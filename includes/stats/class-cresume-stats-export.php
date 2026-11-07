<?php
/**
 * Stats module: CSV export.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams the collected data as CSV: comma separated, UTF-8 with BOM, ISO
 * dates, dots for decimals and English headers, like the other exports of the
 * AyudaWP plugins (eu-withdrawal-compliance/trunk/includes/admin/export.php).
 *
 * Text cells are neutralized against spreadsheet formulas: keywords, names of
 * other people's plugins and review titles are text written by others.
 */
class Cresume_Stats_Export {

	/**
	 * admin-post action and nonce action.
	 *
	 * @var string
	 */
	const ACTION = 'cresume_stats_export';

	/**
	 * Datasets available.
	 *
	 * @var string[]
	 */
	const DATASETS = array( 'daily', 'searches', 'tags', 'tops', 'versions', 'competitors', 'duels' );

	/**
	 * Periods accepted, in days (0 = the whole history).
	 *
	 * @var int[]
	 */
	const PERIODS = array( 0, 7, 30, 90, 364, 729 );

	/**
	 * Register the handler.
	 */
	public function init() {
		// Literal hook name, so a grep of the source finds every handler.
		add_action( 'admin_post_cresume_stats_export', array( $this, 'handle' ) );
	}

	/**
	 * Download link for a dataset (nonce included).
	 *
	 * @param string $dataset Dataset key.
	 * @param array  $args    Optional filters: type ('plugin'|'theme'), item (id), days.
	 * @return string
	 */
	public static function url( $dataset = 'daily', array $args = array() ) {
		$query = array_merge(
			array(
				'action'  => self::ACTION,
				'dataset' => $dataset,
			),
			array_intersect_key( $args, array_flip( array( 'type', 'item', 'days' ) ) )
		);

		return wp_nonce_url( add_query_arg( $query, admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * Handle a download request.
	 */
	public function handle() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export these stats.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$dataset = isset( $_GET['dataset'] ) ? sanitize_key( wp_unslash( $_GET['dataset'] ) ) : 'daily';
		$type    = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		$days    = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 0;

		if ( ! in_array( $dataset, self::DATASETS, true ) || ! in_array( $days, self::PERIODS, true ) ) {
			wp_die( esc_html__( 'This export does not exist.', 'contributor-resume' ), '', array( 'response' => 400 ) );
		}

		$types = array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME );

		if ( 'plugin' === $type ) {
			$types = array( Cresume_Stats_Store::TYPE_PLUGIN );
		} elseif ( 'theme' === $type ) {
			$types = array( Cresume_Stats_Store::TYPE_THEME );
		}

		$item = $item_id ? Cresume_Stats_Store::item( $item_id ) : null;

		if ( $item ) {
			$types = array( (int) $item->type );
		}

		$to   = gmdate( 'Y-m-d' );
		$from = $days ? gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) : '2000-01-01';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="contributor-resume-' . $dataset . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is the HTTP response body, not a file on disk.

		// UTF-8 BOM so spreadsheet apps read accented names correctly.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes to the php://output stream opened above.

		switch ( $dataset ) {
			case 'searches':
			case 'tags':
				$this->positions( $out, 'tags' === $dataset ? Cresume_Stats_Store::KIND_TAG : Cresume_Stats_Store::KIND_SEARCH, $types, $item, $from, $to );
				break;

			case 'tops':
				$this->tops( $out, $types, $item, $from, $to );
				break;

			case 'versions':
				$this->versions( $out, $this->items( $types, $item ), $from, $to );
				break;

			case 'competitors':
				$this->competitors( $out, $types, $item, $days ? $days : 30 );
				break;

			case 'duels':
				$this->duels( $out, $types, $item );
				break;

			default:
				$this->daily( $out, $this->items( $types, $item ), $from, $to );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output stream opened above.

		exit;
	}

	/**
	 * Items to export: one item, or the tracked items of some types.
	 *
	 * @param int[]       $types Types.
	 * @param object|null $item  One item.
	 * @return object[]
	 */
	private function items( array $types, $item ) {
		if ( $item ) {
			return array( $item );
		}

		$items = array();

		foreach ( $types as $type ) {
			$items = array_merge( $items, Cresume_Stats_Store::tracked_items_of_type( $type ) );
		}

		return $items;
	}

	/**
	 * One row per item and day.
	 *
	 * @param resource $out   Output stream.
	 * @param object[] $items Items.
	 * @param string   $from  First UTC day.
	 * @param string   $to    Last UTC day.
	 */
	private function daily( $out, array $items, $from, $to ) {
		self::put(
			$out,
			array( 'date', 'type', 'slug', 'name', 'downloads', 'active_installs', 'downloads_total', 'rating', 'ratings_count', 'ratings_5', 'ratings_4', 'ratings_3', 'ratings_2', 'ratings_1', 'support_threads', 'support_resolved', 'version', 'tested_up_to', 'last_updated_utc', 'language_packs', 'locales_in_progress' )
		);

		foreach ( $items as $item ) {
			$type = Cresume_Stats_Store::type_key( $item->type );

			foreach ( Cresume_Stats_Store::daily_rows( (int) $item->id, $from, $to ) as $row ) {
				$ratings = null !== $row->ratings ? json_decode( $row->ratings, true ) : null;
				$ratings = is_array( $ratings ) ? $ratings : array();

				self::put(
					$out,
					array(
						$row->day,
						$type,
						$item->slug,
						$item->name,
						self::int_or_null( $row->downloads ),
						self::int_or_null( $row->installs ),
						self::int_or_null( $row->downloaded ),
						null !== $row->rating ? round( (int) $row->rating / 20, 2 ) : null,
						self::int_or_null( $row->num_ratings ),
						isset( $ratings[5] ) ? (int) $ratings[5] : null,
						isset( $ratings[4] ) ? (int) $ratings[4] : null,
						isset( $ratings[3] ) ? (int) $ratings[3] : null,
						isset( $ratings[2] ) ? (int) $ratings[2] : null,
						isset( $ratings[1] ) ? (int) $ratings[1] : null,
						self::int_or_null( $row->support_threads ),
						self::int_or_null( $row->support_resolved ),
						$row->version,
						$row->tested,
						$row->last_updated,
						self::int_or_null( $row->lang_packs ),
						self::int_or_null( $row->lang_partial ),
					)
				);
			}
		}
	}

	/**
	 * One row per item, day and version.
	 *
	 * @param resource $out   Output stream.
	 * @param object[] $items Items.
	 * @param string   $from  First UTC day.
	 * @param string   $to    Last UTC day.
	 */
	private function versions( $out, array $items, $from, $to ) {
		self::put( $out, array( 'date', 'type', 'slug', 'name', 'version', 'share_percent' ) );

		foreach ( $items as $item ) {
			foreach ( Cresume_Stats_Store::daily_rows( (int) $item->id, $from, $to ) as $row ) {
				$shares = null !== $row->versions ? json_decode( $row->versions, true ) : null;

				foreach ( is_array( $shares ) ? $shares : array() as $version => $share ) {
					self::put( $out, array( $row->day, Cresume_Stats_Store::type_key( $item->type ), $item->slug, $item->name, (string) $version, (float) $share ) );
				}
			}
		}
	}

	/**
	 * Positions of the author's items: one row per keyword, day and item, for
	 * the keywords attached to each item (the ones the panel shows). A ranking
	 * also holds the position of the other tracked items its listing shows, and
	 * those are left out.
	 *
	 * @param resource    $out   Output stream.
	 * @param int         $kind  Kind constant.
	 * @param int[]       $types Types.
	 * @param object|null $item  One item, or null for all.
	 * @param string      $from  First UTC day.
	 * @param string      $to    Last UTC day.
	 */
	private function positions( $out, $kind, array $types, $item, $from, $to ) {
		$tags   = Cresume_Stats_Store::KIND_TAG === $kind;
		$linked = Cresume_Stats_Store::linked_pairs();

		self::put( $out, $tags ? array( 'date', 'tag', 'type', 'slug', 'name', 'position', 'in_first_100', 'page', 'plugins_with_tag' ) : array( 'date', 'keyword', 'type', 'slug', 'name', 'position', 'in_first_100', 'results' ) );

		foreach ( $types as $type ) {
			$names = self::names( $type );

			foreach ( Cresume_Stats_Store::rankings_between( $kind, $type, $from, $to ) as $row ) {
				$positions = json_decode( (string) $row->positions, true );

				foreach ( is_array( $positions ) ? $positions : array() as $item_id => $position ) {
					$item_id  = (int) $item_id;
					$position = (int) $position;

					if ( ( $item && (int) $item->id !== $item_id ) || ! isset( $names[ $item_id ], $linked[ (int) $row->keyword_id ][ $item_id ] ) ) {
						continue;
					}

					$cells = array(
						$row->day,
						$row->label,
						Cresume_Stats_Store::type_key( $type ),
						$names[ $item_id ][0],
						$names[ $item_id ][1],
						$position > 0 ? $position : null,
						$position > 0 ? 1 : 0,
					);

					if ( $tags ) {
						$cells[] = $position > 0 ? (int) ceil( $position / 20 ) : null;
					}

					$cells[] = self::int_or_null( $row->results );

					self::put( $out, $cells );
				}
			}
		}
	}

	/**
	 * Top results of every search and tag page: one row per keyword, day and
	 * rank. Kept daily for 90 days and weekly after that.
	 *
	 * @param resource    $out   Output stream.
	 * @param int[]       $types Types.
	 * @param object|null $item  Only keywords of this item, or null.
	 * @param string      $from  First UTC day.
	 * @param string      $to    Last UTC day.
	 */
	private function tops( $out, array $types, $item, $from, $to ) {
		self::put( $out, array( 'date', 'kind', 'keyword', 'type', 'rank', 'slug', 'active_installs' ) );

		$only = null;

		if ( $item ) {
			$only = array();

			foreach ( array( Cresume_Stats_Store::KIND_SEARCH, Cresume_Stats_Store::KIND_TAG ) as $kind ) {
				foreach ( Cresume_Stats_Store::item_keywords( (int) $item->id, $kind ) as $keyword ) {
					$only[ (int) $keyword->id ] = true;
				}
			}
		}

		foreach ( $types as $type ) {
			foreach ( array( Cresume_Stats_Store::KIND_SEARCH => 'search', Cresume_Stats_Store::KIND_TAG => 'tag' ) as $kind => $kind_label ) {
				foreach ( Cresume_Stats_Store::rankings_between( $kind, $type, $from, $to ) as $row ) {
					if ( null !== $only && ! isset( $only[ (int) $row->keyword_id ] ) ) {
						continue;
					}

					$top = json_decode( (string) $row->top, true );

					foreach ( is_array( $top ) ? array_values( $top ) : array() as $rank => $entry ) {
						if ( is_array( $entry ) && isset( $entry[0], $entry[1] ) ) {
							self::put( $out, array( $row->day, $kind_label, $row->label, Cresume_Stats_Store::type_key( $type ), $rank + 1, (string) $entry[0], (int) $entry[1] ) );
						}
					}
				}
			}
		}
	}

	/**
	 * Slug and name of every item of a type, tracked or not.
	 *
	 * @param int $type Type constant.
	 * @return array id => [slug, name]
	 */
	private static function names( $type ) {
		$names = array();

		foreach ( Cresume_Stats_Store::all_items_of_type( $type ) as $row ) {
			$names[ (int) $row->id ] = array( $row->slug, $row->name );
		}

		return $names;
	}

	/**
	 * Own items with competitors: the one asked for, or every tracked one of
	 * the types.
	 *
	 * @param int[]       $types Types.
	 * @param object|null $item  One item, or null.
	 * @return object[]
	 */
	private static function rival_owners( array $types, $item ) {
		$owners = array();
		$list   = array();

		if ( $item ) {
			$list = 1 === (int) $item->role ? array( $item ) : array();
		} else {
			foreach ( $types as $type ) {
				$list = array_merge( $list, Cresume_Stats_Store::tracked_items_of_type( $type ) );
			}
		}

		foreach ( $list as $own ) {
			$choice = Cresume_Stats_Rivals::of( (int) $own->type, $own->slug );

			if ( $choice['r'] ) {
				$owners[] = Cresume_Stats_Store::item( (int) $own->id );
			}
		}

		return array_filter( $owners );
	}

	/**
	 * Competitors (1.6.0): each one against its own item, with the figures of
	 * the period (30 days when the whole history is asked for).
	 *
	 * @param resource    $out   Output stream.
	 * @param int[]       $types Types.
	 * @param object|null $item  One item, or null.
	 * @param int         $days  Period.
	 */
	private function competitors( $out, array $types, $item, $days ) {
		$status = array(
			0 => 'listed',
			1 => 'closed',
			2 => 'not_found',
		);

		self::put( $out, array( 'date', 'type', 'item', 'competitor', 'name', 'leader', 'status', 'installs', 'downloads', 'downloads_before', 'change_percent', 'rating', 'ratings', 'support_threads', 'support_resolved', 'version', 'tested', 'last_updated' ) );

		foreach ( self::rival_owners( $types, $item ) as $own ) {
			foreach ( array_slice( Cresume_Stats_Rival_Board::rows( $own, $days ), 1 ) as $row ) {
				self::put(
					$out,
					array(
						gmdate( 'Y-m-d' ),
						Cresume_Stats_Store::type_key( (int) $own->type ),
						$own->slug,
						$row['slug'],
						$row['name'],
						$row['leader'] ? 1 : 0,
						null !== $row['status'] && isset( $status[ $row['status'] ] ) ? $status[ $row['status'] ] : null,
						$row['installs'],
						$row['cur'],
						$row['prev'],
						null === $row['delta'] ? null : round( $row['delta'], 1 ),
						$row['rating'],
						$row['num_ratings'],
						$row['threads'],
						$row['resolved'],
						'' !== $row['version'] ? $row['version'] : null,
						'' !== $row['tested'] ? $row['tested'] : null,
						$row['updated'] ? gmdate( 'Y-m-d H:i:s', $row['updated'] ) : null,
					)
				);
			}
		}
	}

	/**
	 * Keyword positions against the competitors (1.6.0): the place of the own
	 * item and of each competitor in every keyword with data, from the last
	 * reading, and whether the own item ranks better (1), worse (0) or neither
	 * is in the first 100 (empty).
	 *
	 * @param resource    $out   Output stream.
	 * @param int[]       $types Types.
	 * @param object|null $item  One item, or null.
	 */
	private function duels( $out, array $types, $item ) {
		self::put( $out, array( 'date', 'type', 'item', 'keyword', 'kind', 'plugin', 'position', 'in_first_100', 'you_rank_better' ) );

		foreach ( self::rival_owners( $types, $item ) as $own ) {
			$rows = Cresume_Stats_Rival_Board::rows( $own, 30 );

			foreach ( Cresume_Stats_Rival_Board::keywords( $own, $rows ) as $keyword ) {
				$kind = Cresume_Stats_Store::KIND_TAG === $keyword['kind'] ? 'tag' : 'search';
				$base = array( gmdate( 'Y-m-d' ), Cresume_Stats_Store::type_key( (int) $own->type ), $own->slug, $keyword['label'], $kind );

				self::put( $out, array_merge( $base, array( $own->slug, $keyword['own'] > 0 ? $keyword['own'] : null, $keyword['own'] > 0 ? 1 : 0, null ) ) );

				foreach ( $keyword['rivals'] as $slug => $place ) {
					$result = Cresume_Stats_Rival_Board::duel_result( $keyword['own'], $place );

					self::put( $out, array_merge( $base, array( $slug, $place > 0 ? $place : null, $place > 0 ? 1 : 0, 1 === $result ? 1 : ( -1 === $result ? 0 : null ) ) ) );
				}
			}
		}
	}

	/**
	 * Write one CSV line. The escape character is disabled (RFC 4180) and passed
	 * explicitly: PHP 8.4 deprecates relying on its default.
	 *
	 * @param resource $handle Output stream.
	 * @param array    $cells  Cells.
	 */
	private static function put( $handle, array $cells ) {
		fputcsv( $handle, array_map( array( __CLASS__, 'cell' ), $cells ), ',', '"', '' );
	}

	/**
	 * One cell: NULL as empty, numbers as numbers, and text starting with a
	 * formula trigger prefixed with a single quote so no spreadsheet runs it.
	 *
	 * @param mixed $value Cell value.
	 * @return string|int|float
	 */
	public static function cell( $value ) {
		if ( null === $value ) {
			return '';
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		$value = (string) $value;

		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * A database number as int, keeping NULL.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function int_or_null( $value ) {
		return null === $value ? null : (int) $value;
	}
}
