<?php
/**
 * Stats module: the views of the Stats screen.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview, item and keywords views. Everything is printed here with its
 * escaping at the point of output; the figures come from Cresume_Stats_Query.
 * Names, tags, keyword labels and review titles are text written by other
 * people or typed in the admin, and only ever reach the page through
 * esc_html(), esc_attr() or esc_url().
 */
class Cresume_Stats_View {

	/**
	 * Overview: tiles, downloads chart, notes and the items table.
	 *
	 * @param array[] $items Items of the selected type.
	 * @param array   $state View state.
	 */
	public static function overview( array $items, array $state ) {
		$peek     = ! empty( $state['peek'] );
		$rankings = $peek ? array() : Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_SEARCH, $state['type'], $state['days'] );
		$totals   = Cresume_Stats_Query::totals( $items, $rankings );
		$period   = Cresume_Stats_Query::period_label( $state['days'] );
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $state['type'];

		if ( ! $items ) {
			self::empty_card( $is_theme ? __( 'No themes collected yet.', 'contributor-resume' ) : __( 'No plugins collected yet.', 'contributor-resume' ) );
			return;
		}
		?>
		<div class="cresume-stats-tiles">
			<?php
			self::tile(
				__( 'Active installs', 'contributor-resume' ),
				number_format_i18n( $totals['installs'] ) . '+',
				__( 'Sum of the rounded figures on WordPress.org', 'contributor-resume' )
			);

			self::downloads_tile( $totals, $state['days'] );

			if ( null !== $totals['rating'] ) {
				self::tile(
					__( 'Average rating', 'contributor-resume' ),
					number_format_i18n( $totals['rating'], 2 ) . ' ★',
					/* translators: %s: number of ratings */
					sprintf( _n( 'Weighted by %s rating', 'Weighted by %s ratings', $totals['num_ratings'], 'contributor-resume' ), number_format_i18n( $totals['num_ratings'] ) )
				);
			}

