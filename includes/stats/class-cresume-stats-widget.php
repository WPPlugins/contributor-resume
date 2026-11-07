<?php
/**
 * Stats module: dashboard widget.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * «WordPress.org stats» on the dashboard, for users who manage the site.
 *
 * It reads the stats tables only: opening the dashboard makes no request to
 * WordPress.org. Each user configures their own copy (per site, with
 * update_user_option(), wp-includes/user.php:816-817) through core's
 * «Configure». Core only offers «Configure» to users with `edit_dashboard`
 * (wp-admin/includes/dashboard.php:201), verifies its nonce before calling the
 * control (:152-157) and redirects after it; the control verifies that nonce
 * again anyway, so it never trusts being called from that one path.
 * `dashboard_widget_options`, where core's own RSS widget saves (:1302), is
 * shared by the whole site and is not used.
 */
class Cresume_Stats_Widget {

	/**
	 * Widget id.
	 *
	 * @var string
	 */
	const ID = 'cresume_stats';

	/**
	 * User option (prefixed with the site by update_user_option()).
	 *
	 * @var string
	 */
	const META = 'cresume_stats_widget';

	/**
	 * Allowed values.
	 */
	const LAYOUTS = array( 'summary', 'list', 'item', 'alerts', 'competitors' );
	const PERIODS = array( 7, 30, 90 );
	const SORTS   = array( 'installs', 'downloads', 'change', 'rating' );
	const ROWS    = array( 5, 10, 15, 20 );
	const FIGURES = array( 'installs', 'downloads', 'rating', 'support', 'latest', 'best', 'packs' );

	/**
	 * Own item shown by the Competitors layout, for the link of the footer.
	 *
	 * @var int
	 */
	private $rival_item = 0;

	/**
	 * Default view of the Stats screen, for the links of one render.
	 *
	 * @var array|null
	 */
	private static $base = null;

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current user gets the widget.
	 *
	 * @return bool
	 */
	private static function available() {
		return Cresume_Stats::enabled() && current_user_can( 'manage_options' ) && Cresume_Stats_Schema::is_current();
	}

	/**
	 * Add the widget.
	 */
	public function register() {
		if ( ! self::available() ) {
			return;
		}

		wp_add_dashboard_widget(
			self::ID,
			__( 'WordPress.org stats', 'contributor-resume' ),
			array( $this, 'render' ),
			array( $this, 'control' )
		);
	}

	/**
	 * Styles on the dashboard only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'index.php' !== $hook_suffix || ! self::available() ) {
			return;
		}

		wp_enqueue_style( 'cresume-stats', CRESUME_URL . 'assets/css/stats.css', array(), CRESUME_VERSION );
	}

	/*
	 * Configuration.
	 */

	/**
	 * Defaults, resolved here and never stored.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'layout'  => 'summary',
			'item'    => 0,
			'days'    => 7,
			'sort'    => 'installs',
			'rows'    => 5,
			'scope'   => 'all',
			'picked'  => array(),
			'figures' => array( 'installs', 'downloads', 'rating', 'support', 'best' ),
			'alerts'  => true,
		);
	}

	/**
	 * Configuration of a user on this site.
	 *
	 * @param int $user_id User id (0 = current user).
	 * @return array
	 */
	public static function config( $user_id = 0 ) {
		$saved = get_user_option( self::META, $user_id ? $user_id : get_current_user_id() );

		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Keep only allowed values. Items must be tracked on this site.
	 *
	 * @param mixed $raw Posted configuration.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::defaults();
		$tracked  = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$tracked[ (int) $item->id ] = true;
		}

		// Arrays where text is expected come out as '' (1.6.0): a forged
		// `layout[]` gave «Array to string conversion» before.
		$layout = isset( $raw['layout'] ) ? self::text( $raw['layout'] ) : '';
		$days   = isset( $raw['days'] ) && is_scalar( $raw['days'] ) ? (int) $raw['days'] : 0;
		$sort   = isset( $raw['sort'] ) ? self::text( $raw['sort'] ) : '';
		$rows   = isset( $raw['rows'] ) && is_scalar( $raw['rows'] ) ? (int) $raw['rows'] : 0;
		$item   = isset( $raw['item'] ) ? self::id( $raw['item'] ) : 0;
		$picked = array();

		foreach ( ( isset( $raw['picked'] ) ? (array) $raw['picked'] : array() ) as $id ) {
			$id = self::id( $id );

			if ( isset( $tracked[ $id ] ) ) {
				$picked[ $id ] = $id;
			}
		}

		$figures = array();

