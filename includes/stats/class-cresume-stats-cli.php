<?php
/**
 * Stats module: WP-CLI commands.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * WordPress.org stats of the configured author.
 */
class Cresume_Stats_CLI {

	/**
	 * Show the state of the module and of the last collection.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats status
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args (unused).
	 */
	public function status( $args, $assoc_args ) {
		$state  = Cresume_Stats::state();
		$status = Cresume_Stats_Collector::status();
		$next   = Cresume_Stats_Collector::next_collection();
		$beat   = wp_next_scheduled( Cresume_Stats_Collector::HEARTBEAT_HOOK );

		WP_CLI::log( sprintf( 'Enabled: %s', $state['enabled'] ? 'yes' : 'no' ) );
		WP_CLI::log( sprintf( 'Schema: %d (code %d)', (int) get_option( Cresume_Stats_Schema::VERSION_OPTION, 0 ), Cresume_Stats_Schema::DB_VERSION ) );
		WP_CLI::log( sprintf( 'Tracking since: %s', $state['first_day'] ? $state['first_day'] : '-' ) );
		WP_CLI::log( sprintf( 'Tracked: %d plugins, %d themes', Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_PLUGIN ), Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_THEME ) ) );
		WP_CLI::log( sprintf( 'Next daily run: %s', $state['enabled'] ? gmdate( 'Y-m-d H:i', $next ) . ' UTC' : '-' ) );
		WP_CLI::log( sprintf( 'Heartbeat: %s', $beat ? gmdate( 'Y-m-d H:i', $beat ) . ' UTC' : 'not scheduled' ) );
		WP_CLI::log( sprintf( 'Run: day %s, phase %s, %d units done, %d failed%s', $status['day'] ? $status['day'] : '-', $status['phase'] ? $status['phase'] : '-', $status['done'], $status['failed_count'], $status['finished'] ? ', finished ' . gmdate( 'Y-m-d H:i:s', $status['finished'] ) . ' UTC' : '' ) );

		foreach ( $status['failed'] as $unit => $message ) {
			WP_CLI::log( sprintf( '  failed %s: %s', $unit, $message ) );
		}
	}

	/**
	 * Run today's collection now, synchronously.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Collect again even if today's collection already finished.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats collect
	 *     wp cresume stats collect --force
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function collect( $args, $assoc_args ) {
		if ( ! Cresume_Stats::enabled() ) {
			WP_CLI::error( 'Stats are off. Run: wp cresume stats enable' );
		}

		// Asked by hand: try a pending upgrade of the tables now, not within the hour.
		Cresume_Stats_Schema::maybe_upgrade( true );

		$result = Cresume_Stats_Collector::start( ! empty( $assoc_args['force'] ), true );
		WP_CLI::log( 'Start: ' . $result );

		if ( 'done_today' === $result ) {
			WP_CLI::success( 'Today is already collected. Use --force to collect again.' );
			return;
		}

		$started = microtime( true );
		$last    = '';

		$run = Cresume_Stats_Collector::drain(
			function ( $run ) use ( &$last ) {
				$line = sprintf( '  %s, %d done, %d failed, %d queued', $run['phase'], $run['done'], $run['failed_count'], count( $run['queue'] ) );

				if ( $line !== $last ) {
					WP_CLI::log( $line );
					$last = $line;
				}
			}
		);

		if ( $run && 'done' !== $run['phase'] && ! Cresume_Stats_Schema::is_current() ) {
			WP_CLI::warning( sprintf( 'Collection %s paused: the stats tables could not be updated, so nothing is collected until they are. Check that the database user of this site can alter tables; the update is tried again every hour.', $run['day'] ) );
			return;
		}

		// drain() gives up when it cannot take the lock for minutes, or when the
		// run stops moving: the scheduled steps go on with it.
		if ( $run && 'done' !== $run['phase'] ) {
			WP_CLI::warning( sprintf( 'Collection %s not finished after %.1f s: phase %s, %d units, %d failed. Another worker holds the lock or the run is not being saved; the scheduled steps go on with it.', $run['day'], microtime( true ) - $started, $run['phase'], $run['done'], $run['failed_count'] ) );
			return;
		}

		WP_CLI::success( sprintf( 'Collection %s in %.1f s: %d units, %d failed.', $run ? $run['day'] : '-', microtime( true ) - $started, $run ? $run['done'] : 0, $run ? $run['failed_count'] : 0 ) );
	}

	/**
	 * Turn the stats on for this site (tables, daily event, first collection).
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats enable
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args (unused).
	 */
	public function enable( $args, $assoc_args ) {
		if ( '' === Cresume_Settings::get( 'wporg_username', '' ) ) {
			WP_CLI::error( 'Set the WordPress.org username first.' );
		}

		WP_CLI::success( 'Stats enabled. First collection: ' . Cresume_Stats::enable() );
	}

	/**
	 * Turn the stats off for this site. The history is kept.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats disable
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args (unused).
	 */
	public function disable( $args, $assoc_args ) {
		Cresume_Stats::disable();
		WP_CLI::success( 'Stats disabled. History kept.' );
	}

	/**
	 * Add search keywords to a tracked plugin or theme.
	 *
	 * ## OPTIONS
	 *
	 * <keywords>
	 * : Keywords, comma separated.
	 *
	 * --item=<slug>
	 * : Slug of the tracked plugin or theme.
	 *
	 * [--type=<type>]
	 * : plugin or theme.
	 * ---
	 * default: plugin
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats keyword-add "security, firewall" --item=vigilante
	 *
	 * @subcommand keyword-add
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function keyword_add( $args, $assoc_args ) {
		$item   = $this->tracked_item( $assoc_args );
		$labels = array_merge( Cresume_Stats_Keywords::labels_for_item( (int) $item->id ), Cresume_Stats_Keywords::split( $args[0] ) );
		$result = Cresume_Stats_Keywords::save_for_item( $item, $labels );

		$this->report( $result );
	}

	/**
	 * Remove search keywords from a tracked plugin or theme.
	 *
	 * ## OPTIONS
	 *
	 * <keywords>
	 * : Keywords, comma separated.
	 *
	 * --item=<slug>
	 * : Slug of the tracked plugin or theme.
	 *
	 * [--type=<type>]
	 * : plugin or theme.
	 * ---
	 * default: plugin
	 * ---
	 *
	 * @subcommand keyword-remove
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function keyword_remove( $args, $assoc_args ) {
		$item   = $this->tracked_item( $assoc_args );
		$remove = array();

		foreach ( Cresume_Stats_Keywords::split( $args[0] ) as $text ) {
			$keyword = Cresume_Stats_Keywords::normalize( $text );

			if ( $keyword ) {
				$remove[ $keyword['term'] ] = true;
			}
		}

		$keep = array();

		foreach ( Cresume_Stats_Keywords::labels_for_item( (int) $item->id ) as $label ) {
			$keyword = Cresume_Stats_Keywords::normalize( $label );

			if ( $keyword && ! isset( $remove[ $keyword['term'] ] ) ) {
				$keep[] = $label;
			}
		}

		$this->report( Cresume_Stats_Keywords::save_for_item( $item, $keep ) );
	}

	/**
	 * List the keywords (searches and tags) of the tracked items.
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args (unused).
	 */
	public function keywords( $args, $assoc_args ) {
		$rows = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			foreach ( array( Cresume_Stats_Store::KIND_SEARCH => 'search', Cresume_Stats_Store::KIND_TAG => 'tag' ) as $kind => $kind_label ) {
				foreach ( Cresume_Stats_Store::item_keywords( (int) $item->id, $kind ) as $keyword ) {
					$rows[] = array(
						'item'    => $item->slug,
						'kind'    => $kind_label,
						'keyword' => $keyword->label,
						'last'    => Cresume_Stats_Store::last_ranking_day( (int) $keyword->id ),
					);
				}
			}
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'kind', 'keyword', 'last' ) );
	}

	/**
	 * The tracked item named by --item and --type.
	 *
	 * @param array $assoc_args Associative args.
	 * @return object
	 */
	private function tracked_item( $assoc_args ) {
		$type = ( isset( $assoc_args['type'] ) && 'theme' === $assoc_args['type'] ) ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$item = Cresume_Stats_Store::find_item( $type, sanitize_key( isset( $assoc_args['item'] ) ? $assoc_args['item'] : '' ) );

		if ( ! $item || 1 !== (int) $item->role ) {
			WP_CLI::error( 'That plugin or theme is not tracked. Run a collection first.' );
		}

		return $item;
	}

	/**
	 * Print the result of a keywords save.
	 *
	 * @param array $result Result of Cresume_Stats_Keywords::save_for_item().
	 */
	private function report( array $result ) {
		WP_CLI::log( sprintf( 'Added %d, removed %d.', $result['added'], $result['removed'] ) );

		if ( $result['rejected'] ) {
			WP_CLI::warning( 'Over the keyword limit, not added: ' . implode( ', ', $result['rejected'] ) );
		}

		WP_CLI::success( 'Keywords saved.' );
	}
}

