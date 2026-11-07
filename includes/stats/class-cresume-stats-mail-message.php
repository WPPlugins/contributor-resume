<?php
/**
 * Stats module: what the evolution emails say.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the subject, the HTML and the text of an email from the stats tables
 * and the events a user is told about (see Cresume_Stats_Mail).
 *
 * Names, slugs, keywords and review titles are text written by other people,
 * and what comes out here is a string, not output: no sniff will warn about an
 * escape that is missing. So the escaping lives in one place. build() works in
 * two steps: it first writes a model of the email with plain, unescaped
 * strings (the texts already translated, and the links already chosen), and
 * then two renderers print that same model, one as HTML and one as text. In
 * the HTML renderer every string goes through text() and every link through
 * anchor(), and no data is concatenated anywhere else.
 *
 * Links are of a closed list of classes: the admin of the site, the home of the
 * site, the pages of the plugin or theme on WordPress.org (built here from its
 * slug with rawurlencode()) and the review topics of its forum. Anything else is
 * printed without a link. The admin links carry no nonce, because one made by
 * cron would never be valid for the person who clicks: the one to Stats opens
 * the screen with its default view, and the one to change or stop the emails
 * opens the Emails screen, which reads nothing from the request.
 *
 * Everything the user reads is translated in the user's language (the caller
 * switches the locale), dates are those of the site and figures use the
 * separators of the locale. Nothing of an email is stored.
 */
class Cresume_Stats_Mail_Message {

	/**
	 * Lines of alerts in one email (the rest are counted), rows of each list of
	 * biggest changes, and characters of a subject.
	 */
	const MAX_LINES   = 40;
	const MOVERS      = 5;
	const SUBJECT_MAX = 150;

	/**
	 * Look: the palette and the type of the WordPress admin.
	 */
	const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Oxygen-Sans,Ubuntu,Cantarell,'Helvetica Neue',sans-serif";
	const INK  = '#1d2327';
	const LINK = '#2271b1';
	const UP   = '#007017';
	const DOWN = '#b32d2e';
	const WARN = '#996800';
	const SOFT = '#646970';
	const RULE = '#f0f0f1';
	const NOTE = '#fcf9e8';

	/**
	 * Build an email.
	 *
	 * @param int   $user_id User it is for. The capability is checked once more.
	 * @param array $prefs   Choices of the user (Cresume_Stats_Mail::prefs()).
	 * @param array $due     Schedules that are due, each with `mode` ('summary' or
	 *                       'alerts') and `events`, the events it tells (already
	 *                       filtered, and told once across schedules): monthly,
	 *                       weekly and daily, in any order.
	 * @param array $context day (UTC, Y-m-d), complete (whether today's collection
	 *                       finished), failed (requests that failed) and test.
	 * @return array|null subject, html and text, or null when there is nothing to
	 *                    say (alerts only, and no alerts).
	 */
	public static function build( $user_id, array $prefs, array $due, array $context ) {
		if ( ! user_can( (int) $user_id, 'manage_options' ) ) {
			return null;
		}

		$prefs   = Cresume_Stats_Mail::sanitize( $prefs );
		$context = array_merge(
			array(
				'day'      => gmdate( 'Y-m-d' ),
				'complete' => true,
				'failed'   => 0,
				'test'     => false,
			),
			$context
		);
		$items   = self::scope_items( $prefs );

		if ( ! $items ) {
			return null;
		}

		$summaries = array();
		$events    = array();
		$seen      = array();

		foreach ( array( 'monthly', 'weekly', 'daily' ) as $schedule ) {
			if ( ! isset( $due[ $schedule ] ) || ! is_array( $due[ $schedule ] ) ) {
				continue;
			}

			if ( isset( $due[ $schedule ]['mode'] ) && 'summary' === $due[ $schedule ]['mode'] ) {
				$summaries[] = $schedule;
			}

			$list = ( isset( $due[ $schedule ]['events'] ) && is_array( $due[ $schedule ]['events'] ) ) ? $due[ $schedule ]['events'] : array();

			foreach ( $list as $event ) {
				if ( ! is_array( $event ) || ! isset( $event['id'], $event['topic'], $event['code'], $event['item_id'] ) || isset( $seen[ $event['id'] ] ) ) {
					continue;
				}

				$seen[ $event['id'] ] = true;
				$events[]             = array_merge(
					array(
						'day'        => '',
						'keyword_id' => 0,
						'data'       => array(),
					),
					$event,
					array(
						'item_id'    => (int) $event['item_id'],
						'keyword_id' => isset( $event['keyword_id'] ) ? (int) $event['keyword_id'] : 0,
						'data'       => ( isset( $event['data'] ) && is_array( $event['data'] ) ) ? $event['data'] : array(),
					)
				);
			}
		}

		$sections = array();

		foreach ( $summaries as $schedule ) {
			$section = self::summary( $schedule, $prefs );

			if ( $section ) {
				$sections[] = $section;
			}
		}

		$lines = self::alert_lines( $events, $items );

		if ( ! $sections && ! $lines ) {
			return null;
		}

		$site  = self::site_name();
		$title = $sections ? self::title( $sections[0]['schedule'] ) : sprintf(
			/* translators: %d: number of alerts */
			_n( 'WordPress.org stats: %d alert', 'WordPress.org stats: %d alerts', count( $lines ), 'contributor-resume' ),
			count( $lines )
		);

		$notes = array();

		if ( ! empty( $context['test'] ) ) {
			$notes[] = __( 'This is a test email. It uses your real data and does not change your schedule.', 'contributor-resume' );
		}

		if ( empty( $context['complete'] ) ) {
			$notes[] = __( 'Today\'s collection had not finished when this email was sent, so the latest readings may be missing.', 'contributor-resume' );
		}

		if ( ! empty( $context['failed'] ) ) {
			$notes[] = sprintf(
				/* translators: %d: number of requests that failed */
				_n( '%d request failed in the last collection, so some figures may be missing.', '%d requests failed in the last collection, so some figures may be missing.', (int) $context['failed'], 'contributor-resume' ),
				(int) $context['failed']
			);
		}

		$shown = array_slice( $lines, 0, self::MAX_LINES );
		$more  = count( $lines ) - count( $shown );

		$model = array(
			'lang'      => str_replace( '_', '-', get_locale() ),
			'rtl'       => is_rtl(),
			'title'     => $title,
			'subtitle'  => $site . ' · ' . ( $sections ? $sections[0]['covers'] : Cresume_Stats_Query::date( $context['day'] ) ),
			'notes'     => $notes,
			'summaries' => $sections,
			'alerts'    => array(
				'heading' => __( 'Alerts', 'contributor-resume' ),
				'groups'  => self::groups( $shown ),
				'more'    => $more > 0 ? sprintf(
					/* translators: %s: number of alerts that did not fit */
					_n( 'And %s more alert that did not fit in this email.', 'And %s more alerts that did not fit in this email.', $more, 'contributor-resume' ),
					number_format_i18n( $more )
				) : '',
				'empty'   => $lines ? '' : __( 'No alerts in this period.', 'contributor-resume' ),
				'open'    => __( 'Open your stats', 'contributor-resume' ),
				'url'     => Cresume_Stats_Admin::page_url(),
			),
			'footer'    => array(
				/* translators: %s: name of the site */
				'sent'         => sprintf( __( 'Sent by Contributor Résumé, Rank and Competitor Tracker on %s', 'contributor-resume' ), $site ),
				'site_url'     => home_url( '/' ),
				'open'         => __( 'Open your stats', 'contributor-resume' ),
				'open_url'     => Cresume_Stats_Admin::page_url(),
				'settings'     => __( 'Change or stop these emails', 'contributor-resume' ),
				'settings_url' => Cresume_Stats_Admin::mail_url(),
			),
		);

		// The first competitor alert that changes things (one passed you, was
		// closed or is tested with a newer WordPress) goes in the subject too.
		$headline = $title;

		foreach ( $lines as $line ) {
			if ( ! empty( $line['lead'] ) ) {
				$headline = $title . ' · ' . $line['text'];
				break;
			}
		}

		return array(
			'subject' => self::subject( $site, $headline, ! empty( $context['test'] ) ),
			'html'    => self::render_html( $model ),
			'text'    => self::render_text( $model ),
		);
	}

	/*
	 * Model: what is in scope.
	 */

	/**
	 * The tracked plugins and themes a user wants emails about, with what the
	 * lines need to name them.
	 *
	 * @param array $prefs Choices.
	 * @return array id => name (short), slug, type.
	 */
	private static function scope_items( array $prefs ) {
		$picked = ( 'picked' === $prefs['scope'] && $prefs['picked'] ) ? array_flip( array_map( 'intval', $prefs['picked'] ) ) : null;
		$items  = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$id = (int) $item->id;

			if ( null !== $picked && ! isset( $picked[ $id ] ) ) {
				continue;
			}

			$items[ $id ] = array(
				'name' => self::plain( Cresume_Stats_Query::short_name( $item->name ) ),
				'slug' => (string) $item->slug,
				'type' => (int) $item->type,
			);
		}

