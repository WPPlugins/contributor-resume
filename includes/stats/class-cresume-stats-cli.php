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