/**
 * Competitors of the plugins and themes the stats follow (1.6.0).
 */
class Cresume_Stats_Competitors_CLI {

	/**
	 * List the competitors of every tracked plugin or theme, or of one.
	 *
	 * ## OPTIONS
	 *
	 * [--item=<slug>]
	 * : Only the competitors of this tracked plugin or theme.
	 *
	 * [--type=<type>]
	 * : plugin or theme.
	 * ---
	 * default: plugin
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats competitors list
	 *     wp cresume stats competitors list --item=vigilante --format=json
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function list_( $args, $assoc_args ) {
		$type   = $this->type( $assoc_args );
		$only   = isset( $assoc_args['item'] ) ? sanitize_key( $assoc_args['item'] ) : '';
		$rivals = array();
		$rows   = array();

		foreach ( Cresume_Stats_Store::rival_items( $type ) as $row ) {
			$rivals[ (string) $row->slug ] = $row;
		}

		$own = array();

		foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
			$own[ (string) $item->slug ] = $item;
		}

		foreach ( $own as $own_slug => $item ) {
			if ( '' !== $only && $only !== $own_slug ) {
				continue;
			}

			$choice = Cresume_Stats_Rivals::of( $type, $own_slug );

			foreach ( $choice['r'] as $slug ) {
				$row    = isset( $rivals[ $slug ] ) ? $rivals[ $slug ] : null;
				$status = '-';

				if ( isset( $own[ $slug ] ) ) {
					$status = 'own';
				} elseif ( $row && null !== $row->wporg_status ) {
					$labels = array( 'listed', 'closed', 'not found' );
					$status = isset( $labels[ (int) $row->wporg_status ] ) ? $labels[ (int) $row->wporg_status ] : '-';
				}

				$rows[] = array(
					'item'       => $own_slug,
					'competitor' => $slug,
					'leader'     => in_array( $slug, $choice['l'], true ) ? 'yes' : 'no',
					'status'     => $status,
					'name'       => $row ? wp_strip_all_tags( $row->name ) : ( isset( $own[ $slug ] ) ? wp_strip_all_tags( $own[ $slug ]->name ) : '' ),
					'read'       => $row && $row->last_seen ? (string) $row->last_seen : '-',
				);
			}
		}

		$format = isset( $assoc_args['format'] ) && in_array( $assoc_args['format'], array( 'table', 'csv', 'json', 'yaml' ), true ) ? $assoc_args['format'] : 'table';

		WP_CLI\Utils\format_items( $format, $rows, array( 'item', 'competitor', 'leader', 'status', 'name', 'read' ) );
	}

	/**
	 * Add a competitor to a tracked plugin or theme, checked against
	 * WordPress.org, and read it right away (figures and two years of
	 * downloads). Its positions come with the next collection.
	 *
	 * ## OPTIONS
	 *
	 * <item>
	 * : Slug of the tracked plugin or theme.
	 *
	 * <competitor>
	 * : Slug of the competitor on WordPress.org.
	 *
	 * [--type=<type>]
	 * : plugin or theme.
	 * ---
	 * default: plugin
	 * ---
	 *
	 * [--leader]
	 * : Mark it as a leader: read like the rest, left out of the duels.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats competitors add vigilante ninjafirewall
	 *     wp cresume stats competitors add vigilante wordfence --leader
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function add( $args, $assoc_args ) {
		$this->ready();

		$type   = $this->type( $assoc_args );
		// A slug as typed in the terminal: trimmed and in lowercase, then checked by add().
		$result = Cresume_Stats_Rivals::add( $type, sanitize_key( $args[0] ), strtolower( trim( (string) $args[1] ) ), ! empty( $assoc_args['leader'] ) );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		$now = Cresume_Stats_Collector::rival_now( $type, $result['slug'], $result['info'] );

		if ( is_wp_error( $now ) ) {
			WP_CLI::warning( 'Added, but it could not be read now: ' . $now->get_error_message() . ' The next collection reads it.' );
		}

		WP_CLI::success( sprintf( 'Added %s as a competitor of %s.', $result['slug'], sanitize_key( $args[0] ) ) );
	}

	/**
	 * Remove a competitor from a tracked plugin or theme. Its history stays.
	 *
	 * ## OPTIONS
	 *
	 * <item>
	 * : Slug of the tracked plugin or theme.
	 *
	 * <competitor>
	 * : Slug of the competitor.
	 *
	 * [--type=<type>]
	 * : plugin or theme.
	 * ---
	 * default: plugin
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume stats competitors remove vigilante ninjafirewall
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function remove( $args, $assoc_args ) {
		$this->ready();

		$result = Cresume_Stats_Rivals::remove( $this->type( $assoc_args ), sanitize_key( $args[0] ), sanitize_key( $args[1] ) );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Removed %s from the competitors of %s.', sanitize_key( $args[1] ), sanitize_key( $args[0] ) ) );
	}

	/**
	 * Stats on and tables at the current version, or stop.
	 */
	private function ready() {
		if ( ! Cresume_Stats::enabled() ) {
			WP_CLI::error( 'Stats are off. Run: wp cresume stats enable' );
		}

		Cresume_Stats_Schema::maybe_upgrade( true );

		if ( ! Cresume_Stats_Schema::is_current() ) {
			WP_CLI::error( 'The stats tables could not be upgraded. See: wp cresume stats status' );
		}
	}

	/**
	 * Type named by --type.
	 *
	 * @param array $assoc_args Associative args.
	 * @return int
	 */
	private function type( $assoc_args ) {
		return ( isset( $assoc_args['type'] ) && 'theme' === $assoc_args['type'] ) ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
	}
}