		return $items;
	}

	/*
	 * Model: summaries.
	 */

	/**
	 * Title of an email that has a summary.
	 *
	 * @param string $schedule daily, weekly or monthly.
	 * @return string
	 */
	private static function title( $schedule ) {
		if ( 'monthly' === $schedule ) {
			return __( 'WordPress.org stats: monthly summary', 'contributor-resume' );
		}

		return 'weekly' === $schedule ? __( 'WordPress.org stats: weekly summary', 'contributor-resume' ) : __( 'WordPress.org stats: daily summary', 'contributor-resume' );
	}

	/**
	 * One summary: the figures of the period for plugins and themes. Weekly and
	 * monthly summaries use the periods of the panel (7 and 30 days against the
	 * ones before them), so the figures are the ones its link shows; the daily
	 * one compares the last day with data with the same day of the week before.
	 *
	 * @param string $schedule daily, weekly or monthly.
	 * @param array  $prefs    Choices.
	 * @return array|null schedule, heading, covers and blocks; null when there is no data.
	 */
	private static function summary( $schedule, array $prefs ) {
		$days   = 'monthly' === $schedule ? 30 : 7;
		$last   = Cresume_Stats_Query::last_download_day();
		$bounds = Cresume_Stats_Query::bounds( $days, $last );
		$blocks = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			$block = self::block( $type, $schedule, $days, $bounds['to'], $prefs );

			if ( $block ) {
				$blocks[] = $block;
			}
		}

		// Competitors (1.6.0): one block for each own item that has some, when
		// the topic is on (like the other topics, off means not in the email).
		if ( in_array( 'competitors', $prefs['topics'], true ) ) {
			$blocks = array_merge( $blocks, self::rival_blocks( $days, $prefs ) );
		}

		if ( ! $blocks ) {
			return null;
		}

		if ( 'daily' === $schedule ) {
			$week = gmdate( 'Y-m-d', strtotime( $bounds['to'] . ' 00:00:00 UTC' ) - 7 * DAY_IN_SECONDS );

			$covers = sprintf(
				/* translators: 1: a day, 2: the same weekday of the week before */
				__( 'Downloads on %1$s, compared with %2$s', 'contributor-resume' ),
				Cresume_Stats_Query::date( $bounds['to'] ),
				Cresume_Stats_Query::date( $week )
			);
			$heading = __( 'Daily summary', 'contributor-resume' );
		} else {
			$covers = sprintf(
				/* translators: 1: first day of a period, 2: last day of it */
				__( '%1$s to %2$s', 'contributor-resume' ),
				Cresume_Stats_Query::date( $bounds['from'] ),
				Cresume_Stats_Query::date( $bounds['to'] )
			);
			$heading = 'monthly' === $schedule ? __( 'Monthly summary', 'contributor-resume' ) : __( 'Weekly summary', 'contributor-resume' );
		}

		return array(
			'schedule' => $schedule,
			'heading'  => $heading,
			'covers'   => $covers,
			'blocks'   => $blocks,
		);
	}

	/**
	 * The block of one type (plugins or themes) of a summary.
	 *
	 * @param int    $type     Type constant.
	 * @param string $schedule daily, weekly or monthly.
	 * @param int    $days     Period of the figures (7 or 30).
	 * @param string $day      Last day with downloads, or yesterday.
	 * @param array  $prefs    Choices.
	 * @return array|null heading, figures, facts and tables; null when nothing of
	 *                    the type is in scope.
	 */
	private static function block( $type, $schedule, $days, $day, array $prefs ) {
		$items = Cresume_Stats_Query::items( $type, $days );

		if ( 'picked' === $prefs['scope'] && $prefs['picked'] ) {
			$items = array_intersect_key( $items, array_flip( array_map( 'intval', $prefs['picked'] ) ) );
		}

		if ( ! $items ) {
			return null;
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === $type;
		$topics   = $prefs['topics'];
		$searches = array_values(
			array_filter(
				Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_SEARCH, $type, $days ),
				function ( $row ) use ( $items ) {
					return isset( $items[ $row['item_id'] ] );
				}
			)
		);
		$totals   = Cresume_Stats_Query::totals( $items, $searches );

		// Downloads: the period of the panel, or the last day against its week.
		if ( 'daily' === $schedule ) {
			$moves  = self::daily_downloads( $type, $items, $day );
			$label  = __( 'Downloads', 'contributor-resume' );
			$versus = __( 'vs the same day last week', 'contributor-resume' );
		} else {
			$moves = array(
				'cur'   => (int) $totals['cur'],
				'delta' => $totals['delta'],
				'rows'  => array(),
			);

			foreach ( $items as $item ) {
				$moves['rows'][] = array(
					'name'  => self::plain( Cresume_Stats_Query::short_name( $item['name'] ) ),
					'slug'  => $item['slug'],
					'cur'   => (int) $item['cur'],
					'prev'  => (int) $item['prev'],
					'delta' => $item['delta'],
				);
			}

			/* translators: %s: period, e.g. "7 days" */
			$label  = sprintf( __( 'Downloads · %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $days ) );
			/* translators: %s: period, e.g. "7 days" */
			$versus = sprintf( __( 'vs previous %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $days ) );
		}

		$open = $totals['support_threads'] ? (int) $totals['support_threads'] - (int) $totals['support_resolved'] : null;

		$figures = array(
			array(
				'label' => $label,
				'value' => number_format_i18n( $moves['cur'] ),
				'delta' => self::delta_text( $moves['delta'] ),
				'dir'   => self::delta_dir( $moves['delta'] ),
				'sub'   => null === $moves['delta'] ? __( 'No earlier period to compare with', 'contributor-resume' ) : $versus,
			),
			array(
				'label' => __( 'Active installs', 'contributor-resume' ),
				'value' => number_format_i18n( (int) $totals['installs'] ) . '+',
				'delta' => '',
				'dir'   => '',
				'sub'   => '',
			),
			array(
				'label' => __( 'Average rating', 'contributor-resume' ),
				'value' => null !== $totals['rating'] ? number_format_i18n( $totals['rating'], 2 ) . ' ★' : '—',
				'delta' => '',
				'dir'   => '',
				/* translators: %s: number of ratings */
				'sub'   => $totals['num_ratings'] ? sprintf( _n( '%s rating', '%s ratings', $totals['num_ratings'], 'contributor-resume' ), number_format_i18n( $totals['num_ratings'] ) ) : '',
			),
			array(
				'label' => __( 'Open support threads', 'contributor-resume' ),
				'value' => null === $open ? '—' : number_format_i18n( $open ),
				'delta' => '',
				'dir'   => '',
				/* translators: 1: resolved threads, 2: total threads */
				'sub'   => null === $open ? '' : sprintf( __( '%1$s of %2$s resolved', 'contributor-resume' ), number_format_i18n( (int) $totals['support_resolved'] ), number_format_i18n( (int) $totals['support_threads'] ) ),
			),
		);

		$facts  = array();
		$tables = array();

		// What the topics leave out of the alerts they leave out of the summary
		// too, so a topic switched off is not in the email at all (the four
		// figures above are the summary itself and always come).
		if ( in_array( 'searches', $topics, true ) && $totals['keywords'] ) {
			$facts[] = sprintf(
				/* translators: 1: search keywords at position 1, 2: search keywords in the top 10, 3: search keywords tracked */
				_n( 'Search positions: %1$s at #1 and %2$s in the top 10, out of %3$s keyword.', 'Search positions: %1$s at #1 and %2$s in the top 10, out of %3$s keywords.', $totals['keywords'], 'contributor-resume' ),
				number_format_i18n( $totals['first'] ),
				number_format_i18n( $totals['top10'] ),
				number_format_i18n( $totals['keywords'] )
			);
		}

		if ( in_array( 'tags', $topics, true ) && ! $is_theme ) {
			$listed   = 0;
			$page_one = 0;

			foreach ( Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_TAG, $type, $days ) as $row ) {
				if ( isset( $items[ $row['item_id'] ] ) && null !== $row['position'] ) {
					++$listed;

					if ( 1 === $row['page'] ) {
						++$page_one;
					}
				}
			}

			if ( $listed ) {
				$facts[] = sprintf(
					/* translators: 1: tag pages with the plugin on page one, 2: tag pages tracked */
					_n( 'Tag pages: %1$s on page one, out of %2$s tag.', 'Tag pages: %1$s on page one, out of %2$s tags.', $listed, 'contributor-resume' ),
					number_format_i18n( $page_one ),
					number_format_i18n( $listed )
				);
			}
		}

		if ( in_array( 'downloads', $topics, true ) ) {
			$tables = array_merge( $tables, self::mover_tables( $moves['rows'], $type ) );
		}

		// The change of position over the period is where a slow drift shows.
		if ( 'daily' !== $schedule && in_array( 'searches', $topics, true ) ) {
			$table = self::position_table( $searches, $items, $type );

			if ( $table ) {
				$tables[] = $table;
			}
		}

		return array(
			'heading' => $is_theme
				/* translators: %s: number of themes */
				? sprintf( __( 'Themes (%s)', 'contributor-resume' ), number_format_i18n( count( $items ) ) )
				/* translators: %s: number of plugins */
				: sprintf( __( 'Plugins (%s)', 'contributor-resume' ), number_format_i18n( count( $items ) ) ),
			'figures' => $figures,
			'facts'   => $facts,
			'tables'  => $tables,
		);
	}

	/**
	 * Blocks of the competitors of the own items in scope that have some.
	 *
	 * @param int   $days  Period of the figures (7 or 30).
	 * @param array $prefs Choices.
	 * @return array[]
	 */
	private static function rival_blocks( $days, array $prefs ) {
		$with = array_fill_keys( Cresume_Stats_Rivals::item_ids_with_rivals(), true );

		if ( ! $with ) {
			return array();
		}

		$picked = ( 'picked' === $prefs['scope'] && $prefs['picked'] ) ? array_flip( array_map( 'intval', $prefs['picked'] ) ) : null;
		$blocks = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$id = (int) $item->id;

			if ( ! isset( $with[ $id ] ) || ( null !== $picked && ! isset( $picked[ $id ] ) ) ) {
				continue;
			}

			$board = Cresume_Stats_Rival_Board::build( $item, $days );

			if ( count( $board['rows'] ) > 1 ) {
				$blocks[] = self::rival_block( $item, $board, $days );
			}
		}

		return $blocks;
	}

	/**
	 * The block of one own item against its competitors: four figures, the
	 * head to head of the period by downloads and the opportunities.
	 *
	 * @param object $item  Own item row.
	 * @param array  $board Cresume_Stats_Rival_Board::build().
	 * @param int    $days  Period of the figures.
	 * @return array heading, figures, facts, tables and notes (the
	 *               opportunities, after the tables), like block().
	 */
	private static function rival_block( $item, array $board, $days ) {
		$rows  = $board['rows'];
		$you   = $rows[0];
		$type  = (int) $item->type;
		$place = 1;

		foreach ( $rows as $row ) {
			if ( ! $row['you'] && null !== $row['installs'] && (int) $row['installs'] > (int) $you['installs'] ) {
				++$place;
			}
		}

		$figures = array(
			array(
				'label' => __( 'Active installs', 'contributor-resume' ),
				'value' => null === $you['installs'] ? '—' : number_format_i18n( (int) $you['installs'] ) . '+',
				'delta' => '',
				'dir'   => '',
				/* translators: 1: place of your plugin by active installs, 2: plugins compared */
				'sub'   => null === $you['installs'] ? '' : sprintf( __( '#%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $place ), number_format_i18n( count( $rows ) ) ),
			),
			array(
				'label' => __( 'Keywords where you rank better', 'contributor-resume' ),
				/* translators: 1: a number, 2: the total it is part of */
				'value' => $board['duels']['total'] ? sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['duels']['won'] ), number_format_i18n( $board['duels']['total'] ) ) : '—',
				'delta' => '',
				'dir'   => '',
				'sub'   => '',
			),
			array(
				'label' => __( 'Top-10 places', 'contributor-resume' ),
				/* translators: 1: a number, 2: the total it is part of */
				'value' => $board['share']['places'] ? sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['share']['own'] ), number_format_i18n( $board['share']['places'] ) ) : '—',
				'delta' => '',
				'dir'   => '',
				'sub'   => '',
			),
			array(
				/* translators: %s: period, e.g. "7 days" */
				'label' => sprintf( __( 'Downloads · %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $days ) ),
				'value' => null === $you['cur'] ? '—' : number_format_i18n( (int) $you['cur'] ),
				'delta' => self::delta_text( $you['delta'] ),
				'dir'   => self::delta_dir( $you['delta'] ),
				'sub'   => '',
			),
		);

		usort(
			$rows,
			function ( $a, $b ) {
				return ( null === $b['cur'] ? -1 : (int) $b['cur'] ) <=> ( null === $a['cur'] ? -1 : (int) $a['cur'] );
			}
		);

		$table = array();

		foreach ( $rows as $row ) {
			$name    = self::plain( Cresume_Stats_Query::short_name( (string) $row['name'] ) );
			$table[] = array(
				array(
					/* translators: %s: name of your plugin or theme */
					'text' => $row['you'] ? sprintf( __( '%s (you)', 'contributor-resume' ), $name ) : $name,
					'url'  => self::org_url( $type, (string) $row['slug'] ),
					'bold' => (bool) $row['you'],
				),
				array(
					'text' => null === $row['installs'] ? '—' : number_format_i18n( (int) $row['installs'] ) . '+',
					'num'  => true,
				),
				array(
					'text' => null === $row['cur'] ? '—' : number_format_i18n( (int) $row['cur'] ),
					'num'  => true,
				),
				array(
					'text' => '' !== self::delta_text( $row['delta'] ) ? self::delta_text( $row['delta'] ) : '—',
					'dir'  => self::delta_dir( $row['delta'] ),
					'num'  => true,
				),
			);
		}

		$notes = array();

		foreach ( array_slice( $board['opportunities'], 0, 4 ) as $opportunity ) {
			$text = self::plain( Cresume_Stats_View::opportunity_text( $opportunity ) );

			if ( '' !== $text ) {
				$notes[] = $text;
			}
		}

		return array(
			/* translators: %s: name of your plugin or theme */
			'heading' => sprintf( __( 'Competitors of %s', 'contributor-resume' ), self::plain( Cresume_Stats_Query::short_name( (string) $item->name ) ) ),
			'figures' => $figures,
			'facts'   => array(),
			'notes'   => $notes ? array(
				'title' => __( 'Opportunities', 'contributor-resume' ),
				'lines' => $notes,
			) : array(),
			'tables'  => array(
				array(
					'title' => __( 'Head to head', 'contributor-resume' ),
					'head'  => array(
						Cresume_Stats_Store::TYPE_THEME === $type ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
						__( 'Active installs', 'contributor-resume' ),
						__( 'Downloads', 'contributor-resume' ),
						__( 'Change', 'contributor-resume' ),
					),
					'rows'  => $table,
				),
			),
		);
	}

	/**
	 * Downloads of the last day with data against the same weekday a week
	 * before, per item. An item with no figure for the day is left out (a
	 * missing day is not a zero); one with no figure for the week before only
	 * has no change.
	 *
	 * @param int    $type  Type constant.
	 * @param array  $items Items in scope (Cresume_Stats_Query::items()).
	 * @param string $day   The last day with data.
	 * @return array cur (all items with a figure), delta (over the items that
	 *               have both days, % or null) and rows.
	 */
	private static function daily_downloads( $type, array $items, $day ) {
		$week = gmdate( 'Y-m-d', strtotime( $day . ' 00:00:00 UTC' ) - 7 * DAY_IN_SECONDS );
		$cur  = array();
		$prev = array();

		foreach ( Cresume_Stats_Store::downloads_between( $type, $week, $day ) as $row ) {
			$id = (int) $row->item_id;

			if ( ! isset( $items[ $id ] ) ) {
				continue;
			}

			if ( (string) $row->day === $day ) {
				$cur[ $id ] = (int) $row->downloads;
			} elseif ( (string) $row->day === $week ) {
				$prev[ $id ] = (int) $row->downloads;
			}
		}

		$rows      = array();
		$paired    = 0;
		$paired_in = 0;

		foreach ( $items as $id => $item ) {
			if ( ! isset( $cur[ $id ] ) ) {
				continue;
			}

			$row = array(
				'name'  => self::plain( Cresume_Stats_Query::short_name( $item['name'] ) ),
				'slug'  => $item['slug'],
				'cur'   => $cur[ $id ],
				'prev'  => 0,
				'delta' => null,
			);

			if ( isset( $prev[ $id ] ) ) {
				$row['prev']  = $prev[ $id ];
				$paired      += $prev[ $id ];
				$paired_in   += $cur[ $id ];

				if ( $prev[ $id ] > 0 ) {
					$row['delta'] = ( $cur[ $id ] - $prev[ $id ] ) / $prev[ $id ] * 100;
				}
			}

			$rows[] = $row;
		}

		return array(
			'cur'   => array_sum( $cur ),
			'delta' => $paired > 0 ? ( $paired_in - $paired ) / $paired * 100 : null,
			'rows'  => $rows,
		);
	}

	/**
	 * The biggest rises and falls in downloads, by downloads gained or lost
	 * (the % change goes next to them): by % a plugin with a handful of
	 * downloads would always lead, and what the author wants to see is what
	 * moved the total.
	 *
	 * @param array[] $rows name, slug, cur, prev and delta of each item.
	 * @param int     $type Type constant.
	 * @return array[] Up to two tables.
	 */
	private static function mover_tables( array $rows, $type ) {
		$moved = array();

		foreach ( $rows as $row ) {
			if ( null !== $row['delta'] && $row['cur'] !== $row['prev'] ) {
				$row['diff'] = $row['cur'] - $row['prev'];
				$moved[]     = $row;
			}
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === $type;
		$head     = array(
			$is_theme ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
			__( 'Downloads', 'contributor-resume' ),
			__( 'Change', 'contributor-resume' ),
		);
		$tables   = array();

		foreach ( array( 'rises', 'falls' ) as $which ) {
			$list = array_values(
				array_filter(
					$moved,
					function ( $row ) use ( $which ) {
						return 'rises' === $which ? $row['diff'] > 0 : $row['diff'] < 0;
					}
				)
			);

			usort(
				$list,
				function ( $a, $b ) use ( $which ) {
					return 'rises' === $which ? $b['diff'] <=> $a['diff'] : $a['diff'] <=> $b['diff'];
				}
			);

			$rows_out = array();

			foreach ( array_slice( $list, 0, self::MOVERS ) as $row ) {
				$up         = $row['diff'] > 0;
				$rows_out[] = array(
					array(
						'text' => $row['name'],
						'url'  => self::org_url( $type, $row['slug'] ),
					),
					array(
						'text' => number_format_i18n( $row['cur'] ),
						'num'  => true,
					),
					array(
						'text' => ( $up ? '▲ +' : '▼ −' ) . number_format_i18n( abs( $row['diff'] ) ) . ' (' . Cresume_Stats_Query::signed_percent( $row['delta'] ) . ')',
						'dir'  => $up ? 'up' : 'down',
						'num'  => true,
					),
				);
			}

			if ( $rows_out ) {
				$tables[] = array(
					'title' => 'rises' === $which ? __( 'Biggest gains in downloads', 'contributor-resume' ) : __( 'Biggest drops in downloads', 'contributor-resume' ),
					'head'  => $head,
					'rows'  => $rows_out,
				);
			}
		}

		return $tables;
	}

	/**
	 * The biggest changes of position of the search keywords over the period.
	 *
	 * @param array[] $searches Rankings of the type in scope (Cresume_Stats_Query::rankings()).
	 * @param array   $items    Items in scope.
	 * @param int     $type     Type constant.
	 * @return array|null
	 */
	private static function position_table( array $searches, array $items, $type ) {
		$moved = array();

		foreach ( $searches as $row ) {
			if ( ! empty( $row['change'] ) ) {
				$moved[] = $row;
			}
		}

		usort(
			$moved,
			function ( $a, $b ) {
				return abs( $b['change'] ) <=> abs( $a['change'] );
			}
		);

		$rows = array();

		foreach ( array_slice( $moved, 0, self::MOVERS ) as $row ) {
			$up     = $row['change'] > 0;
			$rows[] = array(
				array( 'text' => self::plain( $row['label'] ) ),
				array( 'text' => self::plain( Cresume_Stats_Query::short_name( $items[ $row['item_id'] ]['name'] ) ) ),
				array(
					'text' => ( $up ? '▲ ' : '▼ ' ) . number_format_i18n( abs( $row['change'] ) ) . ' (#' . (int) $row['before'] . ' → #' . (int) $row['position'] . ')',
					'dir'  => $up ? 'up' : 'down',
					'num'  => true,
				),
			);
		}

		if ( ! $rows ) {
			return null;
		}

		return array(
			'title' => __( 'Biggest changes in search positions', 'contributor-resume' ),
			'head'  => array(
				__( 'Keyword', 'contributor-resume' ),
				Cresume_Stats_Store::TYPE_THEME === $type ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
				__( 'Change', 'contributor-resume' ),
			),
			'rows'  => $rows,
		);
	}

	/**
	 * «▲ +12%» for a change, «0%» when it is nothing, '' when there is none.
	 *
	 * @param float|null $delta Change in %.
	 * @return string
	 */
	private static function delta_text( $delta ) {
		if ( null === $delta ) {
			return '';
		}

		if ( abs( $delta ) < 0.05 ) {
			return '0%';
		}

		return ( $delta > 0 ? '▲ ' : '▼ ' ) . Cresume_Stats_Query::signed_percent( $delta );
	}

	/**
	 * Direction of a change: up, down or none.
	 *
	 * @param float|null $delta Change in %.
	 * @return string
	 */
	private static function delta_dir( $delta ) {
		if ( null === $delta || abs( $delta ) < 0.05 ) {
			return '';
		}

		return $delta > 0 ? 'up' : 'down';
	}

	/*
	 * Model: alerts.
	 */

	/**
	 * The lines of the alerts, most important first: what moves the rank of a
	 * keyword by a lot, who overtook whom, and the rest; the topics that are
	 * rare by nature (reviews, rating, support, downloads, installs and
	 * compatibility) are never pushed out by the many lines of positions.
	 *
	 * @param array[] $events Events to tell.
	 * @param array   $items  Items in scope: id => name, slug, type.
	 * @return array[] topic, rank, tie, index, dir, text, url and link.
	 */
	private static function alert_lines( array $events, array $items ) {
		$keywords = null;
		$linked   = array();
		$lines    = array();
		$compat   = array();

		foreach ( $events as $index => $event ) {
			if ( ! isset( $items[ $event['item_id'] ] ) ) {
				continue;
			}

			$item = $items[ $event['item_id'] ];

			if ( in_array( $event['topic'], array( 'searches', 'tags' ), true ) || ( 'competitors' === $event['topic'] && $event['keyword_id'] ) ) {
				if ( null === $keywords ) {
					$keywords = self::keyword_labels();
					$linked   = Cresume_Stats_Store::linked_pairs();
				}

				// A position is told only while its keyword is attached to its item,
				// as in the panel. The pair can be detached after the event was
				// stored, and 1.5.0 stored events for every tracked item a listing
				// showed, attached or not.
				if ( ! isset( $linked[ $event['keyword_id'] ][ $event['item_id'] ] ) ) {
					continue;
				}
			}

			if ( 'compatibility' === $event['topic'] ) {
				if ( 'behind' === $event['code'] && isset( $event['data']['wp'] ) && is_scalar( $event['data']['wp'] ) ) {
					$version = self::plain( (string) $event['data']['wp'] );

					if ( ! isset( $compat[ $version ] ) ) {
						$compat[ $version ] = array(
							'index' => $index,
							'names' => array(),
						);
					}

					$compat[ $version ]['names'][] = $item['name'];
				}

				continue;
			}

			$line = self::line( $event, $item, (array) $keywords );

			if ( $line ) {
				$line['index'] = $index;
				$lines[]       = $line;
			}
		}

		// Plugins that are behind the new WordPress go in one line each version.
		foreach ( $compat as $version => $group ) {
			$lines[] = array(
				'topic' => 'compatibility',
				'rank'  => 0,
				'tie'   => 0,
				'index' => $group['index'],
				'dir'   => 'warn',
				'text'  => sprintf(
					/* translators: 1: number of plugins, 2: WordPress version, 3: names of the plugins */
					_n( '%1$d plugin not tested with WordPress %2$s: %3$s', '%1$d plugins not tested with WordPress %2$s: %3$s', count( $group['names'] ), 'contributor-resume' ),
					count( $group['names'] ),
					$version,
					implode( ', ', $group['names'] )
				),
				'url'   => '',
				'link'  => '',
			);
		}

		usort(
			$lines,
			function ( $a, $b ) {
				return array( $a['rank'], $a['tie'], $a['index'] ) <=> array( $b['rank'], $b['tie'], $b['index'] );
			}
		);

		return $lines;
	}

	/**
	 * The line of one event for the Alerts view of the Stats screen: the words
	 * of the emails, one event at a time. Unlike the emails, a change of
	 * compatibility is told per plugin there, not grouped by WordPress version.
	 *
	 * The text and the data inside it are plain strings, not HTML: whoever
	 * prints them escapes them. The URL, when there is one, is already one of
	 * the classes the emails link to.
	 *
	 * @param array $event    Event (Cresume_Stats_Store::events_page()).
	 * @param array $item     name, slug and type of its item.
	 * @param array $keywords Labels of the keywords, by id (keyword_labels()).
	 * @return array|null topic, dir, text, url and link; null when the event says nothing
	 *                    (a code this version does not know).
	 */
	public static function event_line( array $event, array $item, array $keywords ) {
		if ( 'compatibility' === $event['topic'] ) {
			if ( 'behind' !== $event['code'] || ! isset( $event['data']['wp'] ) || ! is_scalar( $event['data']['wp'] ) ) {
				return null;
			}

			return array(
				'topic' => 'compatibility',
				'rank'  => 0,
				'tie'   => 0,
				'dir'   => 'warn',
				/* translators: 1: plugin name, 2: WordPress version */
				'text'  => sprintf( __( '%1$s: not tested with WordPress %2$s', 'contributor-resume' ), $item['name'], self::plain( (string) $event['data']['wp'] ) ),
				'url'   => '',
				'link'  => '',
			);
		}

		return self::line( $event, $item, $keywords );
	}

	/**
	 * Labels of the keywords that are followed, by id.
	 *
	 * @return array id => label.
	 */
	public static function keyword_labels() {
		$labels = array();

		foreach ( array( Cresume_Stats_Store::KIND_SEARCH, Cresume_Stats_Store::KIND_TAG ) as $kind ) {
			foreach ( Cresume_Stats_Store::active_keywords( $kind ) as $keyword ) {
				$labels[ (int) $keyword->id ] = self::plain( $keyword->label );
			}
		}

		return $labels;
	}

	/**
	 * Group lines by topic, in the order of the choices of the form.
	 *
	 * @param array[] $lines Lines (see alert_lines()).
	 * @return array[] title and lines of each topic that has some.
	 */
	private static function groups( array $lines ) {
		$titles = array(
			'downloads'     => __( 'Downloads', 'contributor-resume' ),
			'installs'      => __( 'Active installs', 'contributor-resume' ),
			'searches'      => __( 'Search positions', 'contributor-resume' ),
			'tags'          => __( 'Tag pages', 'contributor-resume' ),
			'reviews'       => __( 'Reviews', 'contributor-resume' ),
			'rating'        => __( 'Rating', 'contributor-resume' ),
			'support'       => __( 'Support', 'contributor-resume' ),
			'compatibility' => __( 'Compatibility', 'contributor-resume' ),
			'competitors'   => __( 'Competitors', 'contributor-resume' ),
		);
		$labels = array(
			'forum'  => __( 'Open threads', 'contributor-resume' ),
			'review' => __( 'Read review', 'contributor-resume' ),
			'org'    => __( 'View on WordPress.org', 'contributor-resume' ),
		);
		$groups = array();

		foreach ( Cresume_Stats_Events::TOPICS as $topic ) {
			$in = array();

			foreach ( $lines as $line ) {
				if ( $line['topic'] === $topic ) {
					$in[] = array(
						'dir'   => $line['dir'],
						'text'  => $line['text'],
						'url'   => $line['url'],
						'label' => isset( $labels[ $line['link'] ] ) ? $labels[ $line['link'] ] : '',
					);
				}
			}

			if ( $in ) {
				$groups[] = array(
					'title' => $titles[ $topic ],
					'lines' => $in,
				);
			}
		}

		return $groups;
	}

	/**
	 * The line of one event, or null when it says nothing (an unknown code, or a
	 * keyword that is no longer followed).
	 *
	 * @param array $event    Event.
	 * @param array $item     name, slug and type of its item.
	 * @param array $keywords Labels of the keywords, by id.
	 * @return array|null
	 */
	private static function line( array $event, array $item, array $keywords ) {
		$data = $event['data'];
		$code = (string) $event['code'];
		$name = $item['name'];
		$line = array(
			'topic' => $event['topic'],
			'rank'  => 0,
			'tie'   => 0,
			'dir'   => '',
			'text'  => '',
			'url'   => '',
			'link'  => '',
		);

		switch ( $event['topic'] ) {
			case 'installs':
				$from = number_format_i18n( self::number( $data, 'from' ) ) . '+';
				$to   = number_format_i18n( self::number( $data, 'to' ) ) . '+';

				if ( 'up' === $code ) {
					/* translators: 1: plugin name, 2: active installs before, 3: active installs now */
					$line['text'] = sprintf( __( '%1$s: active installs up from %2$s to %3$s', 'contributor-resume' ), $name, $from, $to );
				} elseif ( 'down' === $code ) {
					/* translators: 1: plugin name, 2: active installs before, 3: active installs now */
					$line['text'] = sprintf( __( '%1$s: active installs down from %2$s to %3$s', 'contributor-resume' ), $name, $from, $to );
				} else {
					return null;
				}

				$line['dir']  = $code;
				$line['text'] = self::with_since( $line['text'], $event, 2 );

				return $line;

			case 'rating':
				$from = number_format_i18n( isset( $data['from'] ) && is_numeric( $data['from'] ) ? (float) $data['from'] : 0.0, 1 );
				$to   = number_format_i18n( isset( $data['to'] ) && is_numeric( $data['to'] ) ? (float) $data['to'] : 0.0, 1 );

				if ( 'up' === $code ) {
					/* translators: 1: plugin name, 2: average rating before, 3: average rating now */
					$line['text'] = sprintf( __( '%1$s: average rating up from %2$s to %3$s', 'contributor-resume' ), $name, $from, $to );
				} elseif ( 'down' === $code ) {
					/* translators: 1: plugin name, 2: average rating before, 3: average rating now */
					$line['text'] = sprintf( __( '%1$s: average rating down from %2$s to %3$s', 'contributor-resume' ), $name, $from, $to );
				} else {
					return null;
				}

				$line['dir']  = $code;
				$line['text'] = self::with_since( $line['text'], $event, 2 );

				return $line;

			case 'support':
				if ( 'up' !== $code ) {
					return null;
				}

				$now = self::number( $data, 'to' );

				$line['dir']  = 'warn';
				$line['text'] = sprintf(
					/* translators: 1: plugin name, 2: open support threads now, 3: open support threads before */
					_n( '%1$s: %2$d open support thread (was %3$d)', '%1$s: %2$d open support threads (was %3$d)', $now, 'contributor-resume' ),
					$name,
					$now,
					self::number( $data, 'from' )
				);
				$line['text'] = self::with_since( $line['text'], $event, 2 );
				$line['url']  = self::forum_url( $item['type'], $item['slug'] );
				$line['link'] = 'forum';

				return $line;

			case 'downloads':
				if ( ! in_array( $code, array( 'up', 'down' ), true ) ) {
					return null;
				}

				$delta = number_format_i18n( abs( self::number( $data, 'delta' ) ) ) . '%';
				$cur   = number_format_i18n( self::number( $data, 'cur' ) );
				$prev  = number_format_i18n( self::number( $data, 'prev' ) );
				$span  = Cresume_Stats_Query::period_label( 7 );

				if ( 'up' === $code ) {
					/* translators: 1: plugin name, 2: change in %, 3: period, e.g. "7 days", 4: downloads in the period, 5: downloads in the one before */
					$line['text'] = sprintf( __( '%1$s: downloads up %2$s in the last %3$s (%4$s against %5$s before)', 'contributor-resume' ), $name, $delta, $span, $cur, $prev );
				} else {
					/* translators: 1: plugin name, 2: change in %, 3: period, e.g. "7 days", 4: downloads in the period, 5: downloads in the one before */
					$line['text'] = sprintf( __( '%1$s: downloads down %2$s in the last %3$s (%4$s against %5$s before)', 'contributor-resume' ), $name, $delta, $span, $cur, $prev );
				}

				if ( isset( $data['release'][0], $data['release'][1] ) && is_scalar( $data['release'][0] ) && is_scalar( $data['release'][1] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['release'][0] ) ) {
					/* translators: 1: version, 2: date */
					$line['text'] .= ' ' . sprintf( __( 'Includes the %1$s release (%2$s).', 'contributor-resume' ), self::plain( (string) $data['release'][1] ), Cresume_Stats_Query::date( (string) $data['release'][0] ) );
				}

				$line['dir'] = $code;

				return $line;

			case 'reviews':
				$stars = min( 5, max( 0, self::number( $data, 'stars' ) ) );
				$title = ( isset( $data['title'] ) && is_scalar( $data['title'] ) && '' !== trim( (string) $data['title'] ) ) ? self::plain( (string) $data['title'] ) : __( '(no title)', 'contributor-resume' );
				$link  = ( isset( $data['link'] ) && is_string( $data['link'] ) ) ? $data['link'] : '';

				$line['dir']  = $stars <= 2 ? 'warn' : '';
				$line['text'] = sprintf(
					/* translators: 1: plugin name, 2: stars, 3: title of the review */
					_n( '%1$s: new %2$d-star review: “%3$s”', '%1$s: new %2$d-star review: “%3$s”', $stars, 'contributor-resume' ),
					$name,
					$stars,
					$title
				);

				if ( 0 === strpos( $link, 'https://wordpress.org/support/topic/' ) ) {
					$line['url']  = $link;
					$line['link'] = 'review';
				}

				return $line;

			case 'searches':
			case 'tags':
				if ( ! isset( $keywords[ $event['keyword_id'] ] ) ) {
					return null;
				}

				return self::position_line( $event, $item, $keywords[ $event['keyword_id'] ], $line );

			case 'competitors':
				return self::rival_line( $event, $item, $keywords, $line );
		}

		return null;
	}

	/**
	 * The line of a competitor alert (1.6.0). The name, the slug, the versions
	 * and the reason come from WordPress.org through the collection: they are
	 * text of other people, plain here and escaped by whoever prints the line.
	 * Every line says whose competitor it is.
	 *
	 * @param array $event    Event.
	 * @param array $item     name, slug and type of the own item.
	 * @param array $keywords Labels of the keywords, by id.
	 * @param array $line     The line, with its topic.
	 * @return array|null
	 */
	private static function rival_line( array $event, array $item, array $keywords, array $line ) {
		$code = Cresume_Stats_Events::rival_code( (string) $event['code'] );

		if ( ! $code ) {
			return null;
		}

		$data  = $event['data'];
		$own   = $item['name'];
		$slug  = ( isset( $data['slug'] ) && is_scalar( $data['slug'] ) ) ? (string) $data['slug'] : '';
		$rival = ( isset( $data['name'] ) && is_scalar( $data['name'] ) ) ? self::plain( Cresume_Stats_Query::short_name( (string) $data['name'] ) ) : '';
		$rival = '' !== $rival ? $rival : self::plain( $slug );
		$label = '';

		if ( '' === $rival ) {
			return null;
		}

		if ( $event['keyword_id'] ) {
			if ( ! isset( $keywords[ $event['keyword_id'] ] ) ) {
				return null;
			}

			$label = $keywords[ $event['keyword_id'] ];
		}

		$to   = self::number( $data, 'to' );
		$rto  = self::number( $data, 'rto' );
		$text = '';
		$dir  = '';
		$rank = 0;
		$gap  = 2;

		switch ( $code[0] ) {
			case 'passed':
				$dir  = 'down';
				$rank = 1;
				/* translators: 1: search keyword or tag, 2: competitor, 3: your plugin, 4: place of the competitor, 5: place of your plugin */
				$text = sprintf( __( '“%1$s”: %2$s passed %3$s (they are #%4$d, you are #%5$d)', 'contributor-resume' ), $label, $rival, $own, $rto, $to );

				$line['lead'] = true;
				break;

			case 'behind':
				$dir  = 'up';
				$rank = 1;

				if ( $rto > 0 ) {
					/* translators: 1: search keyword or tag, 2: your plugin, 3: competitor, 4: place of your plugin, 5: place of the competitor */
					$text = sprintf( __( '“%1$s”: %2$s passed %3$s (you are #%4$d, they are #%5$d)', 'contributor-resume' ), $label, $own, $rival, $to, $rto );
				} else {
					/* translators: 1: search keyword or tag, 2: your plugin, 3: competitor, 4: place of your plugin */
					$text = sprintf( __( '“%1$s”: %2$s passed %3$s, which left the first 100 (you are #%4$d)', 'contributor-resume' ), $label, $own, $rival, $to );
				}
				break;

			case 'top10in':
				$dir  = 'warn';
				$rank = 2;
				/* translators: 1: search keyword, 2: competitor, 3: your plugin, 4: place of the competitor */
				$text = sprintf( __( '“%1$s”: %2$s, a competitor of %3$s, entered the top 10 at #%4$d', 'contributor-resume' ), $label, $rival, $own, $rto );
				break;

			case 'top10out':
				$dir  = 'up';
				$rank = 2;

				if ( $rto > 0 ) {
					/* translators: 1: search keyword, 2: competitor, 3: your plugin, 4: place of the competitor */
					$text = sprintf( __( '“%1$s”: %2$s, a competitor of %3$s, left the top 10, now at #%4$d', 'contributor-resume' ), $label, $rival, $own, $rto );
				} else {
					/* translators: 1: search keyword, 2: competitor, 3: your plugin */
					$text = sprintf( __( '“%1$s”: %2$s, a competitor of %3$s, left the top 10 and the first 100', 'contributor-resume' ), $label, $rival, $own );
				}
				break;

			case 'ranks':
				$dir  = 'warn';
				$rank = 2;
				/* translators: 1: search keyword or tag, 2: competitor, 3: your plugin, 4: place of the competitor */
				$text = sprintf( __( '“%1$s”: %2$s, a competitor of %3$s, now ranks at #%4$d', 'contributor-resume' ), $label, $rival, $own, $rto );
				break;

			case 'release':
				$from = ( isset( $data['from'] ) && is_scalar( $data['from'] ) ) ? self::plain( (string) $data['from'] ) : '';
				$new  = ( isset( $data['to'] ) && is_scalar( $data['to'] ) ) ? self::plain( (string) $data['to'] ) : '';

				if ( '' === $new ) {
					return null;
				}

				/* translators: 1: competitor, 2: your plugin, 3: version now, 4: version before */
				$text = sprintf( __( '%1$s, a competitor of %2$s, released version %3$s (was %4$s)', 'contributor-resume' ), $rival, $own, $new, '' !== $from ? $from : '?' );
				break;

			case 'tested':
				$theirs = ( isset( $data['theirs'] ) && is_scalar( $data['theirs'] ) ) ? self::plain( (string) $data['theirs'] ) : '';
				$yours  = ( isset( $data['yours'] ) && is_scalar( $data['yours'] ) ) ? self::plain( (string) $data['yours'] ) : '';

				if ( '' === $theirs ) {
					return null;
				}

				$dir = 'warn';
				/* translators: 1: competitor, 2: your plugin, 3: its Tested up to, 4: yours */
				$text = sprintf( __( '%1$s, a competitor of %2$s, is tested up to WordPress %3$s (%2$s: %4$s)', 'contributor-resume' ), $rival, $own, $theirs, '' !== $yours ? $yours : '?' );

				$line['lead'] = true;
				break;

			case 'tier':
				$from = number_format_i18n( self::number( $data, 'from' ) ) . '+';
				$now  = number_format_i18n( $to ) . '+';

				if ( $to > self::number( $data, 'from' ) ) {
					/* translators: 1: competitor, 2: your plugin, 3: active installs before, 4: active installs now */
					$text = sprintf( __( '%1$s, a competitor of %2$s: active installs up from %3$s to %4$s', 'contributor-resume' ), $rival, $own, $from, $now );
				} else {
					/* translators: 1: competitor, 2: your plugin, 3: active installs before, 4: active installs now */
					$text = sprintf( __( '%1$s, a competitor of %2$s: active installs down from %3$s to %4$s', 'contributor-resume' ), $rival, $own, $from, $now );
				}
				break;

			case 'rating':
				$from = isset( $data['from'] ) && is_numeric( $data['from'] ) ? (float) $data['from'] : 0.0;
				$now  = isset( $data['to'] ) && is_numeric( $data['to'] ) ? (float) $data['to'] : 0.0;

				if ( $now > $from ) {
					/* translators: 1: competitor, 2: your plugin, 3: average rating before, 4: average rating now */
					$text = sprintf( __( '%1$s, a competitor of %2$s: average rating up from %3$s to %4$s', 'contributor-resume' ), $rival, $own, number_format_i18n( $from, 1 ), number_format_i18n( $now, 1 ) );
				} else {
					/* translators: 1: competitor, 2: your plugin, 3: average rating before, 4: average rating now */
					$text = sprintf( __( '%1$s, a competitor of %2$s: average rating down from %3$s to %4$s', 'contributor-resume' ), $rival, $own, number_format_i18n( $from, 1 ), number_format_i18n( $now, 1 ) );
				}
				break;

			case 'spike':
				$dir = 'warn';
				/* translators: 1: competitor, 2: your plugin, 3: change in %, 4: period, e.g. "7 days" */
				$text = sprintf( __( '%1$s, a competitor of %2$s: downloads up %3$s in the last %4$s, with no new version', 'contributor-resume' ), $rival, $own, number_format_i18n( self::number( $data, 'pct' ) ) . '%', Cresume_Stats_Query::period_label( Cresume_Stats_Events::SPIKE_DAYS ) );
				break;

			case 'stale':
				$months = self::number( $data, 'months' );

				if ( $months < 1 ) {
					return null;
				}

				$dir = 'up';
				/* translators: 1: competitor, 2: your plugin, 3: months */
				$text = sprintf( _n( '%1$s, a competitor of %2$s, has not been updated for %3$d month', '%1$s, a competitor of %2$s, has not been updated for %3$d months', $months, 'contributor-resume' ), $rival, $own, $months );
				break;

			case 'closed':
				$on     = ( isset( $data['on'] ) && is_string( $data['on'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data['on'] ) ) ? $data['on'] : '';
				$reason = Cresume_Stats_Rivals::reason_label( ( isset( $data['reason'] ) && is_scalar( $data['reason'] ) ) ? (string) $data['reason'] : '' );
				$dir    = 'up';

				if ( '' !== $on ) {
					/* translators: 1: competitor, 2: your plugin, 3: date, 4: reason */
					$text = sprintf( __( '%1$s, a competitor of %2$s, was closed on WordPress.org on %3$s: %4$s', 'contributor-resume' ), $rival, $own, Cresume_Stats_Query::date( $on ), $reason );
				} else {
					/* translators: 1: competitor, 2: your plugin, 3: reason */
					$text = sprintf( __( '%1$s, a competitor of %2$s, was closed on WordPress.org: %3$s', 'contributor-resume' ), $rival, $own, $reason );
				}

				$line['lead'] = true;
				break;

			default:
				return null;
		}

		if ( 1 === preg_match( '/^[a-z0-9][a-z0-9._-]*$/i', $slug ) ) {
			$line['url']  = self::org_url( $item['type'], $slug );
			$line['link'] = 'org';
		}

		$line['dir']  = $dir;
		$line['rank'] = $rank;
		$line['text'] = in_array( $code[0], array( 'stale', 'closed', 'tested', 'spike' ), true ) ? $text : self::with_since( $text, $event, $gap );

		return $line;
	}

	/**
	 * The line of a change of position in a search or a tag page.
	 *
	 * @param array  $event Event.
	 * @param array  $item  name, slug and type of its item.
	 * @param string $label Keyword.
	 * @param array  $line  The line, with its topic.
	 * @return array|null
	 */
	private static function position_line( array $event, array $item, $label, array $line ) {
		$data   = $event['data'];
		$code   = (string) $event['code'];
		$is_tag = 'tags' === $event['topic'];
		$name   = $item['name'];
		$from   = self::number( $data, 'from' );
		$to     = self::number( $data, 'to' );
		$text   = '';
		$dir    = '';
		$rank   = 1;

		// Leaving the first 100 reads the same whatever the first rule was.
		if ( 0 === $to && in_array( $code, array( 'top10_out', 'page1_out', 'first_out' ), true ) ) {
			$code = 'listed_out';
		}

		switch ( $code ) {
			case 'first_in':
				$dir = 'up';

				if ( $from > 0 ) {
					/* translators: 1: search keyword, 2: plugin name, 3: position before */
					$text = sprintf( __( '“%1$s”: %2$s is now #1 (was #%3$d)', 'contributor-resume' ), $label, $name, $from );
				} else {
					/* translators: 1: search keyword, 2: plugin name */
					$text = sprintf( __( '“%1$s”: %2$s is now #1 (was not in the first 100)', 'contributor-resume' ), $label, $name );
				}
				break;

			case 'first_out':
				$dir = 'down';
				/* translators: 1: search keyword, 2: plugin name, 3: position now */
				$text = sprintf( __( '“%1$s”: %2$s is no longer #1, now at #%3$d', 'contributor-resume' ), $label, $name, $to );
				break;

			case 'top10_in':
				$dir = 'up';

				if ( $from > 0 ) {
					/* translators: 1: search keyword, 2: plugin name, 3: position now, 4: position before */
					$text = sprintf( __( '“%1$s”: %2$s entered the top 10 at #%3$d (was #%4$d)', 'contributor-resume' ), $label, $name, $to, $from );
				} else {
					/* translators: 1: search keyword, 2: plugin name, 3: position now */
					$text = sprintf( __( '“%1$s”: %2$s entered the top 10 at #%3$d (was not in the first 100)', 'contributor-resume' ), $label, $name, $to );
				}
				break;

			case 'top10_out':
				$dir = 'down';
				/* translators: 1: search keyword, 2: plugin name, 3: position now, 4: position before */
				$text = sprintf( __( '“%1$s”: %2$s left the top 10, now at #%3$d (was #%4$d)', 'contributor-resume' ), $label, $name, $to, $from );
				break;

			case 'listed_in':
				$dir  = 'up';
				$rank = 2;

				if ( $is_tag ) {
					/* translators: 1: tag, 2: plugin name, 3: position now */
					$text = sprintf( __( '“%1$s” tag: %2$s entered the first 100, at #%3$d', 'contributor-resume' ), $label, $name, $to );
				} else {
					/* translators: 1: search keyword, 2: plugin name, 3: position now */
					$text = sprintf( __( '“%1$s”: %2$s entered the first 100, at #%3$d', 'contributor-resume' ), $label, $name, $to );
				}
				break;

			case 'listed_out':
				$dir  = 'down';
				$rank = 2;

				if ( $is_tag ) {
					/* translators: 1: tag, 2: plugin name, 3: position before */
					$text = sprintf( __( '“%1$s” tag: %2$s is no longer in the first 100 (was #%3$d)', 'contributor-resume' ), $label, $name, $from );
				} else {
					/* translators: 1: search keyword, 2: plugin name, 3: position before */
					$text = sprintf( __( '“%1$s”: %2$s is no longer in the first 100 (was #%3$d)', 'contributor-resume' ), $label, $name, $from );
				}
				break;

			case 'page1_in':
				$dir = 'up';
				/* translators: 1: tag, 2: plugin name, 3: position now */
				$text = sprintf( __( '“%1$s” tag: %2$s is now on page one, at #%3$d', 'contributor-resume' ), $label, $name, $to );
				break;

			case 'page1_out':
				$dir = 'down';
				/* translators: 1: tag, 2: plugin name, 3: position now */
				$text = sprintf( __( '“%1$s” tag: %2$s is no longer on page one, now at #%3$d', 'contributor-resume' ), $label, $name, $to );
				break;

			case 'page_up':
			case 'page_down':
				$dir  = 'page_up' === $code ? 'up' : 'down';
				$rank = 2;
				$page = (int) ceil( $to / Cresume_Stats_Events::TAG_PAGE );

				if ( 'page_up' === $code ) {
					/* translators: 1: tag, 2: plugin name, 3: page now, 4: position now */
					$text = sprintf( __( '“%1$s” tag: %2$s moved up to page %3$d, at #%4$d', 'contributor-resume' ), $label, $name, $page, $to );
				} else {
					/* translators: 1: tag, 2: plugin name, 3: page now, 4: position now */
					$text = sprintf( __( '“%1$s” tag: %2$s moved down to page %3$d, at #%4$d', 'contributor-resume' ), $label, $name, $page, $to );
				}
				break;

			case 'up':
			case 'down':
				$dir         = $code;
				$rank        = 3;
				$places      = abs( $to - $from );
				$line['tie'] = -$places;

				if ( $is_tag && 'up' === $code ) {
					/* translators: 1: tag, 2: plugin name, 3: places, 4: position now */
					$text = sprintf( _n( '“%1$s” tag: %2$s is up %3$d place to #%4$d', '“%1$s” tag: %2$s is up %3$d places to #%4$d', $places, 'contributor-resume' ), $label, $name, $places, $to );
				} elseif ( $is_tag ) {
					/* translators: 1: tag, 2: plugin name, 3: places, 4: position now */
					$text = sprintf( _n( '“%1$s” tag: %2$s is down %3$d place to #%4$d', '“%1$s” tag: %2$s is down %3$d places to #%4$d', $places, 'contributor-resume' ), $label, $name, $places, $to );
				} elseif ( 'up' === $code ) {
					/* translators: 1: search keyword, 2: plugin name, 3: places, 4: position now */
					$text = sprintf( _n( '“%1$s”: %2$s is up %3$d place to #%4$d', '“%1$s”: %2$s is up %3$d places to #%4$d', $places, 'contributor-resume' ), $label, $name, $places, $to );
				} else {
					/* translators: 1: search keyword, 2: plugin name, 3: places, 4: position now */
					$text = sprintf( _n( '“%1$s”: %2$s is down %3$d place to #%4$d', '“%1$s”: %2$s is down %3$d places to #%4$d', $places, 'contributor-resume' ), $label, $name, $places, $to );
				}
				break;

			case 'overtaken':
			case 'overtook':
				$other = ( isset( $data['slug'] ) && is_scalar( $data['slug'] ) ) ? self::plain( (string) $data['slug'] ) : '';
				$pos   = self::number( $data, 'pos' );

				if ( '' === $other ) {
					return null;
				}

				if ( 'overtaken' === $code ) {
					$dir = 'down';

					if ( $is_tag ) {
						/* translators: 1: tag, 2: slug of the other plugin, 3: plugin name, 4: position of the other plugin, 5: position of the plugin */
						$text = sprintf( __( '“%1$s” tag: %2$s overtook %3$s (they are #%4$d, you are #%5$d)', 'contributor-resume' ), $label, $other, $name, $pos, $to );
					} else {
						/* translators: 1: search keyword, 2: slug of the other plugin, 3: plugin name, 4: position of the other plugin, 5: position of the plugin */
						$text = sprintf( __( '“%1$s”: %2$s overtook %3$s (they are #%4$d, you are #%5$d)', 'contributor-resume' ), $label, $other, $name, $pos, $to );
					}
				} else {
					$dir = 'up';

					if ( $is_tag ) {
						/* translators: 1: tag, 2: plugin name, 3: slug of the other plugin, 4: position of the plugin, 5: position of the other plugin */
						$text = sprintf( __( '“%1$s” tag: %2$s overtook %3$s (you are #%4$d, they are #%5$d)', 'contributor-resume' ), $label, $name, $other, $to, $pos );
					} else {
						/* translators: 1: search keyword, 2: plugin name, 3: slug of the other plugin, 4: position of the plugin, 5: position of the other plugin */
						$text = sprintf( __( '“%1$s”: %2$s overtook %3$s (you are #%4$d, they are #%5$d)', 'contributor-resume' ), $label, $name, $other, $to, $pos );
					}
				}

				if ( 1 === preg_match( '/^[a-z0-9][a-z0-9._-]*$/i', $other ) ) {
					$line['url']  = self::org_url( $item['type'], $other );
					$line['link'] = 'org';
				}
				break;

			default:
				return null;
		}

		$line['dir']  = $dir;
		$line['rank'] = $rank;
		$line['text'] = self::with_since( $text, $event, $is_tag ? 9 : 2 );

		return $line;
	}

	/**
	 * Say which day the figure compared with is from, when it is not recent:
	 * the collection skipped days (or, for a tag page, the week was missed).
	 *
	 * @param string $text    Line.
	 * @param array  $event   Event.
	 * @param int    $max_gap Days that need no mention.
	 * @return string
	 */
	private static function with_since( $text, array $event, $max_gap ) {
		$since = isset( $event['data']['since'] ) ? $event['data']['since'] : '';
		$day   = isset( $event['day'] ) ? $event['day'] : '';

		if ( ! is_string( $since ) || ! is_string( $day ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return $text;
		}

		$gap = ( strtotime( $day . ' 00:00:00 UTC' ) - strtotime( $since . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS;

		if ( $gap <= $max_gap ) {
			return $text;
		}

		/* translators: 1: what happened, 2: the day of the reading it is compared with */
		return sprintf( __( '%1$s (since %2$s)', 'contributor-resume' ), $text, Cresume_Stats_Query::date( $since ) );
	}

	/**
	 * An integer of the data of an event, or 0.
	 *
	 * @param array  $data Data.
	 * @param string $key  Key.
	 * @return int
	 */
	private static function number( array $data, $key ) {
		return ( isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ) ? (int) round( (float) $data[ $key ] ) : 0;
	}

	/*
	 * Subject.
	 */

	/**
	 * The subject: plain text on one line. The name of the site comes
	 * decoded from the entities WordPress saves it with, stripped of tags and
	 * control characters.
	 *
	 * @param string $site  Name of the site.
	 * @param string $title Title of the email.
	 * @param bool   $test  Whether it is a test email.
	 * @return string
	 */
	private static function subject( $site, $title, $test ) {
		$subject = $test
			/* translators: 1: name of the site, 2: title of the email */
			? sprintf( __( '[%1$s] [Test] %2$s', 'contributor-resume' ), $site, $title )
			: sprintf( '[%1$s] %2$s', $site, $title );
		$subject = self::plain( wp_strip_all_tags( $subject ) );

		return mb_substr( $subject, 0, self::SUBJECT_MAX );
	}

	/**
	 * Name of the site as text.
	 *
	 * @return string
	 */
	private static function site_name() {
		return self::plain( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
	}

	/*
	 * Links and text.
	 */

	/**
	 * Text on one line: control characters (line breaks among them) and runs of
	 * blanks become one space. It is NOT an escape: the HTML goes through text().
	 *
	 * @param mixed $value Text.
	 * @return string
	 */
	private static function plain( $value ) {
		$clean = preg_replace( '/[\x00-\x1f\x7f\s]+/u', ' ', (string) $value );

		return trim( null === $clean ? '' : $clean );
	}

	/**
	 * Page of a plugin or theme on WordPress.org, or '' without a slug.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function org_url( $type, $slug ) {
		if ( ! is_string( $slug ) || '' === $slug ) {
			return '';
		}

		return ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'https://wordpress.org/themes/' : 'https://wordpress.org/plugins/' ) . rawurlencode( $slug ) . '/';
	}

	/**
	 * Unresolved threads of a plugin or theme in its forum, or '' without a slug.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function forum_url( $type, $slug ) {
		if ( ! is_string( $slug ) || '' === $slug ) {
			return '';
		}

		return 'https://wordpress.org/support/' . ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'theme' : 'plugin' ) . '/' . rawurlencode( $slug ) . '/unresolved/';
	}

	/**
	 * The classes of URL an email may link to: the admin of the site, its home,
	 * the plugin and theme pages of WordPress.org, their forums, and the review
	 * topics of those.
	 *
	 * @return string[] Prefixes.
	 */
	private static function allowed_prefixes() {
		return array(
			admin_url( '' ),
			home_url( '/' ),
			'https://wordpress.org/plugins/',
			'https://wordpress.org/themes/',
			'https://wordpress.org/support/plugin/',
			'https://wordpress.org/support/theme/',
			'https://wordpress.org/support/topic/',
		);
	}

	/**
	 * A URL if it is of one of the allowed classes and has nothing that breaks
	 * out of an attribute, or ''.
	 *
	 * @param mixed $url URL.
	 * @return string
	 */
	private static function safe_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || 1 === preg_match( '/[\x00-\x20\x7f"\'<>\\\\]/', $url ) ) {
			return '';
		}

		foreach ( self::allowed_prefixes() as $prefix ) {
			if ( 0 === strpos( $url, $prefix ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Text for HTML. Every string that reaches the HTML goes through here.
	 *
	 * @param mixed $value Text.
	 * @return string
	 */
	private static function text( $value ) {
		return esc_html( (string) $value );
	}

	/**
	 * A link, or only the text when the URL is not of the allowed classes.
	 * Every link of the HTML goes through here.
	 *
	 * @param string $url   URL.
	 * @param string $label Text.
	 * @return string
	 */
	private static function anchor( $url, $label ) {
		$href = esc_url( self::safe_url( $url ) );

		if ( '' === $href ) {
			return self::text( $label );
		}

		return '<a href="' . $href . '" style="color:' . self::LINK . ';text-decoration:underline;">' . self::text( $label ) . '</a>';
	}

	/**
	 * Colour of a direction.
	 *
	 * @param string $dir up, down, warn or ''.
	 * @return string
	 */
	private static function color( $dir ) {
		$colors = array(
			'up'   => self::UP,
			'down' => self::DOWN,
			'warn' => self::WARN,
		);

		return isset( $colors[ $dir ] ) ? $colors[ $dir ] : self::SOFT;
	}

	/*
	 * HTML.
	 */

	/**
	 * The HTML of the email: tables and inline styles, no images, no external
	 * resources and no scripts. The outer table is the grey of the admin and
	 * the inner one a white sheet of 640 pixels at most.
	 *
	 * @param array $m Model (see build()).
	 * @return string
	 */
	private static function render_html( array $m ) {
		$base = 'font-family:' . self::FONT . ';font-size:14px;line-height:1.5;color:' . self::INK . ';';

		$h  = '<!DOCTYPE html>' . "\n";
		$h .= '<html lang="' . esc_attr( $m['lang'] ) . '" dir="' . ( $m['rtl'] ? 'rtl' : 'ltr' ) . '"><head>';
		$h .= '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
		$h .= '<title>' . self::text( $m['title'] ) . '</title></head>';
		$h .= '<body style="margin:0;padding:0;background:#f0f0f1;">';
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f0f0f1" style="background:#f0f0f1;"><tr><td align="center" style="padding:24px 12px;">';
		$h .= '<table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:640px;background:#ffffff;"><tr><td style="padding:24px;' . $base . '">';

		$h .= '<h1 style="margin:0 0 4px;font-size:20px;line-height:1.3;color:' . self::INK . ';">' . self::text( $m['title'] ) . '</h1>';
		$h .= '<p style="margin:0 0 20px;font-size:13px;color:' . self::SOFT . ';">' . self::text( $m['subtitle'] ) . '</p>';

		if ( $m['notes'] ) {
			$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px;"><tr><td bgcolor="' . self::NOTE . '" style="padding:10px 14px;background:' . self::NOTE . ';border-left:4px solid #dba617;font-size:13px;">';

			foreach ( $m['notes'] as $i => $note ) {
				$h .= '<p style="margin:' . ( $i ? '6px' : '0' ) . ' 0 0;">' . self::text( $note ) . '</p>';
			}

			$h .= '</td></tr></table>';
		}

		$several = count( $m['summaries'] ) > 1;

		foreach ( $m['summaries'] as $section ) {
			if ( $several ) {
				$h .= '<h2 style="margin:24px 0 2px;font-size:17px;line-height:1.3;color:' . self::INK . ';">' . self::text( $section['heading'] ) . '</h2>';
				$h .= '<p style="margin:0 0 8px;font-size:13px;color:' . self::SOFT . ';">' . self::text( $section['covers'] ) . '</p>';
			}

			foreach ( $section['blocks'] as $block ) {
				$h .= self::html_block( $block );
			}
		}

		$h .= self::html_alerts( $m['alerts'], (bool) $m['summaries'] );

		$f  = $m['footer'];
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 0;"><tr><td style="padding:14px 0 0;border-top:1px solid #dcdcde;font-size:12px;line-height:1.6;color:' . self::SOFT . ';">';
		$h .= '<p style="margin:0;">' . self::text( $f['sent'] ) . ' · ' . self::anchor( $f['site_url'], preg_replace( '#^https?://#', '', untrailingslashit( $f['site_url'] ) ) ) . '</p>';
		$h .= '<p style="margin:4px 0 0;">' . self::anchor( $f['open_url'], $f['open'] ) . '</p>';
		$h .= '<p style="margin:4px 0 0;">' . self::anchor( $f['settings_url'], $f['settings'] ) . '</p>';
		$h .= '</td></tr></table>';

		$h .= '</td></tr></table></td></tr></table></body></html>';

		return $h;
	}

	/**
	 * A block of a summary: heading, the row of figures, facts and tables.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	private static function html_block( array $block ) {
		$h = '<h2 style="margin:20px 0 10px;padding:0 0 6px;border-bottom:1px solid #dcdcde;font-size:16px;line-height:1.3;color:' . self::INK . ';">' . self::text( $block['heading'] ) . '</h2>';

		// Four figures in a row on a wide screen, two by two on a narrow one: blocks
		// that sit side by side (inline-block, 25 % wide but never under 132 px)
		// wrap by themselves, which a row of table cells cannot do without media
		// queries (not every client reads them). The figure goes first and its
		// caption below, so the figures line up whatever the length of a caption.
		$h .= '<div style="margin:0 0 8px;">';

		foreach ( $block['figures'] as $figure ) {
			$h .= '<div style="display:inline-block;width:25%;min-width:132px;vertical-align:top;"><div style="padding:0 8px 8px 0;">';
			$h .= '<div style="font-size:20px;font-weight:600;line-height:1.3;color:' . self::INK . ';">' . self::text( $figure['value'] ) . '</div>';
			$h .= '<div style="font-size:12px;line-height:1.4;color:' . self::SOFT . ';">' . self::text( $figure['label'] ) . '</div>';

			if ( '' !== $figure['delta'] || '' !== $figure['sub'] ) {
				$h .= '<div style="font-size:12px;line-height:1.4;color:' . self::SOFT . ';">';

				if ( '' !== $figure['delta'] ) {
					$h .= '<span style="color:' . self::color( $figure['dir'] ) . ';font-weight:600;">' . self::text( $figure['delta'] ) . '</span> ';
				}

				$h .= self::text( $figure['sub'] ) . '</div>';
			}

			$h .= '</div></div>';
		}

		$h .= '</div>';

		foreach ( $block['facts'] as $fact ) {
			$h .= '<p style="margin:4px 0 0;font-size:13px;">' . self::text( $fact ) . '</p>';
		}

		foreach ( $block['tables'] as $table ) {
			$h .= self::html_table( $table );
		}

		if ( ! empty( $block['notes'] ) ) {
			$h .= '<p style="margin:16px 0 4px;font-size:12px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;color:#50575e;">' . self::text( $block['notes']['title'] ) . '</p>';

			foreach ( $block['notes']['lines'] as $note ) {
				$h .= '<p style="margin:4px 0 0;font-size:13px;">' . self::text( $note ) . '</p>';
			}
		}

		return $h;
	}

	/**
	 * A simple table.
	 *
	 * @param array $table title, head (labels) and rows (lists of cells).
	 * @return string
	 */
	private static function html_table( array $table ) {
		$h  = '<p style="margin:16px 0 4px;font-size:12px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;color:#50575e;">' . self::text( $table['title'] ) . '</p>';
		$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>';

		foreach ( $table['head'] as $i => $label ) {
			$h .= '<td style="padding:4px 8px 4px 0;border-bottom:1px solid #dcdcde;font-size:12px;color:' . self::SOFT . ';' . ( $i ? 'text-align:right;' : '' ) . '">' . self::text( $label ) . '</td>';
		}

		$h .= '</tr>';

		foreach ( $table['rows'] as $row ) {
			$h .= '<tr>';

			foreach ( $row as $cell ) {
				$dir     = isset( $cell['dir'] ) ? $cell['dir'] : '';
				$content = ! empty( $cell['url'] ) ? self::anchor( $cell['url'], $cell['text'] ) : self::text( $cell['text'] );

				if ( '' !== $dir ) {
					$content = '<span style="color:' . self::color( $dir ) . ';font-weight:600;">' . $content . '</span>';
				} elseif ( ! empty( $cell['bold'] ) ) {
					$content = '<strong>' . $content . '</strong>';
				}

				$h .= '<td valign="top" style="padding:6px 8px 6px 0;border-top:1px solid ' . self::RULE . ';font-size:13px;' . ( ! empty( $cell['num'] ) ? 'text-align:right;white-space:nowrap;' : 'word-break:break-word;' ) . '">' . $content . '</td>';
			}

			$h .= '</tr>';
		}

		return $h . '</table>';
	}

	/**
	 * The alerts, grouped by topic.
	 *
	 * @param array $alerts      heading, groups, more, empty, open and url.
	 * @param bool  $has_summary Whether the email has a summary (it then says
	 *                           when there are no alerts).
	 * @return string
	 */
	private static function html_alerts( array $alerts, $has_summary ) {
		if ( ! $alerts['groups'] && ! $has_summary ) {
			return '';
		}

		$marks = array(
			'up'   => '▲',
			'down' => '▼',
			'warn' => '!',
		);
		$h     = '<h2 style="margin:24px 0 10px;padding:0 0 6px;border-bottom:1px solid #dcdcde;font-size:16px;line-height:1.3;color:' . self::INK . ';">' . self::text( $alerts['heading'] ) . '</h2>';

		if ( ! $alerts['groups'] ) {
			return $h . '<p style="margin:0;color:' . self::SOFT . ';">' . self::text( $alerts['empty'] ) . '</p>';
		}

		foreach ( $alerts['groups'] as $group ) {
			$h .= '<p style="margin:14px 0 4px;font-size:12px;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;color:#50575e;">' . self::text( $group['title'] ) . '</p>';
			$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">';

			foreach ( $group['lines'] as $line ) {
				$h .= '<tr><td width="22" valign="top" style="padding:5px 0;border-top:1px solid ' . self::RULE . ';font-size:13px;font-weight:700;color:' . self::color( $line['dir'] ) . ';">' . ( isset( $marks[ $line['dir'] ] ) ? $marks[ $line['dir'] ] : '•' ) . '</td>';
				$h .= '<td valign="top" style="padding:5px 0;border-top:1px solid ' . self::RULE . ';font-size:13px;word-break:break-word;">' . self::text( $line['text'] ) . '</td>';
				$h .= '<td align="right" valign="top" style="padding:5px 0 5px 10px;border-top:1px solid ' . self::RULE . ';font-size:12px;white-space:nowrap;">' . ( '' !== $line['url'] ? self::anchor( $line['url'], $line['label'] ) : '' ) . '</td></tr>';
			}

			$h .= '</table>';
		}

		if ( '' !== $alerts['more'] ) {
			$h .= '<p style="margin:10px 0 0;font-size:13px;color:' . self::SOFT . ';">' . self::text( $alerts['more'] ) . ' ' . self::anchor( $alerts['url'], $alerts['open'] ) . '</p>';
		}

		return $h;
	}

	/*
	 * Text.
	 */

	/**
	 * The text part of the email, from the same model as the HTML.
	 *
	 * @param array $m Model (see build()).
	 * @return string
	 */
	private static function render_text( array $m ) {
		$marks = array(
			'up'   => '▲',
			'down' => '▼',
			'warn' => '!',
		);
		$t     = array( self::plain( $m['title'] ), self::plain( $m['subtitle'] ), '' );

		foreach ( $m['notes'] as $note ) {
			$t[] = '! ' . self::plain( $note );
		}

		if ( $m['notes'] ) {
			$t[] = '';
		}

		$several = count( $m['summaries'] ) > 1;

		foreach ( $m['summaries'] as $section ) {
			if ( $several ) {
				$t[] = '== ' . self::plain( $section['heading'] ) . ' (' . self::plain( $section['covers'] ) . ') ==';
				$t[] = '';
			}

			foreach ( $section['blocks'] as $block ) {
				$t[] = self::plain( $block['heading'] );

				foreach ( $block['figures'] as $figure ) {
					$line = '  ' . self::plain( $figure['label'] ) . ': ' . self::plain( $figure['value'] );
					$more = trim( self::plain( $figure['delta'] ) . ' ' . self::plain( $figure['sub'] ) );

					$t[] = '' !== $more ? $line . ' (' . $more . ')' : $line;
				}

				foreach ( $block['facts'] as $fact ) {
					$t[] = '  ' . self::plain( $fact );
				}

				foreach ( $block['tables'] as $table ) {
					$t[] = '';
					$t[] = '  ' . self::plain( $table['title'] );

					foreach ( $table['rows'] as $row ) {
						$cells = array();

						foreach ( $row as $cell ) {
							$cells[] = self::plain( $cell['text'] );
						}

						$t[] = '   - ' . implode( ' · ', $cells );
					}
				}

				if ( ! empty( $block['notes'] ) ) {
					$t[] = '';
					$t[] = '  ' . self::plain( $block['notes']['title'] );

					foreach ( $block['notes']['lines'] as $note ) {
						$t[] = '   - ' . self::plain( $note );
					}
				}

				$t[] = '';
			}
		}

		if ( $m['alerts']['groups'] || $m['summaries'] ) {
			$t[] = self::plain( $m['alerts']['heading'] );

			if ( ! $m['alerts']['groups'] ) {
				$t[] = '  ' . self::plain( $m['alerts']['empty'] );
			}

			foreach ( $m['alerts']['groups'] as $group ) {
				$t[] = '';
				$t[] = '  ' . self::plain( $group['title'] );

				foreach ( $group['lines'] as $line ) {
					$t[] = '   ' . ( isset( $marks[ $line['dir'] ] ) ? $marks[ $line['dir'] ] : '-' ) . ' ' . self::plain( $line['text'] );

					if ( '' !== $line['url'] && '' !== self::safe_url( $line['url'] ) ) {
						$t[] = '     ' . $line['url'];
					}
				}
			}

			if ( '' !== $m['alerts']['more'] ) {
				$t[] = '';
				$t[] = '  ' . self::plain( $m['alerts']['more'] ) . ( '' !== self::safe_url( $m['alerts']['url'] ) ? ' ' . $m['alerts']['url'] : '' );
			}

			$t[] = '';
		}

		$f   = $m['footer'];
		$t[] = '--';
		$t[] = self::plain( $f['sent'] ) . ' (' . ( '' !== self::safe_url( $f['site_url'] ) ? $f['site_url'] : '' ) . ')';
		$t[] = self::plain( $f['open'] ) . ': ' . ( '' !== self::safe_url( $f['open_url'] ) ? $f['open_url'] : '' );
		$t[] = self::plain( $f['settings'] ) . ': ' . ( '' !== self::safe_url( $f['settings_url'] ) ? $f['settings_url'] : '' );

		return implode( "\n", $t ) . "\n";
	}
}