		foreach ( ( isset( $raw['figures'] ) ? (array) $raw['figures'] : array() ) as $figure ) {
			$figure = sanitize_key( self::text( $figure ) );

			if ( in_array( $figure, self::FIGURES, true ) ) {
				$figures[ $figure ] = $figure;
			}
		}

		return array(
			'layout'  => in_array( $layout, self::LAYOUTS, true ) ? $layout : $defaults['layout'],
			'item'    => isset( $tracked[ $item ] ) ? $item : 0,
			'days'    => in_array( $days, self::PERIODS, true ) ? $days : $defaults['days'],
			'sort'    => in_array( $sort, self::SORTS, true ) ? $sort : $defaults['sort'],
			'rows'    => in_array( $rows, self::ROWS, true ) ? $rows : $defaults['rows'],
			'scope'   => ( isset( $raw['scope'] ) && 'picked' === $raw['scope'] ) ? 'picked' : 'all',
			'picked'  => array_values( array_slice( $picked, 0, 100 ) ),
			'figures' => array_values( $figures ),
			'alerts'  => ! empty( $raw['alerts'] ),
		);
	}

	/**
	 * A posted value as text, or '' when it is not a single value.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	private static function text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A positive id as posted, or 0. Validated, not coerced: absint() would
	 * turn a forged «-5» into the id of a real item (caught by J4).
	 *
	 * @param mixed $value Posted value.
	 * @return int
	 */
	private static function id( $value ) {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : 0;
	}

	/**
	 * Core's «Configure»: save on POST, print the fields otherwise (core wraps
	 * them in its form with its nonce and the Save button).
	 *
	 * @param mixed $unused Unused (core passes '').
	 * @param array $box    Widget box.
	 */
	public function control( $unused = '', $box = array() ) {
		if ( isset( $_POST['widget_id'] ) ) {
			// Core verified this nonce before calling (dashboard.php:153); checked again here.
			check_admin_referer( 'edit-dashboard-widget_' . self::ID, 'dashboard-widget-nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$raw = ( isset( $_POST['cresume_stats_widget'] ) && is_array( $_POST['cresume_stats_widget'] ) )
				? map_deep( wp_unslash( $_POST['cresume_stats_widget'] ), 'sanitize_text_field' )
				: array();

			update_user_option( get_current_user_id(), self::META, self::sanitize( $raw ) );
			return;
		}

		$this->form( self::config() );
	}

	/**
	 * Configure fields.
	 *
	 * @param array $config Configuration.
	 */
	private function form( array $config ) {
		$items   = Cresume_Stats_Store::tracked_items();
		$name    = self::META;
		$layouts = array(
			'summary' => __( 'Summary and list', 'contributor-resume' ),
			'list'    => __( 'List only', 'contributor-resume' ),
			'item'    => __( 'One plugin', 'contributor-resume' ),
			'alerts'      => __( 'Alerts only', 'contributor-resume' ),
			'competitors' => __( 'Competitors', 'contributor-resume' ),
		);
		$sorts   = array(
			'installs'  => __( 'Active installs', 'contributor-resume' ),
			'downloads' => __( 'Downloads', 'contributor-resume' ),
			'change'    => __( 'Change', 'contributor-resume' ),
			'rating'    => __( 'Rating', 'contributor-resume' ),
		);
		$figures = array(
			'installs'  => __( 'Active installs', 'contributor-resume' ),
			'downloads' => __( 'Downloads', 'contributor-resume' ),
			'rating'    => __( 'Rating', 'contributor-resume' ),
			'support'   => __( 'Support threads', 'contributor-resume' ),
			'latest'    => __( 'On latest version', 'contributor-resume' ),
			'best'      => __( 'Best search position', 'contributor-resume' ),
			'packs'     => __( 'Language packs', 'contributor-resume' ),
		);
		?>
		<div class="cresume-stats-widget-form">
			<fieldset>
				<legend><?php esc_html_e( 'Layout', 'contributor-resume' ); ?></legend>
				<?php foreach ( $layouts as $key => $label ) : ?>
					<label class="cresume-inline">
						<input type="radio" name="<?php echo esc_attr( $name ); ?>[layout]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $config['layout'], $key ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<p class="cresume-stats-widget-form__row">
				<span>
					<label for="cresume-stats-widget-item"><?php esc_html_e( 'For «One plugin» and «Competitors»', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-widget-item" name="<?php echo esc_attr( $name ); ?>[item]">
						<option value="0"><?php esc_html_e( 'The one with the most installs', 'contributor-resume' ); ?></option>
						<?php foreach ( $items as $item ) : ?>
							<option value="<?php echo esc_attr( $item->id ); ?>" <?php selected( (int) $config['item'], (int) $item->id ); ?>><?php echo esc_html( Cresume_Stats_Query::short_name( $item->name ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
				<span>
					<label for="cresume-stats-widget-days"><?php esc_html_e( 'Period', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-widget-days" name="<?php echo esc_attr( $name ); ?>[days]">
						<?php foreach ( self::PERIODS as $days ) : ?>
							<option value="<?php echo esc_attr( $days ); ?>" <?php selected( (int) $config['days'], $days ); ?>><?php echo esc_html( Cresume_Stats_Query::period_label( $days ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
			</p>

			<p class="cresume-stats-widget-form__row">
				<span>
					<label for="cresume-stats-widget-sort"><?php esc_html_e( 'Sort list by', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-widget-sort" name="<?php echo esc_attr( $name ); ?>[sort]">
						<?php foreach ( $sorts as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $config['sort'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
				<span>
					<label for="cresume-stats-widget-rows"><?php esc_html_e( 'Rows', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-widget-rows" name="<?php echo esc_attr( $name ); ?>[rows]">
						<?php foreach ( self::ROWS as $rows ) : ?>
							<option value="<?php echo esc_attr( $rows ); ?>" <?php selected( (int) $config['rows'], $rows ); ?>><?php echo esc_html( number_format_i18n( $rows ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
			</p>

			<fieldset>
				<legend><?php esc_html_e( 'Plugins and themes', 'contributor-resume' ); ?></legend>
				<label class="cresume-inline">
					<input type="radio" name="<?php echo esc_attr( $name ); ?>[scope]" value="all" <?php checked( $config['scope'], 'all' ); ?> />
					<?php esc_html_e( 'All of mine', 'contributor-resume' ); ?>
				</label>
				<label class="cresume-inline">
					<input type="radio" name="<?php echo esc_attr( $name ); ?>[scope]" value="picked" <?php checked( $config['scope'], 'picked' ); ?> />
					<?php esc_html_e( 'Only the ones I pick', 'contributor-resume' ); ?>
				</label>
				<div class="cresume-stats-widget-form__pick">
					<?php foreach ( $items as $item ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[picked][]" value="<?php echo esc_attr( $item->id ); ?>" <?php checked( in_array( (int) $item->id, array_map( 'intval', (array) $config['picked'] ), true ) ); ?> />
							<?php echo esc_html( Cresume_Stats_Query::short_name( $item->name ) ); ?>
						</label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'With none picked, the widget shows all of them.', 'contributor-resume' ); ?></p>
				</div>
			</fieldset>

			<fieldset>
				<legend><?php esc_html_e( 'Figures', 'contributor-resume' ); ?></legend>
				<?php foreach ( $figures as $key => $label ) : ?>
					<label class="cresume-inline">
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[figures][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $config['figures'], true ) ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<p>
				<label class="cresume-inline">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[alerts]" value="1" <?php checked( ! empty( $config['alerts'] ) ); ?> />
					<?php esc_html_e( 'Show what needs attention', 'contributor-resume' ); ?>
				</label>
			</p>

			<p class="description"><?php esc_html_e( 'Saved for your user only. Hide the widget any time from Screen Options.', 'contributor-resume' ); ?></p>
		</div>
		<?php
	}

	/*
	 * Rendering.
	 */

	/**
	 * Print the widget.
	 */
	public function render() {
		$config = self::config();
		$items  = self::items( $config );
		?>
		<div class="cresume-stats-widget">
			<?php
			if ( ! $items && Cresume_Stats_Collector::is_running() ) {
				echo '<p>' . esc_html__( 'The first collection is running. The figures appear here when it finishes.', 'contributor-resume' ) . '</p>';
			} elseif ( ! $items ) {
				echo '<p>' . esc_html__( 'Nothing collected yet.', 'contributor-resume' ) . '</p>';
			} else {
				switch ( $config['layout'] ) {
					case 'item':
						$this->render_item( $config );
						break;

					case 'alerts':
						$this->render_alerts( $items, $config, 8 );
						break;

					case 'competitors':
						$this->render_competitors( $items, $config );
						break;

					case 'list':
						$this->render_list( $items, $config );
						if ( $config['alerts'] ) {
							$this->render_alerts( $items, $config, 3 );
						}
						break;

					default:
						$this->render_tiles( $items, $config );
						$this->render_list( $items, $config );
						if ( $config['alerts'] ) {
							$this->render_alerts( $items, $config, 3 );
						}
				}
			}

			$this->render_footer( $config );
			?>
		</div>
		<?php
	}

	/**
	 * Tracked items of both types for the configured period and scope.
	 *
	 * @param array $config Configuration.
	 * @return array[] Keyed by id.
	 */
	private static function items( array $config ) {
		$items = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			foreach ( Cresume_Stats_Query::items( $type, $config['days'] ) as $id => $item ) {
				$items[ $id ] = $item;
			}
		}

		// «Only the ones I pick» with none picked would leave the widget empty.
		if ( 'picked' === $config['scope'] && $config['picked'] ) {
			$items = array_intersect_key( $items, array_flip( array_map( 'intval', (array) $config['picked'] ) ) );
		}

		return $items;
	}

	/**
	 * Whether a figure is on.
	 *
	 * @param array  $config Configuration.
	 * @param string $figure Figure key.
	 * @return bool
	 */
	private static function shows( array $config, $figure ) {
		return in_array( $figure, (array) $config['figures'], true );
	}

	/**
	 * Summary tiles.
	 *
	 * @param array[] $items  Items.
	 * @param array   $config Configuration.
	 */
	private function render_tiles( array $items, array $config ) {
		$totals = Cresume_Stats_Query::totals( $items, array() );
		$tiles  = array();

		if ( self::shows( $config, 'installs' ) ) {
			$tiles[] = array( __( 'Active installs', 'contributor-resume' ), number_format_i18n( $totals['installs'] ) . '+', '', 0 );
		}

		if ( self::shows( $config, 'downloads' ) ) {
			$tiles[] = array(
				/* translators: %s: period, e.g. "7 days" */
				sprintf( __( 'Downloads · %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $config['days'] ) ),
				number_format_i18n( $totals['cur'] ),
				'delta',
				$totals['delta'],
			);
		}

		if ( self::shows( $config, 'rating' ) && null !== $totals['rating'] ) {
			$tiles[] = array( __( 'Average rating', 'contributor-resume' ), number_format_i18n( $totals['rating'], 2 ) . ' ★', '', 0 );
		}

		if ( self::shows( $config, 'support' ) && $totals['support_threads'] ) {
			$tiles[] = array(
				__( 'Support resolved', 'contributor-resume' ),
				/* translators: 1: resolved threads, 2: total threads */
				sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $totals['support_resolved'] ), number_format_i18n( $totals['support_threads'] ) ),
				'open',
				$totals['support_threads'] - $totals['support_resolved'],
			);
		}

		if ( self::shows( $config, 'packs' ) ) {
			$tiles[] = array( __( 'Language packs', 'contributor-resume' ), number_format_i18n( $totals['packs'] ), '', 0 );
		}

		if ( ! $tiles ) {
			return;
		}
		?>
		<div class="cresume-stats-widget__tiles">
			<?php foreach ( $tiles as $tile ) : ?>
				<div class="cresume-stats-tile">
					<span class="cresume-stats-tile__label"><?php echo esc_html( $tile[0] ); ?></span>
					<span class="cresume-stats-tile__value"><?php echo esc_html( $tile[1] ); ?></span>
					<?php if ( 'delta' === $tile[2] && null !== $tile[3] ) : ?>
						<span class="cresume-stats-tile__sub"><?php echo wp_kses( Cresume_Stats_View::delta_cell( $tile[3] ), self::allowed_spans() ); ?></span>
					<?php elseif ( 'open' === $tile[2] && $tile[3] > 0 ) : ?>
						<span class="cresume-stats-chip cresume-stats-chip--warn">
							<?php
							/* translators: %d: open support threads */
							echo esc_html( sprintf( _n( '%d open', '%d open', $tile[3], 'contributor-resume' ), $tile[3] ) );
							?>
						</span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * The list of items.
	 *
	 * @param array[] $items  Items.
	 * @param array   $config Configuration.
	 */
	private function render_list( array $items, array $config ) {
		$sort = $config['sort'];

		uasort(
			$items,
			function ( $a, $b ) use ( $sort ) {
				switch ( $sort ) {
					case 'downloads':
						return $b['cur'] <=> $a['cur'];
					case 'change':
						return ( null === $b['delta'] ? -INF : $b['delta'] ) <=> ( null === $a['delta'] ? -INF : $a['delta'] );
					case 'rating':
						return array( $b['num_ratings'] ? $b['rating'] : -1, $b['num_ratings'] ) <=> array( $a['num_ratings'] ? $a['rating'] : -1, $a['num_ratings'] );
					default:
						return (int) $b['installs'] <=> (int) $a['installs'];
				}
			}
		);

		$items  = array_slice( $items, 0, (int) $config['rows'], true );
		$labels = array(
			'installs'  => __( 'active installs', 'contributor-resume' ),
			'downloads' => __( 'downloads', 'contributor-resume' ),
			'change'    => __( 'change', 'contributor-resume' ),
			'rating'    => __( 'rating', 'contributor-resume' ),
		);
		?>
		<h3 class="cresume-stats-widget__h">
			<?php
			/* translators: 1: number of rows, 2: sort criterion, e.g. "active installs" */
			echo esc_html( sprintf( __( 'Top %1$d by %2$s', 'contributor-resume' ), count( $items ), $labels[ $sort ] ) );
			?>
		</h3>
		<ul class="cresume-stats-widget__list">
			<?php foreach ( $items as $item ) : ?>
				<li>
					<?php if ( $item['icon'] ) : ?>
						<img class="cresume-stats-icon" src="<?php echo esc_url( $item['icon'] ); ?>" alt="" width="32" height="32" loading="lazy" />
					<?php else : ?>
						<span class="cresume-stats-icon cresume-stats-icon--empty" aria-hidden="true"></span>
					<?php endif; ?>
					<span class="cresume-stats-widget__main">
						<a href="<?php echo esc_url( self::item_url( $item ) ); ?>"><?php echo esc_html( Cresume_Stats_Query::short_name( $item['name'] ) ); ?></a>
						<span class="cresume-stats-sub"><?php echo esc_html( implode( ' · ', self::facts( $item, $config ) ) ); ?></span>
					</span>
					<?php if ( self::shows( $config, 'downloads' ) ) : ?>
						<span class="cresume-stats-widget__trend">
							<?php Cresume_Stats_Chart::spark( $item['series'], 64, 22, __( 'Downloads per day', 'contributor-resume' ) ); ?>
						</span>
						<span class="cresume-stats-widget__num">
							<strong><?php echo esc_html( number_format_i18n( $item['cur'] ) ); ?></strong>
							<?php echo wp_kses( Cresume_Stats_View::delta_cell( $item['delta'] ), self::allowed_spans() ); ?>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Facts line of a row.
	 *
	 * @param array $item   Item.
	 * @param array $config Configuration.
	 * @return string[]
	 */
	private static function facts( array $item, array $config ) {
		$facts = array();

		if ( self::shows( $config, 'installs' ) && null !== $item['installs'] ) {
			/* translators: %s: active installs, e.g. "9,000+" */
			$facts[] = sprintf( __( '%s installs', 'contributor-resume' ), number_format_i18n( $item['installs'] ) . '+' );
		}

		if ( self::shows( $config, 'rating' ) && $item['num_ratings'] ) {
			$facts[] = '★ ' . number_format_i18n( $item['rating'], 1 );
		}

		if ( self::shows( $config, 'support' ) && $item['support_threads'] ) {
			/* translators: 1: resolved threads, 2: total threads */
			$facts[] = sprintf( __( '%1$d/%2$d support', 'contributor-resume' ), (int) $item['support_resolved'], $item['support_threads'] );
		}

		if ( self::shows( $config, 'latest' ) && 'ok' === $item['latest']['state'] ) {
			/* translators: 1: percentage, 2: major.minor version */
			$facts[] = sprintf( __( '%1$s%% on %2$s', 'contributor-resume' ), number_format_i18n( $item['latest']['share'], 0 ), $item['latest']['key'] );
		}

		if ( self::shows( $config, 'best' ) && $item['best'] ) {
			/* translators: 1: position, 2: search keyword */
			$facts[] = sprintf( __( '#%1$d “%2$s”', 'contributor-resume' ), $item['best']['position'], $item['best']['label'] );
		}

		if ( self::shows( $config, 'packs' ) && $item['packs'] ) {
			/* translators: %s: number of language packs */
			$facts[] = sprintf( _n( '%s language pack', '%s language packs', $item['packs'], 'contributor-resume' ), number_format_i18n( $item['packs'] ) );
		}

		return $facts;
	}

	/**
	 * One plugin.
	 *
	 * @param array $config Configuration.
	 */
	private function render_item( array $config ) {
		$all  = self::items( array_merge( $config, array( 'scope' => 'all' ) ) );
		$item = ( $config['item'] && isset( $all[ $config['item'] ] ) ) ? $all[ $config['item'] ] : null;

		if ( ! $item ) {
			uasort(
				$all,
				function ( $a, $b ) {
					return (int) $b['installs'] <=> (int) $a['installs'];
				}
			);
			$item = reset( $all );
		}

		if ( ! $item ) {
			return;
		}

		// The chart covers at least 30 days, whatever the period of the figures.
		$days  = max( 30, (int) $config['days'] );
		$chart = Cresume_Stats_Query::items( $item['type'], $days );
		$chart = isset( $chart[ $item['id'] ] ) ? $chart[ $item['id'] ]['series'] : $item['series'];
		$facts = array();

		if ( '' !== $item['version'] ) {
			/* translators: %s: version number */
			$facts[] = sprintf( __( 'Version %s', 'contributor-resume' ), $item['version'] );
		}

		if ( $item['last_updated'] ) {
			/* translators: %s: human time difference, e.g. "3 days" */
			$facts[] = sprintf( __( 'updated %s ago', 'contributor-resume' ), human_time_diff( strtotime( $item['last_updated'] . ' UTC' ) ) );
		}
		?>
		<div class="cresume-stats-widget__head">
			<?php if ( $item['icon'] ) : ?>
				<img class="cresume-stats-icon" src="<?php echo esc_url( $item['icon'] ); ?>" alt="" width="40" height="40" />
			<?php endif; ?>
			<span>
				<a href="<?php echo esc_url( self::item_url( $item ) ); ?>"><strong><?php echo esc_html( $item['name'] ); ?></strong></a>
				<span class="cresume-stats-sub"><?php echo esc_html( implode( ' · ', $facts ) ); ?></span>
				<?php self::rank_line( $item, $config ); ?>
			</span>
		</div>
		<?php
		$this->render_tiles( array( $item['id'] => $item ), $config );
		?>
		<h3 class="cresume-stats-widget__h">
			<?php
			/* translators: %s: period, e.g. "30 days" */
			echo esc_html( sprintf( __( 'Downloads per day · %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $days ) ) );
			?>
		</h3>
		<?php
		Cresume_Stats_Chart::area(
			$chart,
			array(
				/* translators: 1: plugin name, 2: period */
				'title' => sprintf( __( 'Downloads per day of %1$s, %2$s', 'contributor-resume' ), $item['name'], Cresume_Stats_Query::period_label( $days ) ),
				'class' => 'cresume-chart--widget',
			)
		);

		if ( $config['alerts'] ) {
			$this->render_alerts( array( $item['id'] => $item ), $config, 3 );
		}
	}

	/**
	 * Notes of the items.
	 *
	 * @param array[] $items   Items.
	 * @param array   $config  Configuration.
	 * @param int     $visible Notes shown before «Show more».
	 */
	private function render_alerts( array $items, array $config, $visible ) {
		$alerts = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			$of_type = array_filter(
				$items,
				function ( $item ) use ( $type ) {
					return $item['type'] === $type;
				}
			);

			if ( $of_type ) {
				$alerts = array_merge( $alerts, Cresume_Stats_Query::alerts( $of_type, $type, $config['days'] ) );
			}
		}
		?>
		<h3 class="cresume-stats-widget__h"><?php esc_html_e( 'Needs attention', 'contributor-resume' ); ?></h3>
		<?php
		Cresume_Stats_View::alerts( $alerts, $visible );
	}

	/**
	 * Competitors (1.6.0): one plugin or theme against the ones its author
	 * chose. The configured item when it has competitors; otherwise the one
	 * with the most active installs among those that have some. Two figures,
	 * the downloads of the period of each (the own one marked) and the last
	 * three competitor alerts. Names come from WordPress.org: all of it is text.
	 *
	 * @param array[] $items  Items in scope.
	 * @param array   $config Configuration.
	 */
	private function render_competitors( array $items, array $config ) {
		$with = Cresume_Stats_Rivals::item_ids_with_rivals();
		$all  = self::items( array_merge( $config, array( 'scope' => 'all' ) ) );
		$id   = ( $config['item'] && in_array( (int) $config['item'], $with, true ) ) ? (int) $config['item'] : 0;

		if ( ! $id ) {
			$best = -1;

			foreach ( $with as $candidate ) {
				if ( isset( $all[ $candidate ] ) && (int) $all[ $candidate ]['installs'] > $best ) {
					$best = (int) $all[ $candidate ]['installs'];
					$id   = $candidate;
				}
			}
		}

		$row = $id ? Cresume_Stats_Store::item( $id ) : null;

		if ( ! $row || ! isset( $all[ $id ] ) ) {
			$first = $items ? reset( $items ) : null;
			?>
			<p><?php esc_html_e( 'No competitors yet. Choose the plugins you compete with to see them here, against yours.', 'contributor-resume' ); ?></p>
			<?php if ( $first ) : ?>
				<p>
					<a class="button" href="<?php echo esc_url( Cresume_Stats_Admin::view_url( Cresume_Stats_Admin::default_state(), array( 'view' => 'rivals', 'item' => $first['id'], 'type' => $first['type'] ) ) ); ?>">
						<?php esc_html_e( 'Choose competitors', 'contributor-resume' ); ?>
					</a>
				</p>
			<?php endif; ?>
			<?php
			return;
		}

		$this->rival_item = $id;

		$item   = $all[ $id ];
		$board  = Cresume_Stats_Rival_Board::build( $row, (int) $config['days'] );
		$rows   = $board['rows'];
		$count  = count( $rows ) - 1;
		$period = Cresume_Stats_Query::period_label( $config['days'] );
		?>
		<div class="cresume-stats-widget__head">
			<?php if ( $item['icon'] ) : ?>
				<img class="cresume-stats-icon" src="<?php echo esc_url( $item['icon'] ); ?>" alt="" width="40" height="40" />
			<?php endif; ?>
			<span>
				<a href="<?php echo esc_url( self::item_url( $item ) ); ?>"><strong><?php echo esc_html( Cresume_Stats_Query::short_name( $item['name'] ) ); ?></strong></a>
				<span class="cresume-stats-sub">
					<?php
					/* translators: 1: number of competitors, 2: period, e.g. "7 days" */
					echo esc_html( sprintf( _n( 'Against %1$s competitor · %2$s', 'Against %1$s competitors · %2$s', $count, 'contributor-resume' ), number_format_i18n( $count ), $period ) );
					?>
				</span>
			</span>
		</div>

		<div class="cresume-stats-widget__tiles">
			<div class="cresume-stats-tile">
				<span class="cresume-stats-tile__label"><?php esc_html_e( 'Keywords where you rank better', 'contributor-resume' ); ?></span>
				<span class="cresume-stats-tile__value">
					<?php
					if ( $board['duels']['total'] ) {
						/* translators: 1: keywords where you rank better than a competitor, 2: keywords where you or it rank in the first 100 */
						echo esc_html( sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['duels']['won'] ), number_format_i18n( $board['duels']['total'] ) ) );
					} else {
						echo '&mdash;';
					}
					?>
				</span>
			</div>
			<div class="cresume-stats-tile">
				<span class="cresume-stats-tile__label"><?php esc_html_e( 'Top-10 places', 'contributor-resume' ); ?></span>
				<span class="cresume-stats-tile__value">
					<?php
					if ( $board['share']['places'] ) {
						/* translators: 1: places of the top 10 held, 2: places of the top 10 in the keywords */
						echo esc_html( sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $board['share']['own'] ), number_format_i18n( $board['share']['places'] ) ) );
					} else {
						echo '&mdash;';
					}
					?>
				</span>
			</div>
		</div>

		<h3 class="cresume-stats-widget__h">
			<?php
			/* translators: %s: period, e.g. "7 days" */
			echo esc_html( sprintf( __( 'Downloads · %s', 'contributor-resume' ), $period ) );
			?>
		</h3>
		<?php
		usort(
			$rows,
			function ( $a, $b ) {
				return ( null === $b['cur'] ? -1 : (int) $b['cur'] ) <=> ( null === $a['cur'] ? -1 : (int) $a['cur'] );
			}
		);

		$max = 0;

		foreach ( $rows as $one ) {
			$max = max( $max, (int) $one['cur'] );
		}
		?>
		<ul class="cresume-stats-widget__bars">
			<?php
			foreach ( $rows as $one ) :
				$width = $max > 0 ? max( 1, (int) round( 100 * (int) $one['cur'] / $max ) ) : 0;
				?>
				<li<?php echo $one['you'] ? ' class="is-you"' : ''; ?>>
					<span class="cresume-stats-widget__bar-name" title="<?php echo esc_attr( Cresume_Stats_Query::short_name( $one['name'] ) ); ?>"><?php echo esc_html( Cresume_Stats_View::label( $one['name'], 26 ) ); ?></span>
					<span class="cresume-stats-widget__bar" aria-hidden="true"><span style="<?php echo esc_attr( 'width:' . $width . '%' ); ?>"></span></span>
					<span class="cresume-stats-widget__num">
						<strong><?php echo null === $one['cur'] ? '&mdash;' : esc_html( number_format_i18n( (int) $one['cur'] ) ); ?></strong>
						<?php echo wp_kses( Cresume_Stats_View::delta_cell( $one['delta'] ), self::allowed_spans() ); ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>

		<h3 class="cresume-stats-widget__h"><?php esc_html_e( 'Competitor alerts', 'contributor-resume' ); ?></h3>
		<?php
		$events = Cresume_Stats_Store::events_page( (int) $row->type, gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ), 'competitors', 3, 0, $id );

		if ( ! $events ) {
			echo '<p class="cresume-stats-sub">' . esc_html__( 'No competitor alerts in the last 30 days.', 'contributor-resume' ) . '</p>';
			return;
		}

		$keywords = Cresume_Stats_Mail_Message::keyword_labels();
		$own      = array(
			'name' => Cresume_Stats_Query::short_name( $item['name'] ),
			'slug' => (string) $row->slug,
			'type' => (int) $row->type,
		);
		?>
		<ul class="cresume-stats-widget__events">
			<?php
			foreach ( $events as $event ) :
				$line = Cresume_Stats_Mail_Message::event_line( $event, $own, $keywords );

				if ( ! $line ) {
					continue;
				}
				?>
				<li>
					<span class="cresume-stats-sub"><?php echo esc_html( Cresume_Stats_Query::date( $event['day'] ) ); ?></span>
					<?php echo esc_html( $line['text'] ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * «One plugin» (1.6.0): in how many keywords it ranks better than its
	 * competitors, when it has some, linked to the Competitors view.
	 *
	 * @param array $item   Item.
	 * @param array $config Configuration.
	 */
	private static function rank_line( array $item, array $config ) {
		if ( ! in_array( (int) $item['id'], Cresume_Stats_Rivals::item_ids_with_rivals(), true ) ) {
			return;
		}

		$row = Cresume_Stats_Store::item( (int) $item['id'] );

		if ( ! $row ) {
			return;
		}

		$duels = Cresume_Stats_Rival_Board::build( $row, (int) $config['days'] )['duels'];

		if ( ! $duels['total'] ) {
			return;
		}

		$url = Cresume_Stats_Admin::view_url(
			Cresume_Stats_Admin::default_state(),
			array(
				'view' => 'competitors',
				'item' => (int) $item['id'],
				'type' => (int) $item['type'],
			)
		);
		?>
		<a class="cresume-stats-sub" href="<?php echo esc_url( $url ); ?>">
			<?php
			/* translators: 1: keywords where it ranks better than a competitor, 2: keywords where it or the competitor rank in the first 100 */
			echo esc_html( sprintf( __( 'Ranks better than its competitors in %1$s of %2$s keywords', 'contributor-resume' ), number_format_i18n( $duels['won'] ), number_format_i18n( $duels['total'] ) ) );
			?>
		</a>
		<?php
	}

	/**
	 * Last collection and the link to the Stats screen.
	 *
	 * @param array $config Configuration.
	 */
	private function render_footer( array $config ) {
		$status = Cresume_Stats_Collector::status();
		$days   = in_array( (int) $config['days'], Cresume_Stats_Query::PERIODS, true ) ? (int) $config['days'] : 30;
		$state  = array_merge( Cresume_Stats_Admin::default_state(), array( 'days' => $days ) );
		$open   = __( 'Open Stats', 'contributor-resume' );
		$url    = Cresume_Stats_Admin::view_url( $state );

		if ( 'competitors' === $config['layout'] && $this->rival_item ) {
			$open = __( 'Open Competitors', 'contributor-resume' );
			$url  = Cresume_Stats_Admin::view_url(
				$state,
				array(
					'view' => 'competitors',
					'item' => $this->rival_item,
				)
			);
		}
		?>
		<p class="cresume-stats-widget__foot">
			<span class="cresume-stats-sub">
				<?php
				if ( $status['running'] ) {
					esc_html_e( 'Collecting now…', 'contributor-resume' );
				} elseif ( $status['finished'] ) {
					/* translators: %s: date and time of the last collection */
					echo esc_html( sprintf( __( 'Collected %s', 'contributor-resume' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $status['finished'] ) ) );
				}
				?>
			</span>
			<a href="<?php echo esc_url( $url ); ?>">
				<?php echo esc_html( $open ); ?> <span aria-hidden="true">→</span>
			</a>
		</p>
		<?php
	}

	/**
	 * Link to the page of an item in the Stats screen.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	private static function item_url( array $item ) {
		// The default view costs two counts: once per widget, not once per row.
		if ( null === self::$base ) {
			self::$base = Cresume_Stats_Admin::default_state();
		}

		return Cresume_Stats_Admin::view_url(
			self::$base,
			array(
				'view' => 'item',
				'item' => $item['id'],
				'type' => $item['type'],
			)
		);
	}

	/**
	 * Tags of the change cell.
	 *
	 * @return array
	 */
	private static function allowed_spans() {
		return array(
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}
}