			if ( ! $is_theme && $totals['support_threads'] ) {
				self::tile(
					__( 'Support', 'contributor-resume' ),
					/* translators: 1: resolved threads, 2: total threads */
					sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $totals['support_resolved'] ), number_format_i18n( $totals['support_threads'] ) ),
					__( 'Threads resolved, last two months', 'contributor-resume' ),
					$totals['support_threads'] - $totals['support_resolved']
				);
			}

			if ( $totals['keywords'] ) {
				self::tile(
					_x( 'Search', 'stats tile label: positions in the WordPress.org search', 'contributor-resume' ),
					/* translators: %s: keywords at position 1 */
					sprintf( __( '%s at #1', 'contributor-resume' ), number_format_i18n( $totals['first'] ) ),
					/* translators: 1: keywords in the top 10, 2: tracked keywords */
					sprintf( __( '%1$s in the top 10 · %2$s keywords', 'contributor-resume' ), number_format_i18n( $totals['top10'] ), number_format_i18n( $totals['keywords'] ) )
				);
			}

			// A quick look does not read translations.
			if ( ! $peek ) {
				self::packs_tile( $totals, $items, $is_theme );
			}
			?>
		</div>
		<?php
		self::overview_body( $items, $state, $totals, $period, $is_theme );
	}

	/**
	 * Language packs tile.
	 *
	 * @param array   $totals   Totals.
	 * @param array[] $items    Items.
	 * @param bool    $is_theme Themes.
	 */
	private static function packs_tile( array $totals, array $items, $is_theme ) {
		self::tile(
			__( 'Language packs', 'contributor-resume' ),
			number_format_i18n( $totals['packs'] ),
			$is_theme
				/* translators: %s: number of themes */
				? sprintf( _n( 'Across %s theme', 'Across %s themes', count( $items ), 'contributor-resume' ), number_format_i18n( count( $items ) ) )
				/* translators: %s: number of plugins */
				: sprintf( _n( 'Across %s plugin', 'Across %s plugins', count( $items ), 'contributor-resume' ), number_format_i18n( count( $items ) ) )
		);
	}

	/**
	 * Chart, notes and table of the overview.
	 *
	 * @param array[] $items    Items.
	 * @param array   $state    View state.
	 * @param array   $totals   Totals.
	 * @param string  $period   Period label.
	 * @param bool    $is_theme Themes.
	 */
	private static function overview_body( array $items, array $state, array $totals, $period, $is_theme ) {
		?>
		<div class="cresume-stats-grid cresume-stats-grid--chart">
			<section class="cresume-card cresume-stats-chart-card">
				<h2>
					<?php esc_html_e( 'Downloads per day', 'contributor-resume' ); ?>
					<span class="cresume-stats-sub">
						<?php
						echo esc_html(
							$state['days'] >= 364
								/* translators: %s: period, e.g. "12 months" */
								? sprintf( __( '7-day average · %s', 'contributor-resume' ), $period )
								: $period
						);
						?>
					</span>
				</h2>
				<?php
				Cresume_Stats_Chart::area(
					$totals['series'],
					array(
						/* translators: %s: period, e.g. "30 days" */
						'title'   => sprintf( __( 'Downloads per day of all items, %s', 'contributor-resume' ), $period ),
						'average' => $state['days'] >= 364,
					)
				);
				?>
			</section>

			<section class="cresume-card cresume-stats-alerts-card">
				<div class="cresume-stats-card-head">
					<h2><?php esc_html_e( 'Needs attention', 'contributor-resume' ); ?></h2>
					<?php
					$prefs = Cresume_Stats_Boxes::prefs();

					// A quick look has nothing to configure: it is not your view.
					if ( empty( $state['peek'] ) ) {
						Cresume_Stats_Boxes::form( 'alerts', $prefs );
					}
					?>
				</div>
				<div class="cresume-stats-alerts-scroll">
					<?php
					if ( empty( $state['peek'] ) && ! $prefs['alerts'] ) {
						echo '<p class="description">' . esc_html__( 'No kinds of notes are chosen. Use Configure to pick them.', 'contributor-resume' ) . '</p>';
					} else {
						$topics = empty( $state['peek'] ) ? $prefs['alerts'] : Cresume_Stats_Boxes::TOPICS;
						$last   = empty( $state['peek'] ) ? null : Cresume_Stats_Peek::last_day();

						self::alerts(
							array_values(
								array_filter(
									Cresume_Stats_Query::alerts( $items, $state['type'], $state['days'], $last ),
									function ( $alert ) use ( $topics ) {
										return in_array( $alert['topic'], $topics, true );
									}
								)
							)
						);
					}
					?>
				</div>
			</section>
		</div>

		<section class="cresume-card cresume-stats-table-card">
			<h2>
				<?php
				if ( ! empty( $state['peek'] ) ) {
					$peek = Cresume_Stats_Peek::get();
					echo esc_html(
						$is_theme
							/* translators: %s: WordPress.org username */
							? sprintf( __( 'Themes by @%s', 'contributor-resume' ), $peek ? $peek['username'] : '' )
							/* translators: %s: WordPress.org username */
							: sprintf( __( 'Plugins by @%s', 'contributor-resume' ), $peek ? $peek['username'] : '' )
					);
				} else {
					echo $is_theme ? esc_html__( 'Your themes', 'contributor-resume' ) : esc_html__( 'Your plugins', 'contributor-resume' );
				}
				?>
				<span class="cresume-stats-sub">
					<?php
					/* translators: %s: period, e.g. "30 days" */
					echo esc_html( sprintf( __( 'Downloads and change over %s.', 'contributor-resume' ), $period ) );
					?>
				</span>
			</h2>
			<?php
			$table = new Cresume_Stats_Items_Table( array_values( $items ), $state );
			$table->prepare_items();
			$table->display();
			?>
		</section>
		<?php
	}

	/**
	 * One plugin or theme.
	 *
	 * @param array $item  Item.
	 * @param array $state View state.
	 */
	public static function item( array $item, array $state ) {
		$period   = Cresume_Stats_Query::period_label( $state['days'] );
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $state['type'];
		$readings = array();

		foreach ( Cresume_Stats_Store::readings_of_item( $item['id'] ) as $row ) {
			$readings[ $row->day ] = (int) $row->installs;
		}
		?>
		<div class="cresume-stats-back">
			<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'view' => 'overview' ) ) ); ?>">
				<span aria-hidden="true">←</span>
				<?php echo $is_theme ? esc_html__( 'All themes', 'contributor-resume' ) : esc_html__( 'All plugins', 'contributor-resume' ); ?>
			</a>
			<?php self::item_switcher( $item, $state, $is_theme ); ?>
		</div>

		<header class="cresume-stats-item-head">
			<?php if ( $item['icon'] ) : ?>
				<img src="<?php echo esc_url( $item['icon'] ); ?>" alt="" width="64" height="64" />
			<?php endif; ?>
			<div>
				<h2><?php echo esc_html( $item['name'] ); ?></h2>
				<p class="cresume-stats-sub"><?php echo esc_html( implode( ' · ', self::item_facts( $item ) ) ); ?></p>
				<p class="cresume-stats-links">
					<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'WordPress.org page', 'contributor-resume' ); ?></a>
					<a href="<?php echo esc_url( $item['support_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Support forum', 'contributor-resume' ); ?></a>
					<a href="<?php echo esc_url( $item['support_url'] . 'reviews/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Reviews', 'contributor-resume' ); ?></a>
				</p>
			</div>
		</header>

		<div class="cresume-stats-tiles">
			<?php
			self::tile(
				__( 'Active installs', 'contributor-resume' ),
				null === $item['installs'] ? '—' : number_format_i18n( $item['installs'] ) . '+',
				__( 'Rounded by WordPress.org', 'contributor-resume' )
			);

			self::downloads_tile(
				array(
					'cur'    => $item['cur'],
					'delta'  => $item['delta'],
					'series' => $item['series'],
				),
				$state['days']
			);

			if ( null !== $item['downloaded'] ) {
				self::tile(
					__( 'All-time downloads', 'contributor-resume' ),
					number_format_i18n( $item['downloaded'] ),
					/* translators: %s: year the item was added to WordPress.org */
					$item['added'] ? sprintf( __( 'Since %s', 'contributor-resume' ), substr( $item['added'], 0, 4 ) ) : ''
				);
			}

			self::tile(
				__( 'Rating', 'contributor-resume' ),
				$item['num_ratings'] ? number_format_i18n( $item['rating'], 1 ) . ' ★' : '—',
				/* translators: %s: number of ratings */
				sprintf( _n( '%s rating', '%s ratings', $item['num_ratings'], 'contributor-resume' ), number_format_i18n( $item['num_ratings'] ) )
			);

			if ( ! $is_theme && null !== $item['support_threads'] ) {
				self::tile(
					__( 'Support', 'contributor-resume' ),
					/* translators: 1: resolved threads, 2: total threads */
					sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( (int) $item['support_resolved'] ), number_format_i18n( $item['support_threads'] ) ),
					__( 'Resolved, last two months', 'contributor-resume' ),
					$item['support_threads'] - (int) $item['support_resolved']
				);
			}

			if ( ! $is_theme && 'ok' === $item['latest']['state'] ) {
				self::tile(
					__( 'On latest version', 'contributor-resume' ),
					number_format_i18n( $item['latest']['share'], 1 ) . '%',
					/* translators: %s: major.minor version */
					sprintf( __( 'of sites run %s', 'contributor-resume' ), $item['latest']['key'] )
				);
			}
			?>
		</div>

		<section class="cresume-card cresume-stats-chart-card">
			<h2>
				<?php esc_html_e( 'Downloads per day', 'contributor-resume' ); ?>
				<span class="cresume-stats-sub"><?php echo esc_html( $period ); ?></span>
			</h2>
			<?php
			Cresume_Stats_Chart::area(
				$item['series'],
				array(
					/* translators: 1: plugin name, 2: period */
					'title'   => sprintf( __( 'Downloads per day of %1$s, %2$s', 'contributor-resume' ), $item['name'], $period ),
					'average' => $state['days'] >= 364,
				)
			);
			?>
		</section>

		<?php
		// The load hook registers them; this covers a render without it (WP-CLI).
		Cresume_Stats_Boxes::register( $is_theme );

		$data = array(
			'item'     => $item,
			'state'    => $state,
			'readings' => $readings,
			'prefs'    => Cresume_Stats_Boxes::prefs(),
		);

		// Core's postbox.js saves the order and the folded boxes with these.
		wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
		wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );
		?>
		<div id="cresume-stats-boxes" class="metabox-holder cresume-stats-boxes">
			<div class="postbox-container">
				<?php do_meta_boxes( Cresume_Stats_Boxes::screen(), 'normal', $data ); ?>
			</div>
			<div class="postbox-container">
				<?php do_meta_boxes( Cresume_Stats_Boxes::screen(), 'side', $data ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Selector to open the page of another plugin or theme without going back
	 * to the overview, like the one of the keywords view. A plain GET form, so
	 * the address says which one is open; the item is validated by the view
	 * state. Choosing one opens it (assets/js/stats.js, where a choice made with
	 * the keyboard waits for Enter, so browsing the list with the arrow keys
	 * does not leave the page). The button is for when scripts are off, and core
	 * hides it otherwise (.hide-if-js).
	 *
	 * @param array $item     Item on screen.
	 * @param array $state    View state.
	 * @param bool  $is_theme Themes.
	 */
	private static function item_switcher( array $item, array $state, $is_theme ) {
		$items = Cresume_Stats_Query::items( $state['type'], $state['days'] );

		if ( count( $items ) < 2 ) {
			return;
		}

		uasort(
			$items,
			function ( $a, $b ) {
				return strcasecmp( Cresume_Stats_Query::short_name( $a['name'] ), Cresume_Stats_Query::short_name( $b['name'] ) );
			}
		);
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="cresume-stats-filter cresume-stats-switcher">
			<?php self::view_fields( $state, array( 'item' ) ); ?>
			<label for="cresume-stats-item-switch" class="screen-reader-text"><?php echo $is_theme ? esc_html__( 'Another theme', 'contributor-resume' ) : esc_html__( 'Another plugin', 'contributor-resume' ); ?></label>
			<select id="cresume-stats-item-switch" name="item">
				<?php foreach ( $items as $other ) : ?>
					<option value="<?php echo esc_attr( $other['id'] ); ?>" <?php selected( $item['id'], $other['id'] ); ?>><?php echo esc_html( Cresume_Stats_Query::short_name( $other['name'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( _x( 'Go', 'open the page of another plugin or theme', 'contributor-resume' ), 'secondary hide-if-js', '', false ); ?>
		</form>
		<?php
	}

	/*
	 * Boxes of the page of one plugin or theme (Cresume_Stats_Boxes::register()).
	 * Core calls them with the data of do_meta_boxes() and the box.
	 */

	/**
	 * Active installs box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_installs( $data ) {
		$item     = $data['item'];
		$readings = $data['readings'];

		// As many days as the period of the screen. Installs are read on the
		// day of each collection, one day after the last downloads, so the
		// window ends on the last reading when that is later.
		$days   = max( 1, (int) $data['state']['days'] );
		$bounds = Cresume_Stats_Query::bounds( $days, Cresume_Stats_Query::last_download_day() );
		$last   = $readings ? (string) array_key_last( $readings ) : '';
		$to     = $last > $bounds['to'] ? $last : $bounds['to'];
		$from   = gmdate( 'Y-m-d', (int) strtotime( $to . ' 00:00:00 UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$period = array();
		$carry  = null;

		foreach ( $readings as $day => $value ) {
			if ( $day < $from ) {
				$carry = $value;
			} elseif ( $day <= $to ) {
				$period[ $day ] = $value;
			}
		}

		if ( $period && ( count( $period ) >= 2 || null !== $carry ) ) {
			Cresume_Stats_Chart::steps(
				$period,
				array(
					/* translators: %s: plugin name */
					'title' => sprintf( __( 'Active installs of %s', 'contributor-resume' ), $item['name'] ),
					'from'  => $from,
					'to'    => $to,
					'carry' => $carry,
				)
			);
			return;
		}

		$first = $readings ? array_keys( $readings )[0] : '';
		?>
		<p class="cresume-stats-big"><?php echo null === $item['installs'] ? '—' : esc_html( number_format_i18n( $item['installs'] ) . '+' ); ?></p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: date of the first reading */
				esc_html__( 'First reading taken on %s. WordPress.org only publishes the current, rounded figure, so this chart grows from that day, one reading per day.', 'contributor-resume' ),
				esc_html( $first ? Cresume_Stats_Query::date( $first ) : '—' )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Version adoption box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_versions( $data ) {
		echo '<p class="cresume-stats-sub cresume-stats-box-sub">' . esc_html__( 'Share of active sites by version, last reading', 'contributor-resume' ) . '</p>';
		self::versions( $data['item'] );
	}

	/**
	 * Ratings box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_ratings( $data ) {
		$item = $data['item'];

		if ( $item['num_ratings'] ) {
			echo '<p class="cresume-stats-sub cresume-stats-box-sub">';
			/* translators: 1: average rating, 2: number of ratings */
			echo esc_html( sprintf( _n( '%1$s average · %2$s rating', '%1$s average · %2$s ratings', $item['num_ratings'], 'contributor-resume' ), number_format_i18n( $item['rating'], 1 ), number_format_i18n( $item['num_ratings'] ) ) );
			echo '</p>';
		}

		self::rating_bars( $item );
	}

	/**
	 * Search positions box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_positions( $data ) {
		$state = $data['state'];
		?>
		<div class="cresume-stats-box-tools">
			<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'view' => 'keywords', 'kw' => 'searches', 'kwitem' => $data['item']['id'] ) ) ); ?>"><?php esc_html_e( 'Edit keywords', 'contributor-resume' ); ?></a>
			<?php Cresume_Stats_Boxes::form( 'positions', $data['prefs'] ); ?>
		</div>
		<?php
		self::item_rankings( $data['item'], Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_SEARCH, $state['type'], $state['days'] ), false, $data['prefs']['positions'] );
	}

	/**
	 * Translations box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_translations( $data ) {
		self::translations( $data['item'] );
	}

	/**
	 * Latest reviews box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_reviews( $data ) {
		?>
		<div class="cresume-stats-box-tools">
			<?php Cresume_Stats_Boxes::form( 'reviews', $data['prefs'] ); ?>
		</div>
		<?php
		self::reviews( $data['item'], $data['prefs']['reviews'] );
	}

	/**
	 * Tag pages box.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_tags( $data ) {
		$state = $data['state'];

		echo '<p class="cresume-stats-sub cresume-stats-box-sub">' . esc_html__( 'Ordered by active installs, 20 per page', 'contributor-resume' ) . '</p>';
		self::item_rankings( $data['item'], Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_TAG, $state['type'], $state['days'] ), true );
	}

	/**
	 * Keywords view: searches or tag pages.
	 *
	 * @param array[] $items Items of the selected type.
	 * @param array   $state View state.
	 */
	public static function keywords( array $items, array $state ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $state['type'];
		$tags     = 'tags' === $state['kw'] && ! $is_theme;
		$kind     = $tags ? Cresume_Stats_Store::KIND_TAG : Cresume_Stats_Store::KIND_SEARCH;
		$rows     = Cresume_Stats_Query::rankings( $kind, $state['type'], $state['days'] );
		$searches = $tags ? Cresume_Stats_Query::rankings( Cresume_Stats_Store::KIND_SEARCH, $state['type'], $state['days'] ) : $rows;
		$count    = count( array_unique( wp_list_pluck( $searches, 'keyword_id' ) ) );
		$max      = Cresume_Stats_Collector::max_keywords_per_item( $state['type'] );

		if ( $state['kwitem'] ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $state ) {
						return $row['item_id'] === $state['kwitem'];
					}
				)
			);
		}

		if ( $state['top10'] ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) {
						return $row['position'] && $row['position'] <= 10;
					}
				)
			);
		}
		?>
		<?php if ( ! $is_theme ) : ?>
			<ul class="subsubsub cresume-stats-kw-nav">
				<li>
					<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'kw' => 'searches' ) ) ); ?>"<?php echo $tags ? '' : ' class="current" aria-current="page"'; ?>>
						<?php esc_html_e( 'Searches', 'contributor-resume' ); ?>
					</a> |
				</li>
				<li>
					<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'kw' => 'tags' ) ) ); ?>"<?php echo $tags ? ' class="current" aria-current="page"' : ''; ?>>
						<?php esc_html_e( 'Tag pages', 'contributor-resume' ); ?>
					</a>
				</li>
			</ul>
		<?php endif; ?>

		<section class="cresume-card cresume-stats-table-card">
			<p class="cresume-stats-intro">
				<?php
				if ( $tags ) {
					esc_html_e( 'Every tag of a plugin has its own page on WordPress.org, listed by active installs with 20 plugins per page, and search engines show page 1. Tags are checked once a week, because the order only moves when installs do.', 'contributor-resume' );
				} else {
					esc_html_e( 'Positions in the WordPress.org search, which is also the search of the plugin installer in wp-admin. One search gives the position of all your plugins at once.', 'contributor-resume' );
				}
				?>
			</p>

			<?php // Choosing a plugin or ticking the box applies it (stats.js): the button is only for when scripts are off. ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="cresume-stats-filter">
				<?php self::view_fields( $state, array( 'kwitem', 'top10', 'orderby', 'order' ) ); ?>
				<label for="cresume-stats-kwitem" class="screen-reader-text"><?php esc_html_e( 'Plugin', 'contributor-resume' ); ?></label>
				<select id="cresume-stats-kwitem" name="kwitem">
					<option value="0"><?php echo $is_theme ? esc_html__( 'All themes', 'contributor-resume' ) : esc_html__( 'All plugins', 'contributor-resume' ); ?></option>
					<?php foreach ( $items as $item ) : ?>
						<option value="<?php echo esc_attr( $item['id'] ); ?>" <?php selected( $state['kwitem'], $item['id'] ); ?>><?php echo esc_html( Cresume_Stats_Query::short_name( $item['name'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="cresume-inline">
					<input type="checkbox" id="cresume-stats-top10" name="top10" value="1" <?php checked( $state['top10'] ); ?> />
					<?php esc_html_e( 'Top 10 only', 'contributor-resume' ); ?>
				</label>
				<?php submit_button( __( 'Filter', 'contributor-resume' ), 'secondary hide-if-js', '', false ); ?>
			</form>

			<?php
			if ( ! $tags && $state['kwitem'] && isset( $items[ $state['kwitem'] ] ) ) {
				self::keyword_box( $items[ $state['kwitem'] ], $state, $max );
			} elseif ( ! $tags ) {
				?>
				<p class="description">
					<?php
					printf(
						/* translators: 1: search keywords tracked, 2: keywords allowed per plugin or theme */
						esc_html__( '%1$s search keywords. Choose a plugin to add or remove its keywords, up to %2$s each.', 'contributor-resume' ),
						esc_html( number_format_i18n( $count ) ),
						esc_html( number_format_i18n( $max ) )
					);
					?>
				</p>
				<?php
			}

			$table = new Cresume_Stats_Rankings_Table( $rows, $state, $items, $tags );
			$table->prepare_items();
			$table->display();
			?>
		</section>
		<?php
	}

	/**
	 * The keywords box of one item: the tags box of the classic editor
	 * (wp-admin/js/tags-box.js), with the textarea as the fallback without
	 * JavaScript, and the plugin's tags as one-click suggestions.
	 *
	 * @param array $item  Item.
	 * @param array $state View state.
	 * @param int   $max   Keywords allowed for the item.
	 */
	private static function keyword_box( array $item, array $state, $max ) {
		$labels  = Cresume_Stats_Keywords::labels_for_item( $item['id'] );
		$count   = count( $labels );
		$tracked = array();

		foreach ( $labels as $label ) {
			$tracked[ mb_strtolower( $label, 'UTF-8' ) ] = true;
		}

		$suggestions = array();

		foreach ( (array) $item['tags'] as $tag_label ) {
			if ( is_string( $tag_label ) && '' !== $tag_label && ! isset( $tracked[ mb_strtolower( $tag_label, 'UTF-8' ) ] ) ) {
				$suggestions[] = $tag_label;
			}
		}

		$box_id = 'cresume-kw-' . (int) $item['id'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cresume-stats-kwbox" data-tagsdiv="<?php echo esc_attr( $box_id ); ?>">
			<input type="hidden" name="action" value="cresume_stats_keywords_save" />
			<input type="hidden" name="item" value="<?php echo esc_attr( $item['id'] ); ?>" />
			<input type="hidden" name="days" value="<?php echo esc_attr( $state['days'] ); ?>" />
			<?php wp_nonce_field( 'cresume_stats_keywords' ); ?>

			<h3>
				<?php
				/* translators: %s: plugin name */
				echo esc_html( sprintf( __( 'Search keywords for %s', 'contributor-resume' ), Cresume_Stats_Query::short_name( $item['name'] ) ) );
				?>
			</h3>

			<div class="tagsdiv" id="<?php echo esc_attr( $box_id ); ?>">
				<div class="jaxtag">
					<div class="nojs-tags hide-if-js">
						<label for="tax-input-<?php echo esc_attr( $box_id ); ?>"><?php esc_html_e( 'Keywords, separated by commas', 'contributor-resume' ); ?></label>
						<p><textarea name="keywords" rows="3" cols="40" class="the-tags" id="tax-input-<?php echo esc_attr( $box_id ); ?>" aria-describedby="new-tag-<?php echo esc_attr( $box_id ); ?>-desc"><?php echo esc_textarea( implode( ', ', $labels ) ); ?></textarea></p>
					</div>
					<div class="ajaxtag hide-if-no-js">
						<label class="screen-reader-text" for="new-tag-<?php echo esc_attr( $box_id ); ?>"><?php esc_html_e( 'Add a keyword', 'contributor-resume' ); ?></label>
						<input type="text" id="new-tag-<?php echo esc_attr( $box_id ); ?>" class="newtag form-input-tip" size="24" autocomplete="off" aria-describedby="new-tag-<?php echo esc_attr( $box_id ); ?>-desc" value="" />
						<input type="button" class="button tagadd" value="<?php esc_attr_e( 'Add', 'contributor-resume' ); ?>" />
					</div>
					<p class="howto" id="new-tag-<?php echo esc_attr( $box_id ); ?>-desc">
						<?php
						printf(
							/* translators: 1: keywords of this plugin, 2: keywords allowed per plugin or theme */
							esc_html__( 'Separate with commas. %1$s of %2$s keywords for this one.', 'contributor-resume' ),
							esc_html( number_format_i18n( $count ) ),
							esc_html( number_format_i18n( $max ) )
						);
						?>
					</p>
				</div>
				<ul class="tagchecklist" role="list"></ul>
			</div>

			<?php if ( $suggestions ) : ?>
				<p class="cresume-stats-suggestions hide-if-no-js">
					<span class="cresume-stats-sub"><?php esc_html_e( 'Its tags, as a starting point:', 'contributor-resume' ); ?></span>
					<?php foreach ( $suggestions as $suggestion ) : ?>
						<button type="button" class="button button-small cresume-stats-suggest"><?php echo esc_html( $suggestion ); ?></button>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>

			<?php submit_button( __( 'Save keywords', 'contributor-resume' ), 'primary', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'New keywords are checked right away.', 'contributor-resume' ); ?></span>
		</form>
		<?php
	}

	/**
	 * Hidden fields that keep the view in a GET form.
	 *
	 * @param array    $state View state.
	 * @param string[] $skip  Fields the form sets itself.
	 */
	private static function view_fields( array $state, array $skip ) {
		foreach ( Cresume_Stats_Admin::view_args( $state ) as $name => $value ) {
			if ( ! in_array( $name, $skip, true ) ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
			}
		}
	}

	/**
	 * One tile.
	 *
	 * @param string $label Label.
	 * @param string $value Big figure.
	 * @param string $sub   Line below.
	 * @param int    $open  Open threads (support tiles).
	 */
	private static function tile( $label, $value, $sub, $open = 0 ) {
		?>
		<div class="cresume-stats-tile">
			<span class="cresume-stats-tile__label"><?php echo esc_html( $label ); ?></span>
			<span class="cresume-stats-tile__value"><?php echo esc_html( $value ); ?></span>
			<?php if ( '' !== $sub ) : ?>
				<span class="cresume-stats-tile__sub"><?php echo esc_html( $sub ); ?></span>
			<?php endif; ?>
			<?php if ( $open > 0 ) : ?>
				<span class="cresume-stats-chip cresume-stats-chip--warn">
					<?php
					/* translators: %d: open support threads */
					echo esc_html( sprintf( _n( '%d open', '%d open', $open, 'contributor-resume' ), $open ) );
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Downloads tile with change and sparkline.
	 *
	 * @param array $figures cur, delta, series.
	 * @param int   $days    Period.
	 */
	private static function downloads_tile( array $figures, $days ) {
		$period = Cresume_Stats_Query::period_label( $days );
		?>
		<div class="cresume-stats-tile">
			<span class="cresume-stats-tile__label">
				<?php
				/* translators: %s: period, e.g. "30 days" */
				echo esc_html( sprintf( __( 'Downloads · %s', 'contributor-resume' ), $period ) );
				?>
			</span>
			<span class="cresume-stats-tile__value"><?php echo esc_html( number_format_i18n( $figures['cur'] ) ); ?></span>
			<span class="cresume-stats-tile__sub">
				<?php
				if ( null !== $figures['delta'] ) {
					echo wp_kses( self::delta_cell( $figures['delta'] ), self::allowed_delta() );
					echo ' ';
					/* translators: %s: period, e.g. "30 days" */
					echo esc_html( sprintf( __( 'vs previous %s', 'contributor-resume' ), $period ) );
				} else {
					esc_html_e( 'No earlier period to compare with', 'contributor-resume' );
				}
				?>
			</span>
			<?php Cresume_Stats_Chart::spark( $figures['series'], 150, 28, __( 'Downloads per day', 'contributor-resume' ) ); ?>
		</div>
		<?php
	}

	/**
	 * Tags the change cell uses.
	 *
	 * @return array
	 */
	private static function allowed_delta() {
		return array(
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	/**
	 * Notes list.
	 *
	 * @param array[] $alerts  Notes.
	 * @param int     $visible Notes shown before «Show more» (0 = all).
	 */
	public static function alerts( array $alerts, $visible = 8 ) {
		if ( ! $alerts ) {
			echo '<p class="description">' . esc_html__( 'Nothing needs your attention.', 'contributor-resume' ) . '</p>';
			return;
		}

		// Authors with many plugins get dozens of notes: the first ones show,
		// the rest wait behind a disclosure.
		if ( $visible > 0 && count( $alerts ) > $visible ) {
			self::alerts( array_slice( $alerts, 0, $visible ), 0 );
			$more = array_slice( $alerts, $visible );
			?>
			<details class="cresume-stats-more">
				<summary>
					<?php
					/* translators: %s: number of further notes */
					echo esc_html( sprintf( _n( 'Show %s more', 'Show %s more', count( $more ), 'contributor-resume' ), number_format_i18n( count( $more ) ) ) );
					?>
				</summary>
				<?php self::alerts( $more, 0 ); ?>
			</details>
			<?php
			return;
		}

		$icons = array(
			'warn' => '!',
			'info' => 'i',
			'good' => '▲',
			'bad'  => '▼',
		);
		?>
		<ul class="cresume-stats-alerts">
			<?php foreach ( $alerts as $alert ) : ?>
				<li class="cresume-stats-alert cresume-stats-alert--<?php echo esc_attr( $alert['kind'] ); ?>">
					<span class="cresume-stats-alert__icon" aria-hidden="true"><?php echo esc_html( isset( $icons[ $alert['kind'] ] ) ? $icons[ $alert['kind'] ] : '•' ); ?></span>
					<span class="cresume-stats-alert__body">
						<span class="cresume-stats-alert__label"><?php echo esc_html( $alert['label'] ); ?></span>
						<?php if ( $alert['url'] ) : ?>
							<a href="<?php echo esc_url( $alert['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $alert['title'] ); ?></a>
						<?php else : ?>
							<strong><?php echo esc_html( $alert['title'] ); ?></strong>
						<?php endif; ?>
						<span><?php echo esc_html( $alert['text'] ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Version adoption as a stacked bar and its legend.
	 *
	 * @param array $item Item.
	 */
	private static function versions( array $item ) {
		if ( ! $item['versions'] ) {
			echo '<p class="description">' . esc_html__( 'WordPress.org publishes no version stats for this plugin yet (it needs more active installs).', 'contributor-resume' ) . '</p>';
			return;
		}

		$index = 0;
		?>
		<div class="cresume-stats-stack" aria-hidden="true">
			<?php foreach ( $item['versions'] as $version => $share ) : ?>
				<span class="cresume-stats-stack__seg cresume-stats-stack__seg--<?php echo esc_attr( 'other' === $version ? 'other' : (string) min( 4, ++$index ) ); ?>" style="width:<?php echo esc_attr( number_format( min( 100, max( 0, (float) $share ) ), 2, '.', '' ) ); ?>%"></span>
			<?php endforeach; ?>
		</div>
		<ul class="cresume-stats-legend">
			<?php
			$index = 0;
			foreach ( $item['versions'] as $version => $share ) :
				$is_other = 'other' === $version;
				?>
				<li>
					<span class="cresume-stats-swatch cresume-stats-stack__seg--<?php echo esc_attr( $is_other ? 'other' : (string) min( 4, ++$index ) ); ?>" aria-hidden="true"></span>
					<strong><?php echo $is_other ? esc_html__( 'Other', 'contributor-resume' ) : esc_html( $version ); ?></strong>
					<?php echo esc_html( number_format_i18n( (float) $share, 1 ) . '%' ); ?>
					<?php if ( ! $is_other && (string) $version === $item['latest']['key'] ) : ?>
						<span class="cresume-stats-chip cresume-stats-chip--info"><?php esc_html_e( 'latest', 'contributor-resume' ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( 'released' === $item['latest']['state'] ) : ?>
			<p class="description">
				<?php
				/* translators: %s: major.minor version */
				echo esc_html( sprintf( __( 'Version %s is not listed yet. Adoption shows up once WordPress.org counts it.', 'contributor-resume' ), $item['latest']['key'] ) );
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Ratings by stars.
	 *
	 * @param array $item Item.
	 */
	private static function rating_bars( array $item ) {
		if ( ! $item['num_ratings'] ) {
			echo '<p class="description">' . esc_html__( 'No ratings yet.', 'contributor-resume' ) . '</p>';
			return;
		}

		$max = max( 1, max( array_map( 'intval', $item['ratings'] ) ) );
		?>
		<ul class="cresume-stats-bars">
			<?php for ( $stars = 5; $stars >= 1; $stars-- ) : ?>
				<?php $count = isset( $item['ratings'][ $stars ] ) ? (int) $item['ratings'][ $stars ] : 0; ?>
				<li>
					<span class="cresume-stats-bars__label">
						<?php
						/* translators: %d: number of stars */
						echo esc_html( sprintf( _n( '%d star', '%d stars', $stars, 'contributor-resume' ), $stars ) );
						?>
					</span>
					<span class="cresume-stats-bars__track"><span style="width:<?php echo esc_attr( number_format( $count / $max * 100, 1, '.', '' ) ); ?>%"></span></span>
					<span class="cresume-stats-bars__value"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
				</li>
			<?php endfor; ?>
		</ul>
		<?php
	}

	/**
	 * Search keywords or tag pages of one item.
	 *
	 * @param array   $item     Item.
	 * @param array[] $rankings Rankings of the type.
	 * @param bool    $tags     Tag pages.
	 * @param int     $limit    Rows shown, best positions first (0 = all).
	 */
	private static function item_rankings( array $item, array $rankings, $tags, $limit = 0 ) {
		$rows = array_values(
			array_filter(
				$rankings,
				function ( $row ) use ( $item ) {
					return $row['item_id'] === $item['id'];
				}
			)
		);

		if ( ! $rows ) {
			echo '<p class="description">' . ( $tags ? esc_html__( 'No tag pages checked yet.', 'contributor-resume' ) : esc_html__( 'No search keywords for this plugin yet.', 'contributor-resume' ) ) . '</p>';
			return;
		}

		usort(
			$rows,
			function ( $a, $b ) {
				$pa = null === $a['position'] ? 2000 : ( 0 === $a['position'] ? 1000 : $a['position'] );
				$pb = null === $b['position'] ? 2000 : ( 0 === $b['position'] ? 1000 : $b['position'] );
				return $pa <=> $pb;
			}
		);

		$total = count( $rows );

		if ( $limit > 0 && $total > $limit ) {
			$rows = array_slice( $rows, 0, $limit );
		}
		?>
		<table class="widefat striped cresume-stats-mini">
			<thead>
				<tr>
					<th scope="col"><?php echo $tags ? esc_html__( 'Tag', 'contributor-resume' ) : esc_html__( 'Keyword', 'contributor-resume' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Position', 'contributor-resume' ); ?></th>
					<th scope="col"><?php echo $tags ? esc_html__( 'Plugins with this tag', 'contributor-resume' ) : esc_html__( 'Results', 'contributor-resume' ); ?></th>
					<th scope="col"><?php echo $tags ? esc_html__( 'Active installs for page 1', 'contributor-resume' ) : esc_html__( '#1 today', 'contributor-resume' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['label'] ); ?></td>
						<td>
							<strong><?php echo esc_html( self::position_text( $row['position'] ) ); ?></strong>
							<?php if ( $tags && $row['page'] ) : ?>
								<span class="cresume-stats-sub">
									<?php
									/* translators: %d: page number */
									echo esc_html( sprintf( __( 'page %d', 'contributor-resume' ), $row['page'] ) );
									?>
								</span>
							<?php endif; ?>
						</td>
						<td><?php echo null === $row['results'] ? '—' : esc_html( number_format_i18n( $row['results'] ) ); ?></td>
						<td>
							<?php
							if ( $tags ) {
								echo null === $row['page_one'] ? esc_html__( 'Everyone fits', 'contributor-resume' ) : esc_html( number_format_i18n( $row['page_one'] ) . '+' );
							} elseif ( $row['leader_own'] ) {
								esc_html_e( 'You', 'contributor-resume' );
							} else {
								echo esc_html( '' !== $row['leader'] ? $row['leader'] : '—' );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( count( $rows ) < $total ) : ?>
			<p class="description">
				<?php
				/* translators: 1: keywords shown, 2: keywords of the plugin */
				echo esc_html( sprintf( __( 'Showing the best %1$s of %2$s keywords.', 'contributor-resume' ), number_format_i18n( count( $rows ) ), number_format_i18n( $total ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Language packs and locales in progress.
	 *
	 * @param array $item Item.
	 */
	private static function translations( array $item ) {
		$project = 'https://translate.wordpress.org/projects/' . ( Cresume_Stats_Store::TYPE_THEME === $item['type'] ? 'wp-themes/' : 'wp-plugins/' ) . rawurlencode( $item['slug'] ) . '/';
		?>
		<p class="cresume-stats-big"><?php echo null === $item['packs'] ? '—' : esc_html( number_format_i18n( $item['packs'] ) ); ?></p>
		<p class="description">
			<?php
			esc_html_e( 'Locales with a language pack, the translations WordPress installs by itself.', 'contributor-resume' );

			if ( $item['partial'] ) {
				echo ' ';
				/* translators: %s: number of locales */
				echo esc_html( sprintf( _n( '%s more at 50%% or more, without a pack yet.', '%s more at 50%% or more, without a pack yet.', $item['partial'], 'contributor-resume' ), number_format_i18n( $item['partial'] ) ) );
			}
			?>
		</p>
		<p><a href="<?php echo esc_url( $project ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Translation project', 'contributor-resume' ); ?></a></p>
		<?php
	}

	/**
	 * Latest reviews.
	 *
	 * @param array $item  Item.
	 * @param int   $limit Reviews shown (up to the 30 of the feed).
	 */
	private static function reviews( array $item, $limit = 5 ) {
		if ( ! $item['reviews'] ) {
			echo '<p class="description">' . esc_html__( 'No reviews read yet.', 'contributor-resume' ) . '</p>';
			return;
		}
		?>
		<ul class="cresume-stats-reviews">
			<?php foreach ( array_slice( $item['reviews'], 0, max( 1, (int) $limit ) ) as $review ) : ?>
				<?php
				$stars = isset( $review['stars'] ) ? min( 5, max( 0, (int) $review['stars'] ) ) : 0;
				$link  = isset( $review['link'] ) ? (string) $review['link'] : '';
				$title = isset( $review['title'] ) && '' !== $review['title'] ? (string) $review['title'] : __( '(no title)', 'contributor-resume' );
				?>
				<li>
					<span class="cresume-stats-sub"><?php echo esc_html( isset( $review['date'] ) ? Cresume_Stats_Query::date( $review['date'] ) : '' ); ?></span>
					<?php if ( 0 === strpos( $link, 'https://wordpress.org/support/topic/' ) ) : ?>
						<a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $title ); ?></a>
					<?php else : ?>
						<span><?php echo esc_html( $title ); ?></span>
					<?php endif; ?>
					<span class="cresume-stats-stars" role="img" aria-label="<?php /* translators: %d: stars */ echo esc_attr( sprintf( _n( '%d star', '%d stars', $stars, 'contributor-resume' ), $stars ) ); ?>"><?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Facts line of an item header.
	 *
	 * @param array $item Item.
	 * @return string[]
	 */
	private static function item_facts( array $item ) {
		$facts = array();

		if ( '' !== $item['version'] ) {
			/* translators: %s: version number */
			$facts[] = sprintf( __( 'Version %s', 'contributor-resume' ), $item['version'] );
		}

		if ( $item['added'] ) {
			/* translators: %s: date */
			$facts[] = sprintf( __( 'Added %s', 'contributor-resume' ), Cresume_Stats_Query::date( $item['added'] ) );
		}

		if ( $item['last_updated'] ) {
			/* translators: %s: human time difference, e.g. "3 days" */
			$facts[] = sprintf( __( 'Updated %s ago', 'contributor-resume' ), human_time_diff( strtotime( $item['last_updated'] . ' UTC' ) ) );
		}

		if ( '' !== $item['tested'] ) {
			/* translators: %s: WordPress version */
			$facts[] = sprintf( __( 'Tested up to %s', 'contributor-resume' ), $item['tested'] );
		}

		return $facts;
	}

	/**
	 * Arrow and percentage of a change, or a dash.
	 *
	 * @param float|null $delta Change in %.
	 * @return string HTML.
	 */
	public static function delta_cell( $delta ) {
		if ( null === $delta ) {
			return '<span class="cresume-stats-muted">—</span>';
		}

		return sprintf(
			'<span class="cresume-stats-delta cresume-stats-delta--%1$s"><span aria-hidden="true">%2$s</span> %3$s</span>',
			$delta >= 0 ? 'up' : 'down',
			$delta >= 0 ? '▲' : '▼',
			esc_html( Cresume_Stats_Query::signed_percent( $delta ) )
		);
	}

	/**
	 * «#4» or «>100».
	 *
	 * @param int|null $position Position (0 = not in the first 100).
	 * @return string
	 */
	public static function position_text( $position ) {
		if ( null === $position ) {
			return '—';
		}

		return 0 === $position ? '>100' : '#' . $position;
	}

	/**
	 * Alerts view: the events the collections stored, newest first, each with
	 * the day it happened. An email tells the most important lines of its
	 * period and leaves out what does not fit; this is the whole list, in the
	 * same words.
	 *
	 * @param array $state View state.
	 */
	public static function events( array $state ) {
		$per_page = 20;
		$topic    = (string) $state['topic'];
		$item_id  = (int) $state['kwitem'];
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $state['type'];
		$kept     = Cresume_Stats_Events::KEEP_DAYS;
		$since    = gmdate( 'Y-m-d', time() - min( (int) $state['days'], $kept ) * DAY_IN_SECONDS );
		$titles   = self::event_topics();
		$total    = Cresume_Stats_Store::events_count( $state['type'], $since, $topic, $item_id );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$paged    = min( max( 1, (int) $state['paged'] ), $pages );
		$events   = $total ? Cresume_Stats_Store::events_page( $state['type'], $since, $topic, $per_page, ( $paged - 1 ) * $per_page, $item_id ) : array();

		$state['paged'] = $paged;

		$items  = array();
		$choice = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $row ) {
			$items[ (int) $row->id ] = array(
				'name' => Cresume_Stats_Query::short_name( $row->name ),
				'slug' => (string) $row->slug,
				'type' => (int) $row->type,
			);

			if ( (int) $row->type === (int) $state['type'] ) {
				$choice[ (int) $row->id ] = $items[ (int) $row->id ]['name'];
			}
		}

		natcasesort( $choice );

		$keywords = $events ? Cresume_Stats_Mail_Message::keyword_labels() : array();
		$links    = array(
			'forum'  => __( 'Open threads', 'contributor-resume' ),
			'review' => __( 'Read review', 'contributor-resume' ),
			'org'    => __( 'View on WordPress.org', 'contributor-resume' ),
		);
		$marks    = array(
			'up'   => '▲',
			'down' => '▼',
			'warn' => '!',
		);
		?>
		<section class="cresume-card cresume-stats-table-card cresume-stats-events">
			<p class="cresume-stats-intro">
				<?php esc_html_e( 'Everything the daily collections found worth telling, newest first, with the day it happened. An email shows the most important lines of its period; this list has them all.', 'contributor-resume' ); ?>
			</p>

			<?php // Choosing applies it (stats.js, autoSubmit()): the button is only for when scripts are off. ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="cresume-stats-filter">
				<?php self::view_fields( $state, array( 'kwitem', 'paged' ) ); ?>
				<label for="cresume-stats-evitem" class="screen-reader-text"><?php esc_html_e( 'Plugin', 'contributor-resume' ); ?></label>
				<select id="cresume-stats-evitem" name="kwitem">
					<option value="0"><?php echo $is_theme ? esc_html__( 'All themes', 'contributor-resume' ) : esc_html__( 'All plugins', 'contributor-resume' ); ?></option>
					<?php foreach ( $choice as $id => $name ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $item_id, $id ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Filter', 'contributor-resume' ), 'secondary hide-if-js', '', false ); ?>
			</form>

			<?php
			$filters = array_merge( array( '' => __( 'All', 'contributor-resume' ) ), $titles );
			$last    = count( $filters ) - 1;
			$index   = 0;
			?>
			<ul class="subsubsub cresume-stats-kw-nav cresume-stats-topics">
				<?php foreach ( $filters as $key => $label ) : ?>
					<li>
						<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'topic' => (string) $key ) ) ); ?>"<?php echo (string) $key === $topic ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php echo $index++ < $last ? ' |' : ''; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php if ( ! $total ) : ?>
				<p class="cresume-stats-events-empty">
					<?php
					echo ( '' === $topic && ! $item_id )
						? esc_html__( 'No alerts in this period. They are stored when a daily collection finds something worth telling, such as a jump in downloads, a new review or a change of position.', 'contributor-resume' )
						: esc_html__( 'No alerts of this kind in this period.', 'contributor-resume' );
					?>
				</p>
			<?php else : ?>
				<?php self::events_pager( $state, $total, $paged, $pages ); ?>
				<table class="widefat striped cresume-stats-events-table">
					<thead>
						<tr>
							<th scope="col" class="column-date"><?php esc_html_e( 'Date', 'contributor-resume' ); ?></th>
							<th scope="col" class="column-topic"><?php esc_html_e( 'Topic', 'contributor-resume' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What happened', 'contributor-resume' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $events as $event ) :
							if ( ! isset( $items[ $event['item_id'] ] ) ) {
								continue;
							}

							$line = Cresume_Stats_Mail_Message::event_line( $event, $items[ $event['item_id'] ], $keywords );

							// A code this version does not know is shown as it is stored,
							// not hidden: the pages would stop adding up to the count.
							if ( ! $line ) {
								$line = array(
									'dir'  => '',
									'text' => $items[ $event['item_id'] ]['name'] . ': ' . $event['topic'] . ' / ' . $event['code'],
									'url'  => '',
									'link' => '',
								);
							}

							$dir  = isset( $marks[ $line['dir'] ] ) ? $line['dir'] : '';
							$url  = ( 0 === strpos( (string) $line['url'], 'https://' ) ) ? (string) $line['url'] : '';
							$text = isset( $links[ $line['link'] ] ) ? $links[ $line['link'] ] : __( 'Open', 'contributor-resume' );
							?>
							<tr>
								<td class="column-date"><?php echo esc_html( Cresume_Stats_Query::date( $event['day'] ) ); ?></td>
								<td class="column-topic"><?php echo esc_html( isset( $titles[ $event['topic'] ] ) ? $titles[ $event['topic'] ] : $event['topic'] ); ?></td>
								<td class="cresume-stats-event<?php echo '' !== $dir ? ' cresume-stats-event--' . esc_attr( $dir ) : ''; ?>">
									<?php if ( '' !== $dir ) : ?>
										<span class="cresume-stats-event-mark" aria-hidden="true"><?php echo esc_html( $marks[ $dir ] ); ?></span>
									<?php endif; ?>
									<?php echo esc_html( $line['text'] ); ?>
									<?php if ( '' !== $url ) : ?>
										<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $text ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::events_pager( $state, $total, $paged, $pages ); ?>
			<?php endif; ?>

			<?php if ( (int) $state['days'] > $kept ) : ?>
				<p class="description">
					<?php
					/* translators: %s: number of days */
					echo esc_html( sprintf( __( 'Alerts are kept for %s days.', 'contributor-resume' ), number_format_i18n( $kept ) ) );
					?>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The topics of the alerts, in the order of the emails. New reviews and the
	 * average rating are named in full: as «Reviews» and «Rating», their usual
	 * Spanish translations («Valoraciones» and «Valoración») read as one topic.
	 *
	 * @return array topic => label.
	 */
	private static function event_topics() {
		return array(
			'downloads'     => __( 'Downloads', 'contributor-resume' ),
			'installs'      => __( 'Active installs', 'contributor-resume' ),
			'searches'      => __( 'Search positions', 'contributor-resume' ),
			'tags'          => __( 'Tag pages', 'contributor-resume' ),
			'reviews'       => __( 'New reviews', 'contributor-resume' ),
			'rating'        => __( 'Average rating', 'contributor-resume' ),
			'support'       => __( 'Support', 'contributor-resume' ),
			'compatibility' => __( 'Compatibility', 'contributor-resume' ),
		);
	}

	/**
	 * Count and page links of the alerts list, with core's list-table markup.
	 * Every link carries a fresh view nonce (Cresume_Stats_Admin::view_url()).
	 *
	 * @param array $state View state, with the page on screen.
	 * @param int   $total Alerts in all.
	 * @param int   $paged Page on screen.
	 * @param int   $pages Pages in all.
	 */
	private static function events_pager( array $state, $total, $paged, $pages ) {
		$nav = array(
			'first' => array( 1, '«', __( 'First page', 'contributor-resume' ) ),
			'prev'  => array( $paged - 1, '‹', __( 'Previous page', 'contributor-resume' ) ),
			'next'  => array( $paged + 1, '›', __( 'Next page', 'contributor-resume' ) ),
			'last'  => array( $pages, '»', __( 'Last page', 'contributor-resume' ) ),
		);
		?>
		<div class="tablenav cresume-stats-events-nav">
			<div class="tablenav-pages<?php echo $pages > 1 ? '' : ' one-page'; ?>">
				<span class="displaying-num">
					<?php
					/* translators: %s: number of alerts */
					echo esc_html( sprintf( _n( '%s alert', '%s alerts', $total, 'contributor-resume' ), number_format_i18n( $total ) ) );
					?>
				</span>
				<?php if ( $pages > 1 ) : ?>
					<span class="pagination-links">
						<?php
						foreach ( array( 'first', 'prev' ) as $key ) :
							$link = $nav[ $key ];
							?>
							<?php if ( $paged > 1 ) : ?>
								<a class="<?php echo esc_attr( $key ); ?>-page button" href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'paged' => $link[0] ) ) ); ?>"><span class="screen-reader-text"><?php echo esc_html( $link[2] ); ?></span><span aria-hidden="true"><?php echo esc_html( $link[1] ); ?></span></a>
							<?php else : ?>
								<span class="tablenav-pages-navspan button disabled" aria-hidden="true"><?php echo esc_html( $link[1] ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
						<span class="paging-input">
							<?php
							/* translators: 1: current page, 2: number of pages */
							echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'contributor-resume' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) );
							?>
						</span>
						<?php
						foreach ( array( 'next', 'last' ) as $key ) :
							$link = $nav[ $key ];
							?>
							<?php if ( $paged < $pages ) : ?>
								<a class="<?php echo esc_attr( $key ); ?>-page button" href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'paged' => $link[0] ) ) ); ?>"><span class="screen-reader-text"><?php echo esc_html( $link[2] ); ?></span><span aria-hidden="true"><?php echo esc_html( $link[1] ); ?></span></a>
							<?php else : ?>
								<span class="tablenav-pages-navspan button disabled" aria-hidden="true"><?php echo esc_html( $link[1] ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</span>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * A card with a single message.
	 *
	 * @param string $message Message.
	 */
	private static function empty_card( $message ) {
		echo '<div class="cresume-card"><p>' . esc_html( $message ) . '</p></div>';
	}
}
