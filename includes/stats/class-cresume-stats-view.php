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
	 * Downloads box: downloads per day of the period. Until 1.6.0 it was a
	 * fixed card above the boxes; now it moves, folds and hides like them, and
	 * sits at the top of the left column next to «Active installs» (Fernando,
	 * 7 Nov 2026).
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_downloads( $data ) {
		$item   = $data['item'];
		$period = Cresume_Stats_Query::period_label( $data['state']['days'] );
		?>
		<p class="cresume-stats-sub cresume-stats-box-period"><?php echo esc_html( $period ); ?></p>
		<?php
		Cresume_Stats_Chart::area(
			$item['series'],
			array(
				/* translators: 1: plugin name, 2: period */
				'title'   => sprintf( __( 'Downloads per day of %1$s, %2$s', 'contributor-resume' ), $item['name'], $period ),
				'average' => $data['state']['days'] >= 364,
			)
		);
	}

	/**
	 * Competitors box (1.6.0): each competitor of the plugin or theme with its
	 * active installs, the change of its downloads and the score of the duels.
	 *
	 * @param array $data Item, state, readings and choices.
	 */
	public static function box_competitors( $data ) {
		$state  = $data['state'];
		$row    = Cresume_Stats_Store::item( (int) $data['item']['id'] );
		$manage = Cresume_Stats_Admin::view_url( $state, array( 'view' => 'rivals', 'item' => $data['item']['id'] ) );

		if ( ! $row || 1 !== (int) $row->role ) {
			return;
		}

		$choice = Cresume_Stats_Rivals::of( (int) $row->type, $row->slug );

		if ( ! $choice['r'] ) {
			?>
			<p><?php esc_html_e( 'No competitors yet. Choose the plugins you compete with to compare downloads, ratings and keyword positions.', 'contributor-resume' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $manage ); ?>"><?php esc_html_e( 'Choose competitors', 'contributor-resume' ); ?></a></p>
			<?php
			return;
		}

		$board = Cresume_Stats_Rival_Board::build( $row, (int) $state['days'] );
		?>
		<ul class="cresume-stats-rival-box" role="list">
			<?php
			foreach ( array_slice( $board['rows'], 1 ) as $rival ) :
				$r = $board['duels']['record'][ $rival['slug'] ];
				?>
				<li>
					<?php self::rival_icon( $rival['icon'], $rival['name'] ); ?>
					<span class="cresume-stats-rival-box-name">
						<strong><?php echo esc_html( self::label( $rival['name'], 28 ) ); ?></strong>
						<span class="cresume-stats-sub">
							<?php echo null === $rival['installs'] ? '&mdash;' : esc_html( number_format_i18n( $rival['installs'] ) . '+' ); ?>
							<?php if ( null !== $rival['delta'] ) : ?>
								· <?php echo wp_kses( self::delta_cell( $rival['delta'] ), self::allowed_delta() ); ?>
							<?php endif; ?>
						</span>
					</span>
					<span class="cresume-stats-rival-box-duels">
						<?php
						if ( $rival['leader'] ) {
							esc_html_e( 'leader', 'contributor-resume' );
						} elseif ( $r['won'] + $r['lost'] ) {
							/* translators: 1: keywords where you rank better than this competitor, 2: keywords where you or it rank in the first 100 */
							echo esc_html( sprintf( __( 'better in %1$s of %2$s', 'contributor-resume' ), number_format_i18n( $r['won'] ), number_format_i18n( $r['won'] + $r['lost'] ) ) );
						} else {
							echo '&mdash;';
						}
						?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="cresume-stats-box-tools">
			<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'view' => 'competitors', 'item' => $data['item']['id'] ) ) ); ?>"><?php esc_html_e( 'Compare all', 'contributor-resume' ); ?></a>
			<a href="<?php echo esc_url( $manage ); ?>"><?php esc_html_e( 'Manage competitors', 'contributor-resume' ); ?></a>
		</p>
		<?php
	}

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

		// The same line as the downloads box, its neighbour by default: with it
		// both boxes are the same height (Fernando, 7 Nov 2026).
		?>
		<p class="cresume-stats-sub cresume-stats-box-period"><?php echo esc_html( Cresume_Stats_Query::period_label( $days ) ); ?></p>
		<?php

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

		// max() of an empty array throws ValueError in PHP 8 (1.6.0): with
		// num_ratings above zero and no breakdown, the bars are drawn empty.
		$counts = is_array( $item['ratings'] ) ? array_map( 'intval', $item['ratings'] ) : array();
		$max    = $counts ? max( 1, max( $counts ) ) : 1;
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

	/*
	 * Competitors (1.6.0).
	 */

	/**
	 * Competitors view: the chosen plugin or theme against its competitors.
	 * Five figures that answer «how am I doing», the head to head of the
	 * period, the duels in its keywords, the downloads of all of them in two
	 * scales, the share of the top 10 and the opportunities. Without
	 * competitors, what the view is for and the way to choose them.
	 *
	 * @param array $state View state, with the item resolved.
	 */
	public static function competitors( array $state ) {
		$item = $state['item'] ? Cresume_Stats_Store::item( (int) $state['item'] ) : null;

		if ( ! $item || 1 !== (int) $item->role ) {
			self::empty_card( __( 'There is nothing to compare yet: the first collection has not read your plugins and themes.', 'contributor-resume' ) );
			return;
		}

		$manage = Cresume_Stats_Admin::view_url( $state, array( 'view' => 'rivals' ) );
		$name   = Cresume_Stats_Query::short_name( $item->name );
		$choice = Cresume_Stats_Rivals::of( (int) $item->type, $item->slug );

		if ( ! $choice['r'] ) {
			?>
			<section class="cresume-card cresume-stats-rivals">
				<div class="cresume-stats-rivals-head">
					<h2>
						<?php
						/* translators: %s: plugin or theme name */
						echo esc_html( sprintf( __( 'Competitors of %s', 'contributor-resume' ), $name ) );
						?>
					</h2>
					<a class="button button-primary" href="<?php echo esc_url( $manage ); ?>"><?php esc_html_e( 'Choose competitors', 'contributor-resume' ); ?></a>
				</div>
				<p class="cresume-stats-intro"><?php esc_html_e( 'No competitors yet. Pick the plugins you compete with, or choose from suggestions taken from your own keywords. From that day they are read every day like yours, with two years of downloads from the start, and this view compares them with yours: downloads, ratings, support, the keywords where each one wins and the opportunities they leave.', 'contributor-resume' ); ?></p>
			</section>
			<?php
			return;
		}

		$board  = Cresume_Stats_Rival_Board::build( $item, (int) $state['days'] );
		$rows   = $board['rows'];
		$you    = $rows[0];
		$rivals = array_slice( $rows, 1 );
		$record = $board['duels']['record'];
		$with   = 0;
		$listed = 0;
		$count  = 0;

		foreach ( $board['keywords'] as $keyword ) {
			++$with;
			$listed += $keyword['list'] ? 1 : 0;
		}

		foreach ( $rivals as $rival ) {
			$count += $rival['leader'] ? 0 : 1;
		}

		$table_rows = array();

		foreach ( $rows as $row ) {
			$r            = isset( $record[ $row['slug'] ] ) ? $record[ $row['slug'] ] : array(
				'won'    => 0,
				'lost'   => 0,
				'shared' => 0,
			);
			$table_rows[] = $row + $r;
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $item->type;
		?>
		<section class="cresume-card cresume-stats-rivals">
			<div class="cresume-stats-rivals-head">
				<h2>
					<?php
					/* translators: %s: plugin or theme name */
					echo esc_html( sprintf( __( 'Competitors of %s', 'contributor-resume' ), $name ) );
					?>
					<span class="cresume-stats-sub">
						<?php
						/* translators: 1: number of competitors, 2: period, such as «30 days» */
						echo esc_html( sprintf( _n( '%1$s competitor · %2$s', '%1$s competitors · %2$s', count( $rivals ), 'contributor-resume' ), number_format_i18n( count( $rivals ) ), Cresume_Stats_Query::period_label( $state['days'] ) ) );
						?>
					</span>
				</h2>
				<a class="button" href="<?php echo esc_url( $manage ); ?>"><?php esc_html_e( 'Manage competitors', 'contributor-resume' ); ?></a>
			</div>

			<div class="cresume-stats-tiles">
				<?php
				if ( $board['duels']['total'] ) {
					/* translators: 1: keywords where you rank better than a competitor, 2: keywords where you or it rank in the first 100 */
					$value = sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['duels']['won'] ), number_format_i18n( $board['duels']['total'] ) );
					/* translators: %s: number of competitors */
					$sub = sprintf( _n( 'against %s competitor', 'against %s competitors', $count, 'contributor-resume' ), number_format_i18n( $count ) );
				} else {
					$value = '—';
					$sub   = __( 'Its keywords have no readings yet', 'contributor-resume' );
				}

				self::tile( __( 'Keywords where you rank better', 'contributor-resume' ), $value, $sub );

				if ( $board['share']['places'] ) {
					/* translators: 1: places held, 2: places */
					$value = sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['share']['own'] ), number_format_i18n( $board['share']['places'] ) );
					/* translators: %s: number of keywords */
					$sub = sprintf( _n( 'in %s keyword', 'in %s keywords', $listed, 'contributor-resume' ), number_format_i18n( $listed ) );
				} else {
					$value = '—';
					$sub   = __( 'After the next collection', 'contributor-resume' );
				}

				self::tile( __( 'Top-10 places', 'contributor-resume' ), $value, $sub );

				self::tile(
					__( 'Rating', 'contributor-resume' ),
					null === $you['rating'] ? '—' : number_format_i18n( $you['rating'], 1 ) . ' ★',
					null === $you['rating'] ? '' : self::rank_text( $rows, 'rating' )
				);

				$support = ( null !== $you['threads'] && $you['threads'] > 0 ) ? number_format_i18n( $you['resolved'] * 100 / $you['threads'] ) . '%' : '—';

				if ( ! $is_theme ) {
					self::tile( __( 'Support resolved', 'contributor-resume' ), $support, '—' === $support ? '' : self::rank_text( $rows, 'support' ) );
				}

				self::tile(
					/* translators: %s: period, such as «30 days» */
					sprintf( __( 'Downloads · %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $state['days'] ) ),
					null === $you['cur'] ? '—' : number_format_i18n( $you['cur'] ),
					null === $you['cur'] ? '' : self::rank_text( $rows, 'cur' )
				);
				?>
			</div>
		</section>

		<section class="cresume-card cresume-stats-table-card">
			<h2>
				<?php esc_html_e( 'Head to head', 'contributor-resume' ); ?>
				<span class="cresume-stats-sub"><?php esc_html_e( 'downloads of the period against the one before', 'contributor-resume' ); ?></span>
			</h2>
			<div class="cresume-stats-scroll">
				<?php
				// The panel loads them too; the view may be printed without it.
				require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
				require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-tables.php';

				$table = new Cresume_Stats_Rivals_Table( $table_rows, $state, $with );
				$table->prepare_items();
				$table->display();
				?>
			</div>
		</section>

		<?php self::duels_card( $board, $you, $rivals ); ?>

		<div class="cresume-stats-grid cresume-stats-grid--halves">
			<?php self::race_card( $rows, $state ); ?>
			<?php self::share_card( $board, $you, $rivals ); ?>
		</div>
		<?php
	}

	/**
	 * «Best of 6» or «#3 of 6»: where the own item stands among all of them.
	 *
	 * @param array[] $rows Rows, the own item first.
	 * @param string  $key  cur, rating or support.
	 * @return string
	 */
	private static function rank_text( array $rows, $key ) {
		$value = function ( $row ) use ( $key ) {
			if ( 'support' === $key ) {
				return ( null === $row['threads'] || ! $row['threads'] ) ? null : $row['resolved'] / $row['threads'];
			}

			return $row[ $key ];
		};

		$mine  = $value( $rows[0] );
		$rank  = 1;
		$count = 0;

		foreach ( $rows as $row ) {
			$v = $value( $row );

			if ( null === $v ) {
				continue;
			}

			++$count;

			if ( $v > $mine ) {
				++$rank;
			}
		}

		/* translators: %s: how many plugins or themes are compared */
		return 1 === $rank ? sprintf( __( 'Best of %s', 'contributor-resume' ), number_format_i18n( $count ) ) : sprintf( /* translators: 1: rank, 2: how many are compared */ __( '#%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $rank ), number_format_i18n( $count ) );
	}

	/**
	 * The duels: the place of the own item and of each competitor in every
	 * keyword with data, coloured by who ranks higher, and the score.
	 *
	 * @param array   $board  Cresume_Stats_Rival_Board::build().
	 * @param array   $you    Row of the own item.
	 * @param array[] $rivals Rows of the competitors.
	 */
	private static function duels_card( array $board, array $you, array $rivals ) {
		?>
		<section class="cresume-card cresume-stats-duels-card">
			<h2>
				<?php esc_html_e( 'Keyword by keyword', 'contributor-resume' ); ?>
				<span class="cresume-stats-sub"><?php esc_html_e( 'place in the WordPress.org search and tag pages, from the last reading of each', 'contributor-resume' ); ?></span>
			</h2>

			<?php if ( ! $board['keywords'] ) : ?>
				<p class="cresume-stats-intro"><?php esc_html_e( 'Its keywords have no readings with these competitors yet. Searches are read every day and tags once a week.', 'contributor-resume' ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Green: you rank better. Red: the competitor does. A dash: not in the first 100. A keyword counts when at least one of the two is in the first 100. Leaders are not counted.', 'contributor-resume' ); ?></p>
				<div class="cresume-stats-scroll">
					<table class="widefat cresume-stats-duels">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Keyword', 'contributor-resume' ); ?></th>
								<th scope="col" class="is-you"><?php echo esc_html( Cresume_Stats_Query::short_name( $you['name'] ) ); ?></th>
								<?php foreach ( $rivals as $rival ) : ?>
									<th scope="col" title="<?php echo esc_attr( Cresume_Stats_Query::short_name( $rival['name'] ) ); ?>"><?php echo esc_html( self::label( $rival['name'], 22 ) ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $board['keywords'] as $keyword ) : ?>
								<tr>
									<th scope="row">
										<?php echo esc_html( $keyword['label'] ); ?>
										<span class="cresume-stats-sub"><?php echo Cresume_Stats_Store::KIND_TAG === $keyword['kind'] ? esc_html__( 'tag', 'contributor-resume' ) : esc_html__( 'search', 'contributor-resume' ); ?></span>
									</th>
									<td class="is-you"><?php echo esc_html( self::place( $keyword['own'] ) ); ?></td>
									<?php
									foreach ( $rivals as $rival ) :
										$place  = isset( $keyword['rivals'][ $rival['slug'] ] ) ? (int) $keyword['rivals'][ $rival['slug'] ] : 0;
										$result = Cresume_Stats_Rival_Board::duel_result( $keyword['own'], $place );
										$class  = $rival['leader'] ? 'is-leader' : ( 1 === $result ? 'is-win' : ( -1 === $result ? 'is-loss' : 'is-none' ) );
										?>
										<td class="<?php echo esc_attr( $class ); ?>">
											<?php echo esc_html( self::place( $place ) ); ?>
											<?php if ( ! $rival['leader'] && 0 !== $result ) : ?>
												<span class="screen-reader-text"><?php echo 1 === $result ? esc_html__( 'you rank better', 'contributor-resume' ) : esc_html__( 'it ranks better', 'contributor-resume' ); ?></span>
											<?php endif; ?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<tfoot>
							<tr>
								<th scope="row"><?php esc_html_e( 'You rank better in', 'contributor-resume' ); ?></th>
								<td class="is-you"></td>
								<?php
								foreach ( $rivals as $rival ) :
									$r = $board['duels']['record'][ $rival['slug'] ];
									?>
									<td>
										<?php
										if ( $rival['leader'] ) {
											esc_html_e( 'leader', 'contributor-resume' );
										} else {
											/* translators: 1: duels won, 2: duels */
											echo esc_html( sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $r['won'] ), number_format_i18n( $r['won'] + $r['lost'] ) ) );
										}
										?>
									</td>
								<?php endforeach; ?>
							</tr>
						</tfoot>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * A name short enough for a column header or a chart label: the short name
	 * without what goes in brackets, cut with an ellipsis.
	 *
	 * @param string $name  Name.
	 * @param int    $width Characters.
	 * @return string
	 */
	public static function label( $name, $width ) {
		$name = trim( (string) preg_replace( '/\s*\([^)]*\)/u', '', Cresume_Stats_Query::short_name( $name ) ) );

		return mb_strimwidth( $name, 0, max( 4, (int) $width ), '…', 'UTF-8' );
	}

	/**
	 * «#4», or a dash out of the first 100.
	 *
	 * @param int $place Place (0 = not in the first 100).
	 * @return string
	 */
	private static function place( $place ) {
		return (int) $place > 0 ? '#' . number_format_i18n( (int) $place ) : '—';
	}

	/**
	 * Downloads of the own item and its competitors in the period, in a
	 * logarithmic scale or as an index, with the switch between both.
	 *
	 * @param array[] $rows  Rows, the own item first.
	 * @param array   $state View state.
	 */
	private static function race_card( array $rows, array $state ) {
		$series = array();

		foreach ( $rows as $index => $row ) {
			if ( $row['series'] ) {
				$series[] = array(
					'label'  => self::label( $row['name'], 18 ),
					'values' => $row['series'],
					'you'    => $row['you'],
					'color'  => $index % 10,
				);
			}
		}

		$scale   = Cresume_Stats_Admin::scale();
		$average = (int) $state['days'] >= 30;
		$notes   = array(
			'log'   => $average
				? __( '7-day average, logarithmic scale. Updates count as downloads, so the peaks are releases.', 'contributor-resume' )
				: __( 'Per day, logarithmic scale. Updates count as downloads, so the peaks are releases.', 'contributor-resume' ),
			'index' => __( 'Index: each one against the median of its own start of the period (= 100), so it compares the pace and not the size.', 'contributor-resume' ),
		);
		?>
		<section class="cresume-card cresume-stats-race">
			<div class="cresume-stats-rivals-head">
				<h2><?php esc_html_e( 'Downloads per day', 'contributor-resume' ); ?></h2>
				<div class="cresume-stats-scale" role="group" aria-label="<?php esc_attr_e( 'Scale of the chart', 'contributor-resume' ); ?>">
					<button type="button" class="button" data-scale="log" aria-pressed="<?php echo 'log' === $scale ? 'true' : 'false'; ?>"><?php esc_html_e( 'Log', 'contributor-resume' ); ?></button>
					<button type="button" class="button" data-scale="index" aria-pressed="<?php echo 'index' === $scale ? 'true' : 'false'; ?>"><?php esc_html_e( 'Index', 'contributor-resume' ); ?></button>
				</div>
			</div>
			<?php foreach ( $notes as $key => $note ) : ?>
				<p class="description" data-scale-note="<?php echo esc_attr( $key ); ?>"<?php echo $key === $scale ? '' : ' hidden'; ?>><?php echo esc_html( $note ); ?></p>
			<?php endforeach; ?>
			<?php
			Cresume_Stats_Chart::lines(
				$series,
				array(
					'title'   => __( 'Downloads per day of each plugin or theme, logarithmic scale', 'contributor-resume' ),
					'scale'   => 'log',
					'average' => $average,
					'hidden'  => 'log' !== $scale,
				)
			);
			Cresume_Stats_Chart::lines(
				$series,
				array(
					'title'   => __( 'Downloads per day of each plugin or theme as an index, start of the period = 100', 'contributor-resume' ),
					'scale'   => 'index',
					'average' => $average,
					'hidden'  => 'index' !== $scale,
				)
			);
			?>
		</section>
		<?php
	}

	/**
	 * The share of the top 10 and the opportunities.
	 *
	 * @param array   $board  Cresume_Stats_Rival_Board::build().
	 * @param array   $you    Row of the own item.
	 * @param array[] $rivals Rows of the competitors.
	 */
	private static function share_card( array $board, array $you, array $rivals ) {
		$share = $board['share'];
		$parts = array(
			array( Cresume_Stats_Query::short_name( $you['name'] ), $share['own'], 'you' ),
		);

		foreach ( $rivals as $index => $rival ) {
			$parts[] = array( Cresume_Stats_Query::short_name( $rival['name'] ), isset( $share['rivals'][ $rival['slug'] ] ) ? $share['rivals'][ $rival['slug'] ] : 0, (string) ( ( $index + 1 ) % 10 ) );
		}

		$parts[] = array( __( 'Others', 'contributor-resume' ), $share['others'], 'others' );
		?>
		<section class="cresume-card cresume-stats-share">
			<h2>
				<?php esc_html_e( 'Share of the top 10', 'contributor-resume' ); ?>
				<?php if ( $share['places'] ) : ?>
					<span class="cresume-stats-sub">
						<?php
						/* translators: %s: number of places */
						echo esc_html( sprintf( _n( '%s place in your keywords', '%s places in your keywords', $share['places'], 'contributor-resume' ), number_format_i18n( $share['places'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</h2>

			<?php if ( ! $share['places'] ) : ?>
				<p class="cresume-stats-intro"><?php esc_html_e( 'It appears after the next collection, which keeps the whole list of every keyword.', 'contributor-resume' ); ?></p>
			<?php else : ?>
				<div class="cresume-stats-sharebar" aria-hidden="true">
					<?php foreach ( $parts as $part ) : ?>
						<?php if ( $part[1] > 0 ) : ?>
							<span class="cresume-stats-sharebar-part is-<?php echo esc_attr( $part[2] ); ?>" style="width: <?php echo esc_attr( number_format( $part[1] * 100 / $share['places'], 2, '.', '' ) ); ?>%"></span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<ul class="cresume-stats-legend cresume-stats-share-legend" role="list">
					<?php foreach ( $parts as $part ) : ?>
						<li><span class="cresume-stats-swatch is-<?php echo esc_attr( $part[2] ); ?>" aria-hidden="true"></span><?php echo esc_html( $part[0] . ' · ' . number_format_i18n( $part[1] ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h2 class="cresume-stats-share-opp"><?php esc_html_e( 'Opportunities', 'contributor-resume' ); ?></h2>
			<?php if ( ! $board['opportunities'] ) : ?>
				<p class="cresume-stats-intro"><?php esc_html_e( 'Nothing stands out today.', 'contributor-resume' ); ?></p>
			<?php else : ?>
				<ul class="cresume-stats-opportunities" role="list">
					<?php foreach ( $board['opportunities'] as $opportunity ) : ?>
						<li><?php echo esc_html( self::opportunity_text( $opportunity ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * One opportunity in words. Plain text, not HTML: the names in it come from
	 * WordPress.org, and whoever prints it escapes it (this screen with
	 * esc_html(), the emails with Cresume_Stats_Mail_Message).
	 *
	 * @param array $o Row of Cresume_Stats_Rival_Board::opportunities().
	 * @return string
	 */
	public static function opportunity_text( array $o ) {
		switch ( $o['type'] ) {
			case 'abandoned':
				$names = array();

				foreach ( $o['plugins'] as $plugin ) {
					$names[] = Cresume_Stats_Query::short_name( $plugin['name'] ) . ' (' . $plugin['year'] . ')';
				}

				return sprintf(
					/* translators: 1: keyword, 2: how many, 3: list of plugins with the year of their last update, 4: place of your plugin */
					_n( 'In “%1$s”, %2$s plugin of the top 10 has not been updated for two years or more: %3$s. You are %4$s.', 'In “%1$s”, %2$s plugins of the top 10 have not been updated for two years or more: %3$s. You are %4$s.', count( $o['plugins'] ), 'contributor-resume' ),
					$o['keyword'],
					number_format_i18n( count( $o['plugins'] ) ),
					implode( ', ', $names ),
					self::position_text( $o['own'] )
				);

			case 'tested':
				/* translators: 1: competitor, 2: its Tested up to, 3: yours */
				return sprintf( __( '%1$s already says Tested up to %2$s. You say %3$s.', 'contributor-resume' ), Cresume_Stats_Query::short_name( $o['name'] ), $o['theirs'], $o['yours'] );

			case 'support':
				/* translators: 1: competitor, 2: its unresolved threads, 3: yours */
				return sprintf( _n( '%1$s has %2$s unresolved support thread from the last two months. You have %3$s.', '%1$s has %2$s unresolved support threads from the last two months. You have %3$s.', $o['open'], 'contributor-resume' ), Cresume_Stats_Query::short_name( $o['name'] ), number_format_i18n( $o['open'] ), number_format_i18n( $o['yours'] ) );

			case 'closed':
				if ( '' !== $o['on'] ) {
					/* translators: 1: competitor, 2: date, 3: reason */
					return sprintf( __( 'WordPress.org closed %1$s on %2$s: %3$s.', 'contributor-resume' ), Cresume_Stats_Query::short_name( $o['name'] ), Cresume_Stats_Query::date( $o['on'] ), Cresume_Stats_Rivals::reason_label( $o['reason'] ) );
				}

				/* translators: 1: competitor, 2: reason */
				return sprintf( __( 'WordPress.org closed %1$s: %2$s.', 'contributor-resume' ), Cresume_Stats_Query::short_name( $o['name'] ), Cresume_Stats_Rivals::reason_label( $o['reason'] ) );

			case 'stale':
				/* translators: 1: competitor, 2: months */
				return sprintf( _n( '%1$s has not been updated for %2$s month.', '%1$s has not been updated for %2$s months.', $o['months'], 'contributor-resume' ), Cresume_Stats_Query::short_name( $o['name'] ), number_format_i18n( $o['months'] ) );

			case 'lead':
				/* translators: 1: keyword, 2: place of your plugin */
				return sprintf( __( 'In “%1$s” you are %2$s, ahead of every competitor.', 'contributor-resume' ), $o['keyword'], self::position_text( $o['own'] ) );
		}

		return '';
	}

	/**
	 * Manage the competitors of the chosen plugin or theme: the list, a field
	 * to add any plugin by its slug or address, the suggestions taken from its
	 * keywords (each with why it is there) and the hidden ones.
	 *
	 * @param array $state View state, with the item resolved.
	 */
	public static function rivals( array $state ) {
		$item = $state['item'] ? Cresume_Stats_Store::item( (int) $state['item'] ) : null;

		if ( ! $item || 1 !== (int) $item->role ) {
			self::empty_card( __( 'There is nothing to compare yet: the first collection has not read your plugins and themes.', 'contributor-resume' ) );
			return;
		}

		$rows = Cresume_Stats_Rivals::rows( $item );
		$full = count( $rows ) >= Cresume_Stats_Rivals::MAX_PER_ITEM;
		$back = Cresume_Stats_Admin::view_url( $state, array( 'view' => 'competitors' ) );

		// The parts with an id are the ones stats.js redraws after adding, hiding or
		// showing again without leaving the page (1.6.1), from rival_parts().
		?>
		<section class="cresume-card cresume-stats-rivals">
			<div class="cresume-stats-rivals-head">
				<h2 id="cresume-stats-rival-title" tabindex="-1"><?php self::rival_title( $item, count( $rows ) ); ?></h2>
				<a class="button" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to Competitors', 'contributor-resume' ); ?></a>
			</div>

			<div id="cresume-stats-rival-current"><?php self::rival_current( $rows, $item ); ?></div>

			<?php // What an action from the search said (1.6.1), next to where it happened. ?>
			<div id="cresume-stats-rival-notice" class="cresume-stats-rival-notice" role="status"></div>

			<?php
			if ( $full ) {
				self::rival_full();
			} else {
				self::search_form( $state, $item );
			}
			?>
		</section>

		<section class="cresume-card cresume-stats-rivals">
			<h2 id="cresume-stats-suggest-title" tabindex="-1">
				<?php esc_html_e( 'Suggested from your keywords', 'contributor-resume' ); ?>
				<span class="cresume-stats-sub">
					<?php
					/* translators: %s: plugin or theme name */
					echo esc_html( sprintf( __( 'plugins that rank near %s in its own searches and tags', 'contributor-resume' ), Cresume_Stats_Query::short_name( $item->name ) ) );
					?>
				</span>
			</h2>
			<div id="cresume-stats-suggest-notice" class="cresume-stats-rival-notice" role="status"></div>
			<div id="cresume-stats-rival-suggestions"><?php self::rival_suggestions( $item, $full ); ?></div>
		</section>
		<?php
	}

	/**
	 * What changes in the management of competitors when one is added, or a
	 * suggestion is hidden or shown again, without leaving the page (1.6.1):
	 * drawn with the same functions as the page, for the AJAX replies of
	 * Cresume_Stats_Admin. Every value is escaped where it is printed, and
	 * stats.js only inserts this HTML.
	 *
	 * @param object $item Own item row.
	 * @param string $text Text in the search field (Cresume_Stats_Admin::search_text()), or ''.
	 * @return array title, current, suggestions and full (HTML), is_full, and
	 *               results (HTML, or null when there is no search to redraw) with its status.
	 */
	public static function rival_parts( $item, $text ) {
		$rows    = Cresume_Stats_Rivals::rows( $item );
		$is_full = count( $rows ) >= Cresume_Stats_Rivals::MAX_PER_ITEM;
		$parts   = array(
			'is_full' => $is_full,
			'full'    => '',
			'results' => null,
			'status'  => '',
		);

		ob_start();
		self::rival_title( $item, count( $rows ) );
		$parts['title'] = (string) ob_get_clean();

		ob_start();
		self::rival_current( $rows, $item );
		$parts['current'] = (string) ob_get_clean();

		ob_start();
		self::rival_suggestions( $item, $is_full );
		$parts['suggestions'] = (string) ob_get_clean();

		if ( $is_full ) {
			ob_start();
			self::rival_full();
			$parts['full'] = (string) ob_get_clean();
		} elseif ( mb_strlen( (string) $text, 'UTF-8' ) >= Cresume_Stats_Fetcher::SEARCH_MIN ) {
			// The search is the one kept for 15 minutes: redrawing it asks WordPress.org nothing.
			ob_start();
			$parts['status']  = self::search_results( $item, $text );
			$parts['results'] = (string) ob_get_clean();
		}

		return $parts;
	}

	/**
	 * Inside the heading of the management: whose competitors, how many of the
	 * maximum and, with no room left, the «Full» mark.
	 *
	 * @param object $item  Own item row.
	 * @param int    $count Competitors chosen.
	 */
	private static function rival_title( $item, $count ) {
		/* translators: %s: plugin or theme name */
		echo esc_html( sprintf( __( 'Competitors of %s', 'contributor-resume' ), Cresume_Stats_Query::short_name( $item->name ) ) );
		?>
		<span class="cresume-stats-sub">
			<?php
			/* translators: 1: competitors chosen, 2: maximum */
			echo esc_html( sprintf( __( '%1$s of %2$s · read every day, like your own', 'contributor-resume' ), number_format_i18n( (int) $count ), number_format_i18n( Cresume_Stats_Rivals::MAX_PER_ITEM ) ) );
			?>
		</span>
		<?php if ( (int) $count >= Cresume_Stats_Rivals::MAX_PER_ITEM ) : ?>
			<span class="cresume-stats-chip cresume-stats-chip--warn"><?php esc_html_e( 'Full', 'contributor-resume' ); ?></span>
			<?php
		endif;
	}

	/**
	 * The chosen competitors, or what to do while there are none.
	 *
	 * @param array[] $rows Cresume_Stats_Rivals::rows().
	 * @param object  $item Own item row.
	 */
	private static function rival_current( array $rows, $item ) {
		if ( $rows ) {
			self::rival_list( $rows, $item, true );
			return;
		}
		?>
		<p class="cresume-stats-intro"><?php esc_html_e( 'No competitors yet. Search for them below, or pick from the suggestions.', 'contributor-resume' ); ?></p>
		<?php
	}

	/**
	 * In place of the search, with the list full.
	 */
	private static function rival_full() {
		?>
		<div class="notice notice-warning inline cresume-stats-rival-full">
			<p>
				<strong><?php esc_html_e( 'No room for more competitors.', 'contributor-resume' ); ?></strong>
				<?php
				/* translators: %s: maximum number of competitors */
				echo esc_html( sprintf( __( 'Each plugin or theme can have up to %s competitors. Remove one to add another.', 'contributor-resume' ), number_format_i18n( Cresume_Stats_Rivals::MAX_PER_ITEM ) ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Inside the card of the suggestions, under its heading: the ones taken
	 * from its keywords, the leaders and the hidden ones.
	 *
	 * @param object $item Own item row.
	 * @param bool   $full Whether the item has no room for more.
	 */
	private static function rival_suggestions( $item, $full ) {
		$choice  = Cresume_Stats_Rivals::of( (int) $item->type, $item->slug );
		$suggest = Cresume_Stats_Rivals::suggest( (int) $item->id, Cresume_Stats_Rivals::SUGGESTIONS_MAX );
		$add     = wp_create_nonce( 'cresume_stats_rival_add' );
		$hide    = wp_create_nonce( 'cresume_stats_rival_hide' );
		?>
			<?php if ( $full && ( $suggest['list'] || $suggest['leaders'] ) ) : ?>
				<p class="description cresume-stats-rival-full-note"><?php esc_html_e( 'The list of competitors is full: remove one to add a suggestion.', 'contributor-resume' ); ?></p>
			<?php endif; ?>

			<?php if ( ! $suggest['of'] ) : ?>
				<p class="cresume-stats-intro"><?php esc_html_e( 'Suggestions need the positions of its keywords. Add the searches people use to find it in Keywords: the suggestions appear once they have been checked.', 'contributor-resume' ); ?></p>
			<?php elseif ( ! $suggest['list'] && ! $suggest['leaders'] ) : ?>
				<p class="cresume-stats-intro"><?php esc_html_e( 'No suggestions left: every plugin that ranks near it is already a competitor or hidden.', 'contributor-resume' ); ?></p>
			<?php else : ?>
				<?php if ( $suggest['list'] ) : ?>
					<?php // The first SUGGESTIONS show; the rest, up to SUGGESTIONS_MAX, a batch at a time with «Show more» (1.6.1). ?>
					<ul class="cresume-stats-suggest-grid" role="list" id="cresume-stats-suggest-list">
						<?php foreach ( $suggest['list'] as $i => $cand ) : ?>
							<?php self::suggestion( $cand, $item, $suggest['of'], false, $full, $add, $hide, $i >= Cresume_Stats_Rivals::SUGGESTIONS ); ?>
						<?php endforeach; ?>
					</ul>
					<?php $rest = count( $suggest['list'] ) - Cresume_Stats_Rivals::SUGGESTIONS; ?>
					<?php if ( $rest > 0 ) : ?>
						<p class="cresume-stats-suggest-more hide-if-no-js">
							<button type="button" class="button" id="cresume-stats-suggest-more" aria-controls="cresume-stats-suggest-list" data-step="<?php echo esc_attr( (string) Cresume_Stats_Rivals::SUGGESTIONS ); ?>">
								<?php
								$next = min( $rest, Cresume_Stats_Rivals::SUGGESTIONS );
								/* translators: %s: number of further suggestions */
								echo esc_html( sprintf( _n( 'Show %s more', 'Show %s more', $next, 'contributor-resume' ), number_format_i18n( $next ) ) );
								?>
							</button>
						</p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( $suggest['leaders'] ) : ?>
					<h3><?php esc_html_e( 'Leaders', 'contributor-resume' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Number one in half of its keywords or more, and much bigger. Worth watching. As a leader, it is not counted when comparing who ranks better.', 'contributor-resume' ); ?></p>
					<ul class="cresume-stats-suggest-grid" role="list" id="cresume-stats-suggest-leaders">
						<?php foreach ( $suggest['leaders'] as $cand ) : ?>
							<?php self::suggestion( $cand, $item, $suggest['of'], true, $full, $add, $hide ); ?>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $choice['h'] ) : ?>
				<details class="cresume-stats-hidden" id="cresume-stats-suggest-hidden">
					<summary>
						<?php
						/* translators: %s: number of hidden suggestions */
						echo esc_html( sprintf( _n( '%s hidden suggestion', '%s hidden suggestions', count( $choice['h'] ), 'contributor-resume' ), number_format_i18n( count( $choice['h'] ) ) ) );
						?>
					</summary>
					<ul role="list" id="cresume-stats-suggest-hidden-list">
						<?php foreach ( $choice['h'] as $slug ) : ?>
							<li>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="cresume_stats_rival_hide" />
									<input type="hidden" name="item" value="<?php echo esc_attr( $item->id ); ?>" />
									<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>" />
									<input type="hidden" name="show" value="1" />
									<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $hide ); ?>" />
									<code><?php echo esc_html( $slug ); ?></code>
									<button type="submit" class="button-link">
										<?php esc_html_e( 'Show again', 'contributor-resume' ); ?>
										<span class="screen-reader-text"><?php echo esc_html( $slug ); ?></span>
									</button>
								</form>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		<?php
	}

	/**
	 * The search to add a competitor (1.6.0): a GET form of the same view, so
	 * Enter works without JavaScript, with the results of `rq` drawn below.
	 * stats.js searches as the text changes and puts its results in the same
	 * place. A leader is marked afterwards, in the list.
	 *
	 * @param array  $state View state.
	 * @param object $item  Own item row.
	 */
	private static function search_form( array $state, $item ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $item->type;
		$args     = Cresume_Stats_Admin::view_args( array_merge( $state, array( 'orderby' => '', 'order' => '' ) ) );
		?>
		<div class="cresume-stats-rival-add">
			<h3><?php esc_html_e( 'Add a competitor', 'contributor-resume' ); ?></h3>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="cresume-stats-rival-search" role="search" data-item="<?php echo esc_attr( (string) (int) $item->id ); ?>" data-min="<?php echo esc_attr( (string) Cresume_Stats_Fetcher::SEARCH_MIN ); ?>">
				<?php foreach ( $args as $name => $value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
				<?php endforeach; ?>
				<label for="cresume-stats-rival-input"><?php echo $is_theme ? esc_html__( 'Search for a theme', 'contributor-resume' ) : esc_html__( 'Search for a plugin', 'contributor-resume' ); ?></label>
				<input type="search" id="cresume-stats-rival-input" name="rq" value="<?php echo esc_attr( $state['rq'] ); ?>" class="regular-text" maxlength="<?php echo esc_attr( (string) Cresume_Stats_Fetcher::SEARCH_MAX ); ?>" autocomplete="off" spellcheck="false" aria-describedby="cresume-stats-rival-help" aria-controls="cresume-stats-rival-results" />
				<?php // With JavaScript the search runs as you type (1.6.1): the button is only for Enter without it. ?>
				<button type="submit" class="button hide-if-js"><?php esc_html_e( 'Search', 'contributor-resume' ); ?></button>
				<span class="spinner" id="cresume-stats-rival-spinner" aria-hidden="true"></span>
				<p class="description" id="cresume-stats-rival-help"><?php esc_html_e( 'By name or slug, as in the WordPress.org directory. Results appear as you type. A leader is marked afterwards, in the list.', 'contributor-resume' ); ?></p>
			</form>
			<div id="cresume-stats-rival-results" class="cresume-stats-search-results">
				<?php $status = '' !== $state['rq'] ? self::search_results( $item, $state['rq'] ) : ''; ?>
			</div>
			<?php // After the results in the page, shown above them (CSS `order`): its text is known once they are drawn. ?>
			<p id="cresume-stats-rival-status" class="cresume-stats-search-status" role="status"><?php echo esc_html( $status ); ?></p>
		</div>
		<?php
	}

	/**
	 * Results of the search of competitors (1.6.0), drawn here both for the
	 * search as you type (Cresume_Stats_Admin::ajax_rival_search()) and for the
	 * one sent with Enter. Names and icons come from WordPress.org: every value
	 * is escaped here, and stats.js only inserts this HTML.
	 *
	 * @param object $item Own item row.
	 * @param string $text Text searched (Cresume_Stats_Admin::search_text()).
	 * @return string What screen readers hear: how many results, or why none.
	 */
	public static function search_results( $item, $text ) {
		$text = (string) $text;

		if ( mb_strlen( $text, 'UTF-8' ) < Cresume_Stats_Fetcher::SEARCH_MIN ) {
			return '';
		}

		$type     = (int) $item->type;
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $type;
		$fetcher  = new Cresume_Stats_Fetcher();
		$answer   = $fetcher->search( $type, $text );

		if ( is_wp_error( $answer ) ) {
			$message = __( 'WordPress.org did not answer. Try again in a minute.', 'contributor-resume' );
			echo '<p class="cresume-stats-search-none">' . esc_html( $message ) . '</p>';

			return $message;
		}

		if ( ! $answer['list'] ) {
			$message = $is_theme
				/* translators: %s: text searched */
				? sprintf( __( 'No themes found for “%s”.', 'contributor-resume' ), $text )
				/* translators: %s: text searched */
				: sprintf( __( 'No plugins found for “%s”.', 'contributor-resume' ), $text );
			echo '<p class="cresume-stats-search-none">' . esc_html( $message ) . '</p>';

			return $message;
		}

		$choice = Cresume_Stats_Rivals::of( $type, $item->slug );
		$full   = count( $choice['r'] ) >= Cresume_Stats_Rivals::MAX_PER_ITEM;
		$known  = Cresume_Stats_Store::known_items_by_slug( $type );
		$add    = wp_create_nonce( 'cresume_stats_rival_add' );
		$why    = Cresume_Stats_Rivals::reasons( (int) $item->id, wp_list_pluck( $answer['list'], 'slug' ) );
		?>
		<ul class="cresume-stats-suggest-grid" role="list">
			<?php
			foreach ( $answer['list'] as $row ) {
				self::search_result( $row, $item, $choice['r'], $known, $why, $full, $add );
			}
			?>
		</ul>
		<?php
		/* translators: %s: number of results */
		return sprintf( _n( '%s result', '%s results', count( $answer['list'] ), 'contributor-resume' ), number_format_i18n( count( $answer['list'] ) ) );
	}

	/**
	 * One result of the search: who it is, why it competes with the item (the
	 * reasons of a suggestion, from its keywords, 1.6.1), when it was updated
	 * and, when it can be one, a button that adds it as a competitor.
	 *
	 * @param array    $row    Row of Cresume_Stats_Fetcher::search().
	 * @param object   $item   Own item row.
	 * @param string[] $chosen Slugs of its competitors.
	 * @param array    $known  Cresume_Stats_Store::known_items_by_slug().
	 * @param array    $why    Cresume_Stats_Rivals::reasons() for the results.
	 * @param bool     $full   Whether the item has no room for more.
	 * @param string   $add    Nonce of the add handler.
	 */
	private static function search_result( array $row, $item, array $chosen, array $known, array $why, $full, $add ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $item->type;
		$slug     = (string) $row['slug'];
		$name     = '' !== $row['name'] ? Cresume_Stats_Query::short_name( $row['name'] ) : $slug;
		$self     = $slug === (string) $item->slug;
		$taken    = in_array( $slug, $chosen, true );
		$own      = ! $self && isset( $known[ $slug ] ) && 1 === $known[ $slug ][1];

		/* translators: 1: slug, 2: active installs */
		$meta  = sprintf( __( '%1$s · %2$s+ installs', 'contributor-resume' ), $slug, number_format_i18n( (int) $row['installs'] ) );
		$when  = array();
		$chips = array();

		// Without a date (a search kept by 1.6.0, or none in the answer) nothing is
		// said: strtotime() of the time alone would give today (caught by J26 R3).
		$updated = ! empty( $row['updated'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['updated'] ) ? strtotime( $row['updated'] . ' 00:00:00 UTC' ) : false;

		if ( $updated ) {
			/* translators: %s: time since, such as «3 days» */
			$when[] = sprintf( __( 'Updated %s ago', 'contributor-resume' ), human_time_diff( $updated ) );
		}

		if ( ! empty( $row['tested'] ) ) {
			/* translators: %s: WordPress version */
			$when[] = sprintf( __( 'Tested up to %s', 'contributor-resume' ), $row['tested'] );
		}

		if ( $self ) {
			$chips[] = array( '', $is_theme ? __( 'This theme', 'contributor-resume' ) : __( 'This plugin', 'contributor-resume' ) );
		} elseif ( $taken ) {
			$chips[] = array( 'info', __( 'Already a competitor', 'contributor-resume' ) );
		} elseif ( $own ) {
			$chips[] = array( '', __( 'Yours', 'contributor-resume' ) );
		}

		if ( ! $self && isset( $why['by'][ $slug ] ) ) {
			$chips = array_merge( $chips, self::reason_chips( $why['by'][ $slug ], $why['of'], ! empty( $why['by'][ $slug ]['leader'] ) ) );
		} elseif ( ! $self && $why['of'] ) {
			$chips[] = array( '', __( 'Not in your keywords', 'contributor-resume' ) );
		}
		?>
		<li class="cresume-stats-suggest-card">
			<?php self::rival_icon( (string) $row['icon'], $name ); ?>
			<div class="cresume-stats-suggest-body">
				<a href="<?php echo esc_url( 'https://wordpress.org/' . ( $is_theme ? 'themes' : 'plugins' ) . '/' . rawurlencode( $slug ) . '/' ); ?>" target="_blank" rel="noopener noreferrer"><strong><?php echo esc_html( $name ); ?></strong><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'contributor-resume' ); ?></span></a>
				<span class="cresume-stats-sub">
					<?php echo esc_html( $meta ); ?>
					<?php if ( (int) $row['num_ratings'] > 0 ) : ?>
						· <?php echo esc_html( number_format_i18n( (int) $row['rating'] / 20, 1 ) ); ?> ★ (<?php echo esc_html( number_format_i18n( (int) $row['num_ratings'] ) ); ?>)
					<?php endif; ?>
				</span>
				<?php if ( $when ) : ?>
					<span class="cresume-stats-sub"><?php echo esc_html( implode( ' · ', $when ) ); ?></span>
				<?php endif; ?>
				<?php self::chips( $chips ); ?>
			</div>
			<?php if ( ! $self && ! $taken ) : ?>
				<div class="cresume-stats-suggest-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="cresume_stats_rival_add" />
						<input type="hidden" name="item" value="<?php echo esc_attr( (string) (int) $item->id ); ?>" />
						<input type="hidden" name="competitor" value="<?php echo esc_attr( $slug ); ?>" />
						<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $add ); ?>" />
						<button type="submit" class="button button-primary"<?php disabled( $full ); ?>>
							<?php esc_html_e( 'Add', 'contributor-resume' ); ?>
							<span class="screen-reader-text"><?php echo esc_html( $name ); ?></span>
						</button>
					</form>
				</div>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * The competitors of an own item as a table, with their latest reading. In
	 * the management view each row can be made a leader or removed.
	 *
	 * @param array[] $rows     Cresume_Stats_Rivals::rows().
	 * @param object  $item     Own item row.
	 * @param bool    $editable Whether to show the actions.
	 */
	private static function rival_list( array $rows, $item, $editable ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $item->type;
		$remove   = $editable ? wp_create_nonce( 'cresume_stats_rival_remove' ) : '';
		$leader   = $editable ? wp_create_nonce( 'cresume_stats_rival_leader' ) : '';
		?>
		<div class="cresume-stats-scroll">
			<table class="widefat striped cresume-stats-rival-table">
				<thead>
					<tr>
						<th scope="col"><?php echo $is_theme ? esc_html__( 'Theme', 'contributor-resume' ) : esc_html__( 'Plugin', 'contributor-resume' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Active installs', 'contributor-resume' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Rating', 'contributor-resume' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Version', 'contributor-resume' ); ?></th>
						<?php if ( ! $is_theme ) : ?>
							<th scope="col"><?php esc_html_e( 'Tested up to', 'contributor-resume' ); ?></th>
						<?php endif; ?>
						<th scope="col"><?php esc_html_e( 'Updated', 'contributor-resume' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $rows as $row ) :
						$reading = $row['reading'];
						$updated = $reading && $reading->last_updated ? strtotime( $reading->last_updated . ' UTC' ) : 0;
						?>
						<tr>
							<td>
								<div class="cresume-stats-rival-name">
									<?php self::rival_icon( $row['icon'], $row['name'] ); ?>
									<div>
										<a href="<?php echo esc_url( 'https://wordpress.org/' . ( $is_theme ? 'themes' : 'plugins' ) . '/' . rawurlencode( $row['slug'] ) . '/' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Cresume_Stats_Query::short_name( $row['name'] ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'contributor-resume' ); ?></span></a>
										<span class="cresume-stats-sub"><?php echo esc_html( $row['slug'] ); ?></span>
										<?php if ( $row['leader'] ) : ?>
											<span class="cresume-stats-chip cresume-stats-chip--info"><?php esc_html_e( 'Leader', 'contributor-resume' ); ?></span>
										<?php endif; ?>
										<?php if ( $row['own'] ) : ?>
											<span class="cresume-stats-chip"><?php esc_html_e( 'Yours', 'contributor-resume' ); ?></span>
										<?php endif; ?>
										<?php if ( 1 === $row['status'] ) : ?>
											<span class="cresume-stats-chip cresume-stats-chip--warn">
												<?php
												echo esc_html(
													'' !== $row['closed_on']
														/* translators: 1: date, 2: reason, such as «Security issue» */
														? sprintf( __( 'Closed on %1$s: %2$s', 'contributor-resume' ), wp_date( get_option( 'date_format' ), strtotime( $row['closed_on'] . ' 00:00:00 UTC' ) ), Cresume_Stats_Rivals::reason_label( $row['reason'] ) )
														: Cresume_Stats_Rivals::reason_label( $row['reason'] )
												);
												?>
											</span>
										<?php elseif ( 2 === $row['status'] ) : ?>
											<span class="cresume-stats-chip cresume-stats-chip--warn"><?php esc_html_e( 'Not found on WordPress.org', 'contributor-resume' ); ?></span>
										<?php endif; ?>
										<?php if ( $editable ) : ?>
											<div class="row-actions visible cresume-stats-rival-actions">
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
													<input type="hidden" name="action" value="cresume_stats_rival_leader" />
													<input type="hidden" name="item" value="<?php echo esc_attr( $item->id ); ?>" />
													<input type="hidden" name="slug" value="<?php echo esc_attr( $row['slug'] ); ?>" />
													<input type="hidden" name="leader" value="<?php echo $row['leader'] ? '0' : '1'; ?>" />
													<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $leader ); ?>" />
													<button type="submit" class="button-link"><?php echo $row['leader'] ? esc_html__( 'Not a leader', 'contributor-resume' ) : esc_html__( 'Mark as leader', 'contributor-resume' ); ?></button>
												</form>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
													<input type="hidden" name="action" value="cresume_stats_rival_remove" />
													<input type="hidden" name="item" value="<?php echo esc_attr( $item->id ); ?>" />
													<input type="hidden" name="slug" value="<?php echo esc_attr( $row['slug'] ); ?>" />
													<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $remove ); ?>" />
													<button type="submit" class="button-link button-link-delete">
														<?php esc_html_e( 'Remove', 'contributor-resume' ); ?>
														<span class="screen-reader-text"><?php echo esc_html( Cresume_Stats_Query::short_name( $row['name'] ) ); ?></span>
													</button>
												</form>
											</div>
										<?php endif; ?>
									</div>
								</div>
							</td>
							<td class="num"><?php echo $reading ? esc_html( number_format_i18n( (int) $reading->installs ) . '+' ) : '&mdash;'; ?></td>
							<td class="num">
								<?php if ( $reading && (int) $reading->num_ratings > 0 ) : ?>
									<?php echo esc_html( number_format_i18n( (int) $reading->rating / 20, 1 ) ); ?> ★ <span class="cresume-stats-sub">(<?php echo esc_html( number_format_i18n( (int) $reading->num_ratings ) ); ?>)</span>
								<?php else : ?>
									&mdash;
								<?php endif; ?>
							</td>
							<td><?php echo $reading && '' !== (string) $reading->version ? esc_html( $reading->version ) : '&mdash;'; ?></td>
							<?php if ( ! $is_theme ) : ?>
								<td><?php echo $reading && '' !== (string) $reading->tested ? esc_html( $reading->tested ) : '&mdash;'; ?></td>
							<?php endif; ?>
							<td>
								<?php
								if ( $updated ) {
									/* translators: %s: time since, such as «3 days» */
									echo esc_html( sprintf( __( '%s ago', 'contributor-resume' ), human_time_diff( $updated ) ) );
								} else {
									echo '&mdash;';
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * One suggestion: who it is, why it is there and what can be done with it.
	 *
	 * @param array  $cand   Row of Cresume_Stats_Rivals::suggest().
	 * @param object $item   Own item row.
	 * @param int    $of     Keywords with data.
	 * @param bool   $leader Whether it is a leader.
	 * @param bool   $full   Whether the item has no room for more.
	 * @param string $add    Nonce of the add handler.
	 * @param string $hide   Nonce of the hide handler.
	 * @param bool   $extra  Whether it waits behind «Show more» (1.6.1).
	 */
	private static function suggestion( array $cand, $item, $of, $leader, $full, $add, $hide, $extra = false ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $item->type;
		$name     = '' !== $cand['name'] ? Cresume_Stats_Query::short_name( $cand['name'] ) : $cand['slug'];
		$chips    = self::reason_chips( $cand, $of, $leader );

		/* translators: 1: slug, 2: active installs */
		$meta = sprintf( __( '%1$s · %2$s+ installs', 'contributor-resume' ), $cand['slug'], number_format_i18n( (int) $cand['installs'] ) );
		?>
		<li class="cresume-stats-suggest-card<?php echo $extra ? ' cresume-stats-suggest-extra' : ''; ?>"<?php echo $extra ? ' hidden' : ''; ?>>
			<?php self::rival_icon( '', $name ); ?>
			<div class="cresume-stats-suggest-body">
				<a href="<?php echo esc_url( 'https://wordpress.org/' . ( $is_theme ? 'themes' : 'plugins' ) . '/' . rawurlencode( $cand['slug'] ) . '/' ); ?>" target="_blank" rel="noopener noreferrer"><strong><?php echo esc_html( $name ); ?></strong><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'contributor-resume' ); ?></span></a>
				<span class="cresume-stats-sub"><?php echo esc_html( $meta ); ?></span>
				<?php self::chips( $chips ); ?>
			</div>
			<div class="cresume-stats-suggest-actions">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cresume_stats_rival_add" />
					<input type="hidden" name="item" value="<?php echo esc_attr( $item->id ); ?>" />
					<input type="hidden" name="competitor" value="<?php echo esc_attr( $cand['slug'] ); ?>" />
					<input type="hidden" name="leader" value="<?php echo $leader ? '1' : '0'; ?>" />
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $add ); ?>" />
					<button type="submit" class="button<?php echo $leader ? '' : ' button-primary'; ?>"<?php disabled( $full ); ?>>
						<?php echo $leader ? esc_html__( 'Add as leader', 'contributor-resume' ) : esc_html__( 'Add', 'contributor-resume' ); ?>
						<span class="screen-reader-text"><?php echo esc_html( $name ); ?></span>
					</button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cresume_stats_rival_hide" />
					<input type="hidden" name="item" value="<?php echo esc_attr( $item->id ); ?>" />
					<input type="hidden" name="slug" value="<?php echo esc_attr( $cand['slug'] ); ?>" />
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $hide ); ?>" />
					<button type="submit" class="button-link">
						<?php esc_html_e( 'Hide', 'contributor-resume' ); ?>
						<span class="screen-reader-text"><?php echo esc_html( $name ); ?></span>
					</button>
				</form>
			</div>
		</li>
		<?php
	}

	/**
	 * Why a plugin or theme competes with an own item, as chips: in how many of
	 * its keywords it ranks (or is number one, for a leader), in how many it is
	 * above, its best place and, if it passed the item lately, when. The same
	 * for a suggestion and, since 1.6.1, for a result of the search.
	 *
	 * @param array $cand   Row of Cresume_Stats_Rivals::suggest().
	 * @param int   $of     Keywords with data.
	 * @param bool  $leader Whether it is a leader.
	 * @return array[] [modifier, text] pairs.
	 */
	private static function reason_chips( array $cand, $of, $leader ) {
		$chips = array();

		if ( $leader ) {
			/* translators: 1: keywords where it is number one, 2: keywords with data */
			$chips[] = array( 'warn', sprintf( __( 'Number 1 in %1$s of your %2$s keywords', 'contributor-resume' ), number_format_i18n( (int) $cand['first'] ), number_format_i18n( (int) $of ) ) );
		} else {
			/* translators: 1: keywords where it ranks, 2: keywords with data */
			$chips[] = array( 'info', sprintf( __( 'In %1$s of your %2$s keywords', 'contributor-resume' ), number_format_i18n( (int) $cand['keywords'] ), number_format_i18n( (int) $of ) ) );
		}

		if ( $cand['above'] ) {
			/* translators: %s: keywords where it ranks above */
			$chips[] = array( '', sprintf( __( 'Above you in %s', 'contributor-resume' ), number_format_i18n( (int) $cand['above'] ) ) );
		}

		/* translators: 1: position, 2: keyword */
		$chips[] = array( '', sprintf( __( '#%1$s for “%2$s”', 'contributor-resume' ), number_format_i18n( (int) $cand['best'] ), $cand['best_label'] ) );

		if ( '' !== $cand['passed_on'] ) {
			/* translators: %s: date */
			$chips[] = array( 'warn', sprintf( __( 'Passed you on %s', 'contributor-resume' ), wp_date( get_option( 'date_format' ), strtotime( $cand['passed_on'] . ' 00:00:00 UTC' ) ) ) );
		}

		return $chips;
	}

	/**
	 * Print chips built by reason_chips() or by hand.
	 *
	 * @param array[] $chips [modifier, text] pairs; the modifier is one of '', 'info' or 'warn'.
	 */
	private static function chips( array $chips ) {
		if ( ! $chips ) {
			return;
		}
		?>
		<span class="cresume-stats-reasons">
			<?php foreach ( $chips as $chip ) : ?>
				<span class="cresume-stats-chip<?php echo in_array( $chip[0], array( 'info', 'warn' ), true ) ? ' cresume-stats-chip--' . esc_attr( $chip[0] ) : ''; ?>"><?php echo esc_html( $chip[1] ); ?></span>
			<?php endforeach; ?>
		</span>
		<?php
	}

	/**
	 * The icon of a plugin or theme, or its initial when there is none.
	 *
	 * @param string $icon Icon address.
	 * @param string $name Name.
	 */
	private static function rival_icon( $icon, $name ) {
		if ( '' !== $icon ) {
			printf( '<img class="cresume-stats-rival-icon" src="%s" alt="" width="32" height="32" loading="lazy" />', esc_url( $icon ) );
			return;
		}

		printf( '<span class="cresume-stats-rival-icon cresume-stats-rival-initial" aria-hidden="true">%s</span>', esc_html( mb_strtoupper( mb_substr( (string) $name, 0, 1, 'UTF-8' ), 'UTF-8' ) ) );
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
		$quiet    = Cresume_Stats_Admin::quiet_items( $state );
		$total    = Cresume_Stats_Store::events_count( $state['type'], $since, $topic, $item_id, $quiet );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$paged    = min( max( 1, (int) $state['paged'] ), $pages );
		$events   = $total ? Cresume_Stats_Store::events_page( $state['type'], $since, $topic, $per_page, ( $paged - 1 ) * $per_page, $item_id, $quiet ) : array();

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

			<?php if ( Cresume_Stats_Rivals::item_ids_with_rivals() ) : ?>
				<p class="cresume-stats-overtakes">
					<span class="cresume-stats-overtakes__label"><?php esc_html_e( 'Overtakes:', 'contributor-resume' ); ?></span>
					<?php
					$modes = array(
						'rivals' => __( 'Only from competitors', 'contributor-resume' ),
						'all'    => __( 'All', 'contributor-resume' ),
					);

					foreach ( $modes as $mode => $label ) :
						?>
						<a href="<?php echo esc_url( Cresume_Stats_Admin::view_url( $state, array( 'ov' => $mode ) ) ); ?>" class="button button-small<?php echo $mode === $state['ov'] ? ' button-primary' : ''; ?>"<?php echo $mode === $state['ov'] ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
					<span class="description"><?php esc_html_e( 'For a plugin or theme with competitors, the first choice leaves out the overtakes of other neighbours: how its competitors pass it is under Competitors.', 'contributor-resume' ); ?></span>
				</p>
			<?php endif; ?>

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
			'competitors'   => __( 'Competitors', 'contributor-resume' ),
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
