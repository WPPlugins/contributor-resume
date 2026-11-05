<?php
/**
 * Stats module: the Stats and Emails screens, the form handlers of Stats and its AJAX.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Stats and Emails tabs. Each is its own hidden page
 * (`contributor-resume-stats` and `contributor-resume-emails`) and shares the
 * tab bar with the résumé settings, so the three look like one screen with
 * three tabs while each keeps its own hook for assets and nobody has to read
 * `$_GET['tab']`. The Emails page only wraps the form of
 * Cresume_Stats_Mail_Admin and reads nothing from the request but its notice.
 *
 * The view of the Stats tab (period, type, item, keywords filters, sorting)
 * travels in links and GET forms that carry a `cresume_stats_view` nonce,
 * which lives as long as a login can (view_nonce_life()). A link without it,
 * or older than that, opens the default view:
 * nothing is read from the request before that nonce is verified. The sort
 * links of the tables are core's, so Cresume_Stats_Table gives them that nonce
 * (print_column_headers()), and an address whose view was not read is
 * redirected to the plain one (load_screen()).
 *
 * Every handler requires `manage_options` plus its own nonce. On a network
 * that is the administrator of each site, which is enough: everything here
 * belongs to that site (its tables, options and cron) and the data is public.
 */
class Cresume_Stats_Admin {

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	const PAGE = 'contributor-resume-stats';

	/**
	 * Slug of the Emails page, the tab to the right of Stats. The emails link
	 * to it and the ones already sent stay in inboxes, so it does not change.
	 *
	 * @var string
	 */
	const MAIL_PAGE = 'contributor-resume-emails';

	/**
	 * Nonce actions of the feedback flag and of the view links.
	 */
	const NOTICE_NONCE = 'cresume_stats_notice';
	const VIEW_NONCE   = 'cresume_stats_view';

	/**
	 * Life of the view nonce: the longest login core gives, with «Remember
	 * me» (wp-includes/pluggable.php:1082 in 7.1.3). Like every nonce, one is
	 * valid for between half of it and all of it, here 7 to 14 days.
	 *
	 * @var int
	 */
	const VIEW_NONCE_LIFE = 14 * DAY_IN_SECONDS;

	/**
	 * Cookie that remembers the period, type and sorting chosen in this
	 * browser (Fernando, 26 Sep 2026: a cookie rather than a setting). It is
	 * read back through allowlists only; see cookie_prefs().
	 *
	 * @var string
	 */
	const COOKIE = 'cresume_stats_prefs';

	/**
	 * New keywords ranked right after saving (the rest wait for the collection).
	 *
	 * @var int
	 */
	const RANK_NOW_MAX = 10;

	/**
	 * View state of this request, once read.
	 *
	 * @var array|null
	 */
	private $state = null;

	/**
	 * Whether the request asked for a view that was not read, because its view
	 * nonce is missing or too old. See load_screen().
	 *
	 * @var bool
	 */
	private $unread = false;

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_head', array( $this, 'hide_menu_entry' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_cresume_stats_toggle', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_cresume_stats_keywords_save', array( $this, 'handle_keywords_save' ) );
		add_action( 'admin_post_cresume_stats_purge', array( $this, 'handle_purge' ) );
		add_action( 'admin_post_cresume_stats_peek', array( $this, 'handle_peek' ) );
		add_action( 'wp_ajax_cresume_stats_collect', array( $this, 'ajax_collect' ) );
		add_action( 'wp_ajax_cresume_stats_status', array( $this, 'ajax_status' ) );
		add_filter( 'nonce_life', array( $this, 'view_nonce_life' ), 10, 2 );
	}

	/**
	 * Keep the view nonce valid while the login lasts. With the day core
	 * gives every nonce, a Stats screen or a dashboard left open longer had
	 * sort links whose first click opened the default view (pending since
	 * 1.5.2). The nonce only guards which view a link opens and what this
	 * browser remembers, and it is bound to the session: wp_create_nonce()
	 * hashes the session token (wp-includes/pluggable.php:2545-2548 in 7.1.3),
	 * so it ends with the login anyway. Core passes the action since 6.1
	 * (:2454); a longer life set for every nonce is kept.
	 *
	 * @param int        $life   Seconds.
	 * @param string|int $action Nonce action.
	 * @return int
	 */
	public function view_nonce_life( $life, $action = -1 ) {
		return self::VIEW_NONCE === $action ? max( (int) $life, self::VIEW_NONCE_LIFE ) : $life;
	}

	/**
	 * URL of the Stats screen.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * URL of the Emails screen. It reads nothing from the request but its
	 * notice, so it carries no view nonce and is the same for everybody.
	 *
	 * @return string
	 */
	public static function mail_url() {
		return admin_url( 'options-general.php?page=' . self::MAIL_PAGE );
	}

	/**
	 * Register the pages. Like the résumé settings page they sit next to, they
	 * are hidden from the Settings submenu later, in hide_menu_entry().
	 */
	public function add_menu() {
		$hook = add_options_page(
			__( 'Contributor Résumé', 'contributor-resume' ),
			__( 'Contributor Résumé', 'contributor-resume' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);

		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load_screen' ) );
		}

		add_options_page(
			__( 'Contributor Résumé', 'contributor-resume' ),
			__( 'Contributor Résumé', 'contributor-resume' ),
			'manage_options',
			self::MAIL_PAGE,
			array( $this, 'render_mail_page' )
		);
	}

	/**
	 * Hide the pages from the Settings submenu. On admin_head, not admin_menu,
	 * so core can still read the screen title from the entries
	 * (see Cresume_Settings::hide_menu_entry()).
	 */
	public function hide_menu_entry() {
		remove_submenu_page( 'options-general.php', self::PAGE );
		remove_submenu_page( 'options-general.php', self::MAIL_PAGE );
	}

	/**
	 * Before the screen prints: what Screen Options offers depends on the view.
	 * The page of one item registers its boxes (core lists them there to show
	 * or hide), and the overview builds «Your plugins» early so core lists its
	 * columns (the table registers them in its constructor).
	 */
	public function load_screen() {
		if ( '' === Cresume_Settings::get( 'wporg_username', '' ) || ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() ) {
			return;
		}

		$state = $this->state();

		// A view that was not read does not stay in the address: core's column
		// headers mark the sorted column from the request, not from the view on
		// screen (wp-admin/includes/class-wp-list-table.php:1414 in 7.1.3).
		if ( $this->unread ) {
			wp_safe_redirect( self::page_url() );
			exit;
		}

		if ( $state['peek'] ) {
			return;
		}

		if ( 'item' === $state['view'] && $state['item'] ) {
			Cresume_Stats_Boxes::register( Cresume_Stats_Store::TYPE_THEME === $state['type'] );
		} elseif ( 'overview' === $state['view'] ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
			require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-tables.php';

			new Cresume_Stats_Items_Table( array(), $state );
		}
	}

	/**
	 * Tab bar shared by the Résumé, Stats and Emails screens. Emails come after
	 * Stats and only with the stats on in this site (the emails report them),
	 * or while it is the tab on screen.
	 *
	 * @param string $current 'resume', 'stats' or 'mail'.
	 */
	public static function render_tabs( $current ) {
		$tabs = array(
			'resume' => array( Cresume_Settings::page_url(), __( 'Résumé', 'contributor-resume' ) ),
			'stats'  => array( self::page_url(), __( 'Stats', 'contributor-resume' ) ),
		);

		if ( 'mail' === $current || Cresume_Stats::enabled() ) {
			$tabs['mail'] = array( self::mail_url(), __( 'Emails', 'contributor-resume' ) );
		}
		?>
		<nav class="nav-tab-wrapper wp-clearfix cresume-tabs" aria-label="<?php esc_attr_e( 'Contributor Résumé sections', 'contributor-resume' ); ?>">
			<?php foreach ( $tabs as $key => $tab ) : ?>
				<a href="<?php echo esc_url( $tab[0] ); ?>" class="nav-tab<?php echo $key === $current ? ' nav-tab-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $tab[1] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/*
	 * View state.
	 */

	/**
	 * Default view.
	 *
	 * @return array
	 */
	public static function default_state() {
		$plugins = Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_PLUGIN );
		$themes  = Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_THEME );

		return array(
			'view'    => 'overview',
			'type'    => ( ! $plugins && $themes ) ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN,
			'days'    => 30,
			'item'    => 0,
			'kw'      => 'searches',
			'kwitem'  => 0,
			'top10'   => false,
			'orderby' => '',
			'order'   => '',
			'peek'    => false,
			'topic'   => '',
			'paged'   => 1,
		);
	}

	/**
	 * The view of this request.
	 *
	 * @return array
	 */
	private function state() {
		if ( null === $this->state ) {
			$this->state = $this->read_state();
		}

		return $this->state;
	}

	/**
	 * Read the view from the request, only when it carries a valid view nonce.
	 *
	 * @return array
	 */
	private function read_state() {
		$prefs = self::cookie_prefs();
		$state = self::apply_prefs( self::default_state(), $prefs );

		if ( ! isset( $_GET['_wpnonce'] ) ) {
			// A sort without its nonce: a header link printed before 1.5.2.
			$this->unread = isset( $_GET['orderby'] );

			return self::apply_sort_prefs( $state, $prefs );
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::VIEW_NONCE ) ) {
			$this->unread = true;

			return self::apply_sort_prefs( $state, $prefs );
		}

		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$type    = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$days    = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 0;
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		$kw      = isset( $_GET['kw'] ) ? sanitize_key( wp_unslash( $_GET['kw'] ) ) : '';
		$kwitem  = isset( $_GET['kwitem'] ) ? absint( $_GET['kwitem'] ) : 0;
		$top10   = isset( $_GET['top10'] ) && '1' === sanitize_key( wp_unslash( $_GET['top10'] ) );
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '';
		$topic   = isset( $_GET['topic'] ) ? sanitize_key( wp_unslash( $_GET['topic'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;

		if ( 'theme' === $type && Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_THEME ) ) {
			$state['type'] = Cresume_Stats_Store::TYPE_THEME;
		} elseif ( 'plugin' === $type && Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_PLUGIN ) ) {
			$state['type'] = Cresume_Stats_Store::TYPE_PLUGIN;
		}

		if ( in_array( $days, Cresume_Stats_Query::PERIODS, true ) ) {
			$state['days'] = $days;
		}

		if ( in_array( $view, array( 'overview', 'item', 'keywords', 'events', 'peek' ), true ) ) {
			$state['view'] = $view;
		}

		// The list of alerts: a topic of the closed list (anything else is all of
		// them) and a page of 1 or more. Neither is remembered in the cookie.
		if ( 'events' === $state['view'] ) {
			$state['topic'] = in_array( $topic, Cresume_Stats_Events::TOPICS, true ) ? $topic : '';
			$state['paged'] = max( 1, $paged );
		}

		// A quick look at another author: its own items, periods up to 90 days.
		if ( 'peek' === $state['view'] ) {
			$state['peek'] = true;
			$counts        = Cresume_Stats_Peek::counts();
			$state['type'] = ( 'theme' === $type && $counts[ Cresume_Stats_Store::TYPE_THEME ] ) || ! $counts[ Cresume_Stats_Store::TYPE_PLUGIN ] ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
			$state['days'] = in_array( $days, Cresume_Stats_Peek::PERIODS, true ) ? $days : 30;
		}

		// Only tracked items: an id of anything else opens the overview.
		if ( 'item' === $state['view'] ) {
			$item = $item_id ? Cresume_Stats_Store::item( $item_id ) : null;

			if ( $item && 1 === (int) $item->role ) {
				$state['item'] = $item_id;
				$state['type'] = (int) $item->type;
			} else {
				$state['view'] = 'overview';
			}
		}

		if ( in_array( $kw, array( 'searches', 'tags' ), true ) ) {
			$state['kw'] = $kw;
		}

		if ( $kwitem ) {
			$item = Cresume_Stats_Store::item( $kwitem );

			if ( $item && 1 === (int) $item->role ) {
				$state['kwitem'] = $kwitem;
				$state['type']   = (int) $item->type;
			}
		}

		$state['top10']   = $top10;
		$state['orderby'] = $orderby;
		$state['order']   = in_array( $order, array( 'asc', 'desc' ), true ) ? $order : '';

		return self::apply_sort_prefs( $state, $prefs );
	}

	/**
	 * Preferences remembered in this browser, each value checked against its
	 * allowlist. The cookie is typed by whoever holds the browser, so nothing
	 * from it is used as it arrives.
	 *
	 * @return array days, type, items, searches, tags (sorts as [orderby, order]).
	 */
	private static function cookie_prefs() {
		$prefs = array();

		if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return $prefs;
		}

		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );

		foreach ( explode( ';', substr( $raw, 0, 300 ) ) as $pair ) {
			$parts = explode( '=', $pair, 2 );

			if ( 2 !== count( $parts ) ) {
				continue;
			}

			$key   = sanitize_key( $parts[0] );
			$value = sanitize_key( $parts[1] );

			if ( 'days' === $key && in_array( (int) $value, Cresume_Stats_Query::PERIODS, true ) ) {
				$prefs['days'] = (int) $value;
			} elseif ( 'type' === $key && in_array( $value, array( 'plugin', 'theme' ), true ) ) {
				$prefs['type'] = $value;
			} elseif ( in_array( $key, array( 'items', 'searches', 'tags' ), true ) ) {
				$sort = explode( '-', $value );

				// The column is checked again by the table (get_sortable_columns()).
				if ( 2 === count( $sort ) && '' !== $sort[0] && in_array( $sort[1], array( 'asc', 'desc' ), true ) ) {
					$prefs[ $key ] = array( sanitize_key( $sort[0] ), $sort[1] );
				}
			}
		}

		return $prefs;
	}

	/**
	 * Default period and type from the preferences.
	 *
	 * @param array $state View state.
	 * @param array $prefs Preferences.
	 * @return array
	 */
	private static function apply_prefs( array $state, array $prefs ) {
		if ( isset( $prefs['days'] ) ) {
			$state['days'] = $prefs['days'];
		}

		if ( isset( $prefs['type'] ) ) {
			$type = 'theme' === $prefs['type'] ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;

			if ( Cresume_Stats_Store::count_tracked( $type ) ) {
				$state['type'] = $type;
			}
		}

		return $state;
	}

	/**
	 * Default sort of the table on screen, when the request sets none.
	 *
	 * @param array $state View state.
	 * @param array $prefs Preferences.
	 * @return array
	 */
	private static function apply_sort_prefs( array $state, array $prefs ) {
		$table = self::table_of( $state );

		if ( '' === $state['orderby'] && '' !== $table && isset( $prefs[ $table ] ) ) {
			$state['orderby'] = $prefs[ $table ][0];
			$state['order']   = $prefs[ $table ][1];
		}

		return $state;
	}

	/**
	 * Which remembered table a view shows ('' when none).
	 *
	 * @param array $state View state.
	 * @return string
	 */
	private static function table_of( array $state ) {
		if ( 'overview' === $state['view'] ) {
			return 'items';
		}

		if ( 'keywords' === $state['view'] ) {
			return 'tags' === $state['kw'] ? 'tags' : 'searches';
		}

		return '';
	}

	/**
	 * Preferences to remember after this view: the period, the type and the
	 * sort of the table on screen, keeping the sorts of the other tables.
	 *
	 * @param array $state View state.
	 * @return string key=value;key=value
	 */
	private static function prefs_string( array $state ) {
		$prefs         = self::cookie_prefs();
		$prefs['days'] = (int) $state['days'];
		$prefs['type'] = Cresume_Stats_Store::type_key( $state['type'] );
		$table         = self::table_of( $state );

		if ( '' !== $table && '' !== $state['orderby'] ) {
			$prefs[ $table ] = array( $state['orderby'], '' !== $state['order'] ? $state['order'] : 'asc' );
		}

		$pairs = array();

		foreach ( $prefs as $key => $value ) {
			$pairs[] = $key . '=' . ( is_array( $value ) ? $value[0] . '-' . $value[1] : $value );
		}

		return implode( ';', $pairs );
	}

	/**
	 * Query arguments of a view, with a fresh view nonce.
	 *
	 * @param array $state View state.
	 * @return array
	 */
	public static function view_args( array $state ) {
		$args = array(
			'page' => self::PAGE,
			'view' => $state['view'],
			'type' => Cresume_Stats_Store::type_key( $state['type'] ),
			'days' => (int) $state['days'],
		);

		if ( 'item' === $state['view'] ) {
			$args['item'] = (int) $state['item'];
		}

		if ( 'peek' === $state['view'] ) {
			$args['_wpnonce'] = wp_create_nonce( self::VIEW_NONCE );
			return $args;
		}

		if ( 'keywords' === $state['view'] ) {
			$args['kw'] = $state['kw'];

			if ( $state['kwitem'] ) {
				$args['kwitem'] = (int) $state['kwitem'];
			}

			if ( $state['top10'] ) {
				$args['top10'] = 1;
			}
		}

		if ( 'events' === $state['view'] ) {
			// The plugin or theme chosen in a list view (read_state() takes only
			// tracked items), shared with the Keywords view.
			if ( ! empty( $state['kwitem'] ) ) {
				$args['kwitem'] = (int) $state['kwitem'];
			}

			if ( ! empty( $state['topic'] ) ) {
				$args['topic'] = $state['topic'];
			}

			if ( ! empty( $state['paged'] ) && (int) $state['paged'] > 1 ) {
				$args['paged'] = (int) $state['paged'];
			}
		}

		if ( '' !== $state['orderby'] ) {
			$args['orderby'] = $state['orderby'];

			if ( '' !== $state['order'] ) {
				$args['order'] = $state['order'];
			}
		}

		$args['_wpnonce'] = wp_create_nonce( self::VIEW_NONCE );

		return $args;
	}

	/**
	 * URL of a view, changing some of its values.
	 *
	 * @param array $state   Current view.
	 * @param array $changes Values to change.
	 * @return string
	 */
	public static function view_url( array $state, array $changes = array() ) {
		$next         = array_merge( $state, $changes );
		$next['peek'] = 'peek' === $next['view'];

		// Each table has its own columns: moving to another one resets the sort.
		if ( ( isset( $changes['view'] ) && $changes['view'] !== $state['view'] ) || ( isset( $changes['kw'] ) && $changes['kw'] !== $state['kw'] ) ) {
			$next['orderby'] = '';
			$next['order']   = '';
		}

		// A list starts again from its first page, unless the link names the page:
		// changing the topic, the period or the type leaves the old page behind.
		if ( ! isset( $changes['paged'] ) ) {
			$next['paged'] = 1;
		}

		return add_query_arg( self::view_args( $next ), admin_url( 'options-general.php' ) );
	}

	/*
	 * Screen.
	 */

	/**
	 * Assets, only on the Stats and Emails screens. The Emails one is a form:
	 * it has no collection to follow, so it gets the styles and no script.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue( $hook_suffix ) {
		$is_mail = 'settings_page_' . self::MAIL_PAGE === $hook_suffix;

		if ( ! $is_mail && 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'cresume-admin', CRESUME_URL . 'assets/css/admin.css', array(), CRESUME_VERSION );
		wp_enqueue_style( 'cresume-stats', CRESUME_URL . 'assets/css/stats.css', array( 'cresume-admin' ), CRESUME_VERSION );

		if ( $is_mail || ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() ) {
			return;
		}

		$state = $this->state();
		$deps  = array();

		// The keywords box is core's tags box (wp-admin/js/tags-box.js).
		if ( 'keywords' === $state['view'] && $state['kwitem'] && 'searches' === $state['kw'] ) {
			$deps[] = 'tags-box';
		}

		// The boxes of one item move and fold with core's postbox.js.
		if ( 'item' === $state['view'] && $state['item'] && ! $state['peek'] ) {
			$deps[] = 'postbox';
		}

		wp_enqueue_script( 'cresume-stats', CRESUME_URL . 'assets/js/stats.js', $deps, CRESUME_VERSION, true );

		wp_localize_script(
			'cresume-stats',
			'cresumeStats',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cresume_admin' ),
				'running' => Cresume_Stats_Collector::is_running() || Cresume_Stats_Peek::is_running(),
				'cookie'  => array(
					'name' => self::COOKIE,
					'path' => (string) wp_parse_url( admin_url(), PHP_URL_PATH ),
				),
				'i18n'    => array(
					'starting' => __( 'Starting…', 'contributor-resume' ),
					'failed'   => __( 'Something went wrong. Try again.', 'contributor-resume' ),
					'done'     => __( 'Collection finished.', 'contributor-resume' ),
				),
			)
		);
	}

	/**
	 * Render the Stats screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'contributor-resume' ) );
		}

		$username = Cresume_Settings::get( 'wporg_username', '' );
		$prefs    = ( '' !== $username && Cresume_Stats::enabled() && Cresume_Stats_Schema::is_current() && ! $this->state()['peek'] ) ? self::prefs_string( $this->state() ) : '';
		?>
		<div class="wrap cresume-wrap cresume-stats-wrap"<?php echo '' !== $prefs ? ' data-prefs="' . esc_attr( $prefs ) . '"' : ''; ?>>
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php self::render_tabs( 'stats' ); ?>

			<?php $this->render_notice(); ?>

			<div class="cresume-stats-main">
				<?php
				if ( '' === $username ) {
					$this->render_no_user();
				} elseif ( ! Cresume_Stats::enabled() ) {
					$this->render_offer( $username );
				} else {
					Cresume_Stats_Schema::maybe_upgrade();
					$this->render_panel();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Emails screen: the choices of the current user and where
	 * their emails go. Without the stats there is nothing to report, so it
	 * sends to the Stats tab to turn them on first.
	 */
	public function render_mail_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'contributor-resume' ) );
		}

		$username = Cresume_Settings::get( 'wporg_username', '' );
		?>
		<div class="wrap cresume-wrap cresume-stats-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php self::render_tabs( 'mail' ); ?>

			<?php $this->render_notice(); ?>

			<div class="cresume-stats-main">
				<?php
				if ( '' === $username ) {
					$this->render_no_user();
				} elseif ( ! Cresume_Stats::enabled() ) {
					$this->render_mail_off();
				} else {
					Cresume_Stats_Schema::maybe_upgrade();
					Cresume_Stats_Mail_Admin::render();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The panel: toolbar, the selected view, collection and data.
	 */
	private function render_panel() {
		$state = $this->state();

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-tables.php';

		if ( $state['peek'] ) {
			$this->render_peek( $state );
			return;
		}

		$items = Cresume_Stats_Query::items( $state['type'], $state['days'] );

		$this->render_author( $state );
		$this->render_toolbar( $state );
		$this->render_history_note();

		if ( 'item' === $state['view'] && isset( $items[ $state['item'] ] ) ) {
			Cresume_Stats_View::item( $items[ $state['item'] ], $state );
		} elseif ( 'keywords' === $state['view'] ) {
			Cresume_Stats_View::keywords( $items, $state );
		} elseif ( 'events' === $state['view'] ) {
			Cresume_Stats_View::events( $state );
		} else {
			Cresume_Stats_View::overview( $items, $state );
		}
		?>
		<div class="cresume-stats-grid cresume-stats-grid--halves cresume-stats-footer">
			<?php
			$this->render_status();
			$this->render_data( $state );
			?>
		</div>
		<?php
	}

	/**
	 * Whose stats these are, and the quick look at another author.
	 *
	 * @param array $state View state.
	 */
	private function render_author( array $state ) {
		$author = Cresume_Stats::author();
		$left   = Cresume_Stats_Peek::looks_left();
		$peek   = Cresume_Stats_Peek::get();
		?>
		<div class="cresume-stats-author">
			<span>
				<?php
				printf(
					/* translators: %s: WordPress.org username, linked to the profile */
					esc_html__( 'Stats of %s, the author of your résumé.', 'contributor-resume' ),
					'<a href="' . esc_url( 'https://profiles.wordpress.org/' . rawurlencode( $author ) . '/' ) . '" target="_blank" rel="noopener">@' . esc_html( $author ) . '</a>'
				);
				?>
			</span>
			<?php if ( $peek ) : ?>
				<a href="<?php echo esc_url( self::view_url( self::default_state(), array( 'view' => 'peek' ) ) ); ?>">
					<?php
					/* translators: %s: WordPress.org username */
					echo esc_html( sprintf( __( 'Back to the look at @%s', 'contributor-resume' ), $peek['username'] ) );
					?>
				</a>
			<?php endif; ?>
			<details class="cresume-stats-peek-form">
				<summary><?php esc_html_e( 'Look at another author', 'contributor-resume' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cresume_stats_peek" />
					<?php wp_nonce_field( 'cresume_stats_peek' ); ?>
					<label for="cresume-stats-peek-author" class="screen-reader-text"><?php esc_html_e( 'WordPress.org username', 'contributor-resume' ); ?></label>
					<input type="text" id="cresume-stats-peek-author" name="author" class="regular-text" placeholder="<?php esc_attr_e( 'WordPress.org username', 'contributor-resume' ); ?>" autocomplete="off" required />
					<?php submit_button( __( 'Take a look', 'contributor-resume' ), 'secondary', 'submit', false, $left ? array() : array( 'disabled' => 'disabled' ) ); ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: looks left today, 2: looks per day */
							esc_html__( 'A quick look shows today\'s figures and the last 90 days of downloads of another author. It is a snapshot: it is not tracked, not kept as history, not exported and not shown in the widget, and it expires after 24 hours. Your own stats keep being collected meanwhile. You can look at %2$d different authors a day (%1$d left). Comparing your plugins with others\' will come as its own feature.', 'contributor-resume' ),
							(int) $left,
							(int) Cresume_Stats_Peek::MAX_LOOKS
						);
						?>
					</p>
				</form>
			</details>
		</div>
		<?php
	}

	/**
	 * The quick look at another author.
	 *
	 * @param array $state View state.
	 */
	private function render_peek( array $state ) {
		$peek = Cresume_Stats_Peek::get();

		if ( ! $peek ) {
			?>
			<div class="cresume-card">
				<p><?php esc_html_e( 'That quick look expired: they last 24 hours.', 'contributor-resume' ); ?></p>
				<p><a href="<?php echo esc_url( self::view_url( self::default_state(), array( 'view' => 'overview' ) ) ); ?>"><?php esc_html_e( 'Back to your stats', 'contributor-resume' ); ?></a></p>
			</div>
			<?php
			return;
		}

		$counts  = Cresume_Stats_Peek::counts();
		$running = 'running' === $peek['status'];
		?>
		<div class="notice notice-info inline cresume-stats-peek-banner">
			<p>
				<strong>
					<?php
					/* translators: %s: WordPress.org username */
					echo esc_html( sprintf( __( 'Quick look at @%s', 'contributor-resume' ), $peek['username'] ) );
					?>
				</strong>
				<?php
				printf(
					/* translators: %s: date and time the look was taken */
					esc_html__( 'Taken %s. Today\'s figures and the last 90 days of downloads, not tracked and gone after 24 hours.', 'contributor-resume' ),
					esc_html( wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $peek['started'] ) )
				);
				?>
				<a href="<?php echo esc_url( self::view_url( self::default_state(), array( 'view' => 'overview' ) ) ); ?>"><?php esc_html_e( 'Back to your stats', 'contributor-resume' ); ?></a>
			</p>
		</div>

		<div class="cresume-stats-toolbar">
			<?php if ( $counts[ Cresume_Stats_Store::TYPE_PLUGIN ] && $counts[ Cresume_Stats_Store::TYPE_THEME ] ) : ?>
				<div class="cresume-stats-segments" role="group" aria-label="<?php esc_attr_e( 'Plugins or themes', 'contributor-resume' ); ?>">
					<?php
					foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) :
						$current = $type === $state['type'];
						$label   = Cresume_Stats_Store::TYPE_THEME === $type
							/* translators: %s: number of themes */
							? sprintf( __( 'Themes (%s)', 'contributor-resume' ), number_format_i18n( $counts[ $type ] ) )
							/* translators: %s: number of plugins */
							: sprintf( __( 'Plugins (%s)', 'contributor-resume' ), number_format_i18n( $counts[ $type ] ) );
						?>
						<a class="button<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( self::view_url( $state, array( 'type' => $type ) ) ); ?>"<?php echo $current ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="cresume-stats-segments" role="group" aria-label="<?php esc_attr_e( 'Period', 'contributor-resume' ); ?>">
				<?php
				foreach ( Cresume_Stats_Peek::PERIODS as $days ) :
					$current = $days === $state['days'];
					?>
					<a class="button<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( self::view_url( $state, array( 'days' => $days ) ) ); ?>"<?php echo $current ? ' aria-current="true"' : ''; ?>><?php echo esc_html( Cresume_Stats_Query::period_label( $days ) ); ?></a>
				<?php endforeach; ?>
			</div>
		</div>

		<?php $progress = Cresume_Stats_Peek::progress(); ?>
		<div class="cresume-stats-progress" id="cresume-stats-progress"<?php echo $running ? '' : ' hidden'; ?>>
			<progress id="cresume-stats-bar" max="<?php echo esc_attr( max( 1, $progress['total'] ) ); ?>" value="<?php echo esc_attr( $progress['done'] ); ?>"></progress>
			<span id="cresume-stats-phase" aria-live="polite">
				<?php
				/* translators: 1: requests done, 2: requests planned */
				echo esc_html( sprintf( __( 'Reading the other author: %1$d of %2$d', 'contributor-resume' ), $progress['done'], $progress['total'] ) );
				?>
			</span>
		</div>
		<?php
		if ( $running ) {
			return;
		}

		$items = Cresume_Stats_Peek::items( $state['type'], $state['days'] );

		if ( ! $items ) {
			echo '<div class="cresume-card"><p>' . esc_html(
				sprintf(
					/* translators: %s: WordPress.org username */
					__( 'No plugins or themes by @%s on WordPress.org.', 'contributor-resume' ),
					$peek['username']
				)
			) . '</p></div>';
			return;
		}

		Cresume_Stats_View::overview( $items, $state );
	}

	/**
	 * Views, type, period and «Collect now».
	 *
	 * @param array $state View state.
	 */
	private function render_toolbar( array $state ) {
		$status   = Cresume_Stats_Collector::status();
		$plugins  = Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_PLUGIN );
		$themes   = Cresume_Stats_Store::count_tracked( Cresume_Stats_Store::TYPE_THEME );
		$keywords = Cresume_Stats_Store::count_search_keywords( $state['type'] );
		$on_kw    = 'keywords' === $state['view'];
		$on_ev    = 'events' === $state['view'];
		?>
		<div class="cresume-stats-toolbar">
			<ul class="subsubsub">
				<li>
					<a href="<?php echo esc_url( self::view_url( $state, array( 'view' => 'overview' ) ) ); ?>"<?php echo ( $on_kw || $on_ev ) ? '' : ' class="current" aria-current="page"'; ?>><?php esc_html_e( 'Overview', 'contributor-resume' ); ?></a> |
				</li>
				<li>
					<a href="<?php echo esc_url( self::view_url( $state, array( 'view' => 'keywords' ) ) ); ?>"<?php echo $on_kw ? ' class="current" aria-current="page"' : ''; ?>>
						<?php esc_html_e( 'Keywords', 'contributor-resume' ); ?>
						<span class="count">(<?php echo esc_html( number_format_i18n( $keywords ) ); ?>)</span>
					</a> |
				</li>
				<li>
					<a href="<?php echo esc_url( self::view_url( $state, array( 'view' => 'events', 'topic' => '' ) ) ); ?>"<?php echo $on_ev ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Alerts', 'contributor-resume' ); ?></a>
				</li>
			</ul>

			<?php if ( $plugins && $themes ) : ?>
				<div class="cresume-stats-segments" role="group" aria-label="<?php esc_attr_e( 'Plugins or themes', 'contributor-resume' ); ?>">
					<?php
					$types = array(
						Cresume_Stats_Store::TYPE_PLUGIN => sprintf( /* translators: %s: number of plugins */ __( 'Plugins (%s)', 'contributor-resume' ), number_format_i18n( $plugins ) ),
						Cresume_Stats_Store::TYPE_THEME  => sprintf( /* translators: %s: number of themes */ __( 'Themes (%s)', 'contributor-resume' ), number_format_i18n( $themes ) ),
					);
					foreach ( $types as $type => $label ) :
						$current = $type === $state['type'];
						?>
						<a class="button<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( self::view_url( $state, array( 'type' => $type, 'view' => 'overview', 'item' => 0, 'kwitem' => 0 ) ) ); ?>"<?php echo $current ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="cresume-stats-segments" role="group" aria-label="<?php esc_attr_e( 'Period', 'contributor-resume' ); ?>">
				<?php
				foreach ( Cresume_Stats_Query::PERIODS as $days ) :
					$current = $days === $state['days'];
					?>
					<a class="button<?php echo $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( self::view_url( $state, array( 'days' => $days ) ) ); ?>"<?php echo $current ? ' aria-current="true"' : ''; ?>><?php echo esc_html( Cresume_Stats_Query::period_label( $days ) ); ?></a>
				<?php endforeach; ?>
			</div>

			<a class="cresume-stats-reset" href="<?php echo esc_url( self::page_url() ); ?>" title="<?php esc_attr_e( 'The period, type and sorting you choose are remembered in this browser.', 'contributor-resume' ); ?>"><?php esc_html_e( 'Reset view', 'contributor-resume' ); ?></a>

			<div class="cresume-stats-collect">
				<span class="cresume-stats-sub">
					<?php
					if ( $status['finished'] ) {
						/* translators: %s: date and time of the last collection */
						echo esc_html( sprintf( __( 'Collected %s', 'contributor-resume' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $status['finished'] ) ) );
					}
					?>
				</span>
				<button type="button" class="button" id="cresume-stats-collect"<?php disabled( $status['running'] ); ?>><?php esc_html_e( 'Collect now', 'contributor-resume' ); ?></button>
			</div>
		</div>

		<div class="cresume-stats-progress" id="cresume-stats-progress"<?php echo $status['running'] ? '' : ' hidden'; ?>>
			<progress id="cresume-stats-bar" max="<?php echo esc_attr( max( 1, $status['phase_total'] ) ); ?>" value="<?php echo esc_attr( $status['phase_done'] ); ?>"></progress>
			<span id="cresume-stats-phase" aria-live="polite"><?php echo esc_html( $this->progress_text( $status ) ); ?></span>
		</div>
		<p class="cresume-stats-collect-msg" id="cresume-stats-collect-msg" aria-live="polite"></p>
		<?php
	}

	/**
	 * What has history and what does not, during the first three months.
	 */
	private function render_history_note() {
		$state = Cresume_Stats::state();

		if ( '' === $state['first_day'] || strtotime( $state['first_day'] . ' 00:00:00 UTC' ) < time() - 90 * DAY_IN_SECONDS ) {
			return;
		}
		?>
		<div class="notice notice-info inline cresume-stats-history">
			<p>
				<strong>
					<?php
					/* translators: %s: date tracking started */
					echo esc_html( sprintf( __( 'Tracking since %s.', 'contributor-resume' ), Cresume_Stats_Query::date( $state['first_day'] ) ) );
					?>
				</strong>
				<?php esc_html_e( 'Downloads come with up to two years of history from WordPress.org. Active installs, search positions and version adoption build up from that day, one reading per day, because WordPress.org does not publish their history.', 'contributor-resume' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Feedback after a form handler, only when it carries our nonce.
	 */
	private function render_notice() {
		if ( ! isset( $_GET['cresume_nonce'], $_GET['cresume_notice'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['cresume_nonce'] ) ), self::NOTICE_NONCE ) ) {
			return;
		}

		$code     = sanitize_key( wp_unslash( $_GET['cresume_notice'] ) );
		$messages = array(
			'enabled'          => array( 'success', __( 'Stats are on. The first collection has started: downloads arrive with their history, and the rest starts counting today.', 'contributor-resume' ) ),
			'disabled'         => array( 'info', __( 'Stats are off. The history collected so far is kept.', 'contributor-resume' ) ),
			'no_user'          => array( 'error', __( 'Set your WordPress.org username first.', 'contributor-resume' ) ),
			'keywords_saved'   => array( 'success', __( 'Keywords saved. New ones were checked right away.', 'contributor-resume' ) ),
			'keywords_limit'   => array( 'warning', __( 'Keywords saved, but each plugin or theme takes up to 10 and the rest were left out. Remove some to make room.', 'contributor-resume' ) ),
			'keywords_invalid' => array( 'error', __( 'That plugin or theme is not tracked.', 'contributor-resume' ) ),
			'purged'           => array( 'success', __( 'The collected data was deleted.', 'contributor-resume' ) ),
			'purge_confirm'    => array( 'error', __( 'Nothing was deleted: tick the box to confirm.', 'contributor-resume' ) ),
			'peek_started'     => array( 'info', __( 'Reading that author on WordPress.org. It takes a minute or two; keep this screen open.', 'contributor-resume' ) ),
			'peek_cached'      => array( 'info', __( 'You already looked at that author today: this is what was read then.', 'contributor-resume' ) ),
			'peek_limit'       => array( 'warning', __( 'You have used today\'s quick looks. Try again tomorrow.', 'contributor-resume' ) ),
			'peek_invalid'     => array( 'error', __( 'Type a WordPress.org username.', 'contributor-resume' ) ),
			'peek_own'         => array( 'info', __( 'That is the author these stats already follow.', 'contributor-resume' ) ),
			'mail_saved'       => array( 'success', __( 'Email settings saved.', 'contributor-resume' ) ),
			'mail_test_sent'   => array( 'success', __( 'Test email sent. It should reach your inbox in a minute.', 'contributor-resume' ) ),
			'mail_test_failed' => array( 'error', __( 'The test email could not be sent. Check how your site sends email (SMTP), then try again.', 'contributor-resume' ) ),
			'mail_test_wait'   => array( 'warning', __( 'You sent a test a moment ago. Wait a minute and try again.', 'contributor-resume' ) ),
			'mail_test_nodata' => array( 'info', __( 'There is nothing to put in an email yet. Try again when the first collection has finished.', 'contributor-resume' ) ),
		);

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		?>
		<div class="notice notice-<?php echo esc_attr( $messages[ $code ][0] ); ?> is-dismissible">
			<p><?php echo esc_html( $messages[ $code ][1] ); ?></p>
		</div>
		<?php
	}

	/**
	 * No username yet.
	 */
	private function render_no_user() {
		?>
		<div class="cresume-card">
			<h2><?php esc_html_e( 'WordPress.org stats', 'contributor-resume' ); ?></h2>
			<p><?php esc_html_e( 'Stats follow the plugins and themes of your WordPress.org account. Set your username first.', 'contributor-resume' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( Cresume_Settings::page_url() ); ?>"><?php esc_html_e( 'Set your username', 'contributor-resume' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * The module is off: explain it and offer to turn it on.
	 *
	 * @param string $username WordPress.org username.
	 */
	private function render_offer( $username ) {
		$known = Cresume_Stats::known_items( $username );
		$none  = 0 === $known['plugins'] && 0 === $known['themes'];
		?>
		<div class="cresume-card cresume-stats-offer">
			<h2><?php esc_html_e( 'WordPress.org stats', 'contributor-resume' ); ?></h2>
			<p><?php esc_html_e( 'Follow the downloads, active installs, ratings, support threads, translations and search positions of your plugins and themes, collected once a day from WordPress.org.', 'contributor-resume' ); ?></p>
			<p><?php esc_html_e( 'Downloads come with up to two years of history. Active installs, search positions and version adoption can only be recorded from the day you turn this on, because WordPress.org does not publish their history.', 'contributor-resume' ); ?></p>

			<?php if ( $none ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: WordPress.org username */
						esc_html__( 'No plugins or themes by @%s on WordPress.org yet. Stats appear here when you publish one.', 'contributor-resume' ),
						esc_html( $username )
					);
					?>
				</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cresume_stats_toggle" />
					<input type="hidden" name="enable" value="1" />
					<?php wp_nonce_field( 'cresume_stats_toggle' ); ?>
					<?php submit_button( __( 'Start collecting stats', 'contributor-resume' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="description"><?php esc_html_e( 'The collection runs in the background once a day, and visitors never wait for it.', 'contributor-resume' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The Emails screen with the stats off: the emails report them, so they
	 * have to be on first.
	 */
	private function render_mail_off() {
		?>
		<div class="cresume-card">
			<h2><?php esc_html_e( 'Stats by email', 'contributor-resume' ); ?></h2>
			<p><?php esc_html_e( 'The emails report on the stats of your plugins and themes, so the stats have to be on first. Turn them on in the Stats tab, then come back here to choose your emails.', 'contributor-resume' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Open Stats', 'contributor-resume' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Collection card: state, failures and the switch to turn it off.
	 */
	private function render_status() {
		$status = Cresume_Stats_Collector::status();
		$state  = Cresume_Stats::state();
		$format = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );
		$stale  = $state['last_complete'] && ( time() - (int) $state['last_complete'] ) > 36 * HOUR_IN_SECONDS;
		$mail   = $this->mail_line();
		?>
		<section class="cresume-card cresume-stats-status" id="cresume-stats-status">
			<h2><?php esc_html_e( 'Daily collection', 'contributor-resume' ); ?></h2>

			<?php if ( $stale && ! $status['running'] ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: %s: date and time of the last complete collection */
							esc_html__( 'The last complete collection was on %s. WP-Cron may be disabled or the site gets no visits: keeping this screen open pushes the collection forward, and a real cron job makes it reliable.', 'contributor-resume' ),
							esc_html( wp_date( $format, (int) $state['last_complete'] ) )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $state['schema_failed'] && ! Cresume_Stats_Schema::is_current() ) : ?>
				<div class="notice notice-error inline cresume-stats-schema-failed">
					<p>
						<?php
						printf(
							/* translators: %s: date and time of the last try */
							esc_html__( 'The stats tables could not be updated (last try: %s), so the daily collection is paused until they are. The database user of this site may not be allowed to change tables. The update is tried again every hour.', 'contributor-resume' ),
							esc_html( wp_date( $format, (int) $state['schema_failed'] ) )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $state['abandoned'] ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php
						printf(
							/* translators: %s: date of a collection that did not finish */
							esc_html__( 'The collection of %s did not finish before the day was over, so that day has gaps.', 'contributor-resume' ),
							esc_html( Cresume_Stats_Query::date( $state['abandoned'] ) )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<dl class="cresume-stats-facts">
				<dt><?php esc_html_e( 'Tracking since', 'contributor-resume' ); ?></dt>
				<dd><?php echo $state['first_day'] ? esc_html( Cresume_Stats_Query::date( $state['first_day'] ) ) : '—'; ?></dd>

				<?php
				foreach ( array( 'plugin', 'theme' ) as $type_key ) :
					$text = $this->tracked_text( $type_key, $status['totals'] );
					if ( '' === $text ) {
						continue;
					}
					?>
					<dt><?php echo 'plugin' === $type_key ? esc_html__( 'Plugins', 'contributor-resume' ) : esc_html__( 'Themes', 'contributor-resume' ); ?></dt>
					<dd><?php echo esc_html( $text ); ?></dd>
				<?php endforeach; ?>

				<dt><?php esc_html_e( 'Last collection', 'contributor-resume' ); ?></dt>
				<dd>
					<?php
					if ( $status['finished'] ) {
						echo esc_html( wp_date( $format, $status['finished'] ) );

						if ( $status['failed_count'] ) {
							echo ' · ';
							printf(
								/* translators: %d: number of requests that failed */
								esc_html( _n( '%d request failed', '%d requests failed', $status['failed_count'], 'contributor-resume' ) ),
								(int) $status['failed_count']
							);
						}
					} elseif ( $status['running'] ) {
						esc_html_e( 'In progress', 'contributor-resume' );
					} else {
						echo '—';
					}
					?>
				</dd>

				<dt><?php esc_html_e( 'Next collection', 'contributor-resume' ); ?></dt>
				<dd><?php echo esc_html( wp_date( $format, Cresume_Stats_Collector::next_collection() ) ); ?></dd>

				<dt><?php esc_html_e( 'Your emails', 'contributor-resume' ); ?></dt>
				<dd>
					<?php echo esc_html( $mail['text'] ); ?>
					<span class="cresume-stats-sub"> · <a href="<?php echo esc_url( self::mail_url() ); ?>"><?php echo esc_html( $mail['link'] ); ?></a></span>
				</dd>
			</dl>

			<?php if ( $status['failed'] ) : ?>
				<details class="cresume-stats-failures">
					<summary><?php esc_html_e( 'What failed in the last collection', 'contributor-resume' ); ?></summary>
					<ul>
						<?php foreach ( $status['failed'] as $unit => $message ) : ?>
							<li><?php echo esc_html( $this->unit_label( $unit ) . ( $message ? ': ' . $message : '' ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cresume-stats-off">
				<input type="hidden" name="action" value="cresume_stats_toggle" />
				<input type="hidden" name="enable" value="0" />
				<?php wp_nonce_field( 'cresume_stats_toggle' ); ?>
				<button type="submit" class="button-link cresume-stats-off-button"><?php esc_html_e( 'Stop collecting', 'contributor-resume' ); ?></button>
				<span class="description"><?php esc_html_e( 'The history collected so far is kept.', 'contributor-resume' ); ?></span>
			</form>
		</section>
		<?php
	}

	/**
	 * What the collection card says about the emails of the user who is looking
	 * (they are personal, so it is never about anybody else): each schedule that
	 * is on with what it sends, or «Off», and the label of the link to the Emails
	 * tab that goes with it. It reads the saved choices, nothing from the request.
	 *
	 * @return array text and link (the label of the link).
	 */
	private function mail_line() {
		$prefs = Cresume_Stats_Mail::prefs( get_current_user_id() );
		$names = array(
			'daily'   => __( 'Daily', 'contributor-resume' ),
			'weekly'  => __( 'Weekly', 'contributor-resume' ),
			'monthly' => __( 'Monthly', 'contributor-resume' ),
		);
		$modes = array(
			'summary' => __( 'Summary', 'contributor-resume' ),
			'alerts'  => __( 'Alerts only', 'contributor-resume' ),
		);
		$on    = array();

		foreach ( Cresume_Stats_Mail::SCHEDULES as $schedule ) {
			if ( isset( $names[ $schedule ], $prefs[ $schedule ], $modes[ $prefs[ $schedule ] ] ) ) {
				/* translators: 1: schedule (Daily, Weekly or Monthly), 2: what it sends (Summary or Alerts only) */
				$on[] = sprintf( __( '%1$s: %2$s', 'contributor-resume' ), $names[ $schedule ], $modes[ $prefs[ $schedule ] ] );
			}
		}

		if ( ! $on ) {
			return array(
				'text' => __( 'Off', 'contributor-resume' ),
				'link' => __( 'Set up', 'contributor-resume' ),
			);
		}

		// With a context: «Change» is also the heading of the column of changes in
		// the tables (a noun), and this one is the verb of a link.
		return array(
			'text' => implode( ' · ', $on ),
			'link' => _x( 'Change', 'link to change your email settings', 'contributor-resume' ),
		);
	}

	/**
	 * Export and delete card.
	 *
	 * @param array $state View state.
	 */
	private function render_data( array $state ) {
		$datasets = array(
			'daily'    => __( 'Daily stats', 'contributor-resume' ),
			'searches' => __( 'Search positions', 'contributor-resume' ),
			'tags'     => __( 'Tag page positions', 'contributor-resume' ),
			'tops'     => __( 'Top results of each search and tag', 'contributor-resume' ),
			'versions' => __( 'Version adoption', 'contributor-resume' ),
		);
		?>
		<section class="cresume-card cresume-stats-export">
			<h2><?php esc_html_e( 'Export', 'contributor-resume' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cresume-stats-export-form">
				<input type="hidden" name="action" value="cresume_stats_export" />
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( Cresume_Stats_Export::ACTION ) ); ?>" />
				<input type="hidden" name="type" value="<?php echo esc_attr( Cresume_Stats_Store::type_key( $state['type'] ) ); ?>" />
				<?php if ( 'item' === $state['view'] && $state['item'] ) : ?>
					<input type="hidden" name="item" value="<?php echo esc_attr( $state['item'] ); ?>" />
				<?php endif; ?>
				<p>
					<label for="cresume-stats-dataset"><?php esc_html_e( 'Data', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-dataset" name="dataset">
						<?php foreach ( $datasets as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="cresume-stats-range"><?php esc_html_e( 'Range', 'contributor-resume' ); ?></label>
					<select id="cresume-stats-range" name="days">
						<option value="<?php echo esc_attr( $state['days'] ); ?>">
							<?php
							/* translators: %s: period, e.g. "30 days" */
							echo esc_html( sprintf( __( 'Last %s', 'contributor-resume' ), Cresume_Stats_Query::period_label( $state['days'] ) ) );
							?>
						</option>
						<option value="0"><?php esc_html_e( 'All history', 'contributor-resume' ); ?></option>
					</select>
				</p>
				<p class="description">
					<?php
					echo 'item' === $state['view']
						? esc_html__( 'Only the plugin or theme on screen. Comma separated, UTF-8.', 'contributor-resume' )
						: esc_html__( 'Every tracked item of the type on screen. Comma separated, UTF-8.', 'contributor-resume' );
					?>
				</p>
				<?php submit_button( __( 'Download CSV', 'contributor-resume' ), 'secondary', '', false ); ?>
			</form>

			<details class="cresume-stats-danger">
				<summary><?php esc_html_e( 'Delete the collected data', 'contributor-resume' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cresume_stats_purge" />
					<?php wp_nonce_field( 'cresume_stats_purge' ); ?>
					<p><?php esc_html_e( 'Every reading and position collected so far is deleted. Downloads can be fetched again; active installs, positions and version adoption cannot. If stats are on, collecting starts again from today.', 'contributor-resume' ); ?></p>
					<p>
						<label class="cresume-inline">
							<input type="checkbox" name="confirm" value="1" required />
							<?php esc_html_e( 'I understand this cannot be undone', 'contributor-resume' ); ?>
						</label>
					</p>
					<?php submit_button( __( 'Delete collected data', 'contributor-resume' ), 'delete', 'submit', false ); ?>
				</form>
			</details>
		</section>
		<?php
	}

	/**
	 * «23 tracked», «50 tracked of 134», or '' when the author has none.
	 *
	 * @param string $type_key 'plugin' or 'theme'.
	 * @param array  $totals   Totals of the last catalog.
	 * @return string
	 */
	private function tracked_text( $type_key, array $totals ) {
		$type    = 'theme' === $type_key ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$tracked = Cresume_Stats_Store::count_tracked( $type );
		$found   = isset( $totals[ $type_key ]['found'] ) ? (int) $totals[ $type_key ]['found'] : $tracked;

		if ( ! $tracked && ! $found ) {
			return '';
		}

		if ( $found > $tracked ) {
			/* translators: 1: items tracked, 2: items the author has */
			return sprintf( __( '%1$d tracked of %2$d, the ones with the most active installs', 'contributor-resume' ), $tracked, $found );
		}

		/* translators: %d: items tracked */
		return sprintf( _n( '%d tracked', '%d tracked', $tracked, 'contributor-resume' ), $tracked );
	}

	/**
	 * Progress line of a running collection.
	 *
	 * @param array $status Collector status.
	 * @return string
	 */
	private function progress_text( array $status ) {
		if ( ! $status['running'] ) {
			return '';
		}

		/* translators: 1: phase name, 2: steps done, 3: steps in the phase */
		return sprintf( __( '%1$s: %2$d of %3$d', 'contributor-resume' ), $status['phase_label'], $status['phase_done'], $status['phase_total'] );
	}

	/**
	 * Human label of a unit key.
	 *
	 * @param string $unit Unit key («kind:id»).
	 * @return string
	 */
	private function unit_label( $unit ) {
		$parts = explode( ':', (string) $unit, 2 );
		$kind  = $parts[0];
		$id    = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		$kinds = array(
			'catalog'   => __( 'List of plugins and themes', 'contributor-resume' ),
			'downloads' => __( 'Downloads', 'contributor-resume' ),
			'versions'  => __( 'Version adoption', 'contributor-resume' ),
			'packs'     => __( 'Language packs', 'contributor-resume' ),
			'partial'   => __( 'Translations in progress', 'contributor-resume' ),
			'reviews'   => __( 'Reviews', 'contributor-resume' ),
			'support'   => __( 'Open support threads', 'contributor-resume' ),
			'recheck'   => __( 'Open support threads', 'contributor-resume' ),
			'rank'      => __( 'Ranking', 'contributor-resume' ),
			'close'     => __( 'Finishing', 'contributor-resume' ),
		);

		$label = isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : $kind;
		$what  = '';

		if ( 'catalog' === $kind ) {
			$what = Cresume_Stats_Store::TYPE_THEME === $id ? __( 'themes', 'contributor-resume' ) : __( 'plugins', 'contributor-resume' );
		} elseif ( 'rank' === $kind ) {
			$keyword = Cresume_Stats_Store::keyword( $id );
			$what    = $keyword ? $keyword->label : '';
		} elseif ( $id ) {
			$item = Cresume_Stats_Store::item( $id );
			$what = $item ? $item->name : '';
		}

		return '' !== $what ? $label . ' · ' . $what : $label;
	}

	/*
	 * Handlers.
	 */

	/**
	 * URL with a feedback code and its nonce.
	 *
	 * @param string $code Feedback code.
	 * @param string $url  Base URL (the Stats screen by default).
	 * @return string
	 */
	public static function notice_url( $code, $url = '' ) {
		return add_query_arg(
			array(
				'cresume_notice' => $code,
				'cresume_nonce'  => wp_create_nonce( self::NOTICE_NONCE ),
			),
			'' !== $url ? $url : self::page_url()
		);
	}

	/**
	 * Turn the module on or off.
	 */
	public function handle_toggle() {
		check_admin_referer( 'cresume_stats_toggle' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$enable = isset( $_POST['enable'] ) && '1' === sanitize_key( wp_unslash( $_POST['enable'] ) );

		if ( $enable && '' === Cresume_Settings::get( 'wporg_username', '' ) ) {
			wp_safe_redirect( self::notice_url( 'no_user' ) );
			exit;
		}

		if ( $enable ) {
			Cresume_Stats::enable();
		} else {
			Cresume_Stats::disable();
		}

		wp_safe_redirect( self::notice_url( $enable ? 'enabled' : 'disabled' ) );
		exit;
	}

	/**
	 * Save the search keywords of one tracked item.
	 */
	public function handle_keywords_save() {
		check_admin_referer( 'cresume_stats_keywords' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$item_id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
		$days    = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 30;
		$item    = $item_id ? Cresume_Stats_Store::item( $item_id ) : null;

		if ( ! $item || 1 !== (int) $item->role ) {
			wp_safe_redirect( self::notice_url( 'keywords_invalid' ) );
			exit;
		}

		$list   = isset( $_POST['keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keywords'] ) ) : '';
		$result = Cresume_Stats_Keywords::save_for_item( $item, Cresume_Stats_Keywords::split( $list ) );

		if ( $result['added_ids'] ) {
			Cresume_Stats_Collector::rank_now( array_slice( $result['added_ids'], 0, self::RANK_NOW_MAX ) );
		}

		$state = array_merge(
			self::default_state(),
			array(
				'view'   => 'keywords',
				'kw'     => 'searches',
				'type'   => (int) $item->type,
				'days'   => in_array( $days, Cresume_Stats_Query::PERIODS, true ) ? $days : 30,
				'kwitem' => $item_id,
			)
		);

		wp_safe_redirect( self::notice_url( $result['rejected'] ? 'keywords_limit' : 'keywords_saved', self::view_url( $state ) ) );
		exit;
	}

	/**
	 * Delete the collected data.
	 */
	public function handle_purge() {
		check_admin_referer( 'cresume_stats_purge' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		if ( ! isset( $_POST['confirm'] ) || '1' !== sanitize_key( wp_unslash( $_POST['confirm'] ) ) ) {
			wp_safe_redirect( self::notice_url( 'purge_confirm' ) );
			exit;
		}

		Cresume_Stats::purge();

		wp_safe_redirect( self::notice_url( 'purged' ) );
		exit;
	}

	/**
	 * Start a quick look at another author.
	 */
	public function handle_peek() {
		check_admin_referer( 'cresume_stats_peek' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$username = isset( $_POST['author'] ) ? sanitize_user( wp_unslash( $_POST['author'] ), true ) : '';
		$result   = Cresume_Stats_Peek::start( $username );

		if ( in_array( $result, array( 'started', 'cached' ), true ) ) {
			$state = array_merge(
				self::default_state(),
				array(
					'view' => 'peek',
					'peek' => true,
				)
			);

			wp_safe_redirect( self::notice_url( 'peek_' . $result, self::view_url( $state ) ) );
			exit;
		}

		wp_safe_redirect( self::notice_url( 'peek_' . $result ) );
		exit;
	}

	/**
	 * «Collect now»: start (or join) today's collection and do a first step.
	 */
	public function ajax_collect() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		$result = Cresume_Stats_Collector::start( true );

		if ( 'started' === $result || 'running' === $result ) {
			Cresume_Stats_Collector::work( Cresume_Stats_Collector::POLL_BUDGET );
		}

		wp_send_json_success( $this->payload( $result ) );
	}

	/**
	 * Progress request of the open Stats screen: it also moves the collection
	 * forward, so the first one finishes even where WP-Cron is slow.
	 */
	public function ajax_status() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		if ( Cresume_Stats_Collector::is_running() ) {
			Cresume_Stats_Collector::work( Cresume_Stats_Collector::POLL_BUDGET );
		} elseif ( Cresume_Stats_Peek::is_running() ) {
			Cresume_Stats_Peek::work( Cresume_Stats_Collector::POLL_BUDGET );
		}

		wp_send_json_success( $this->payload( '' ) );
	}

	/**
	 * Stop unless the user may manage the site.
	 */
	private function authorize() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'contributor-resume' ) ), 403 );
		}
	}

	/**
	 * Data for the progress line.
	 *
	 * @param string $result Result of start(), or ''.
	 * @return array
	 */
	private function payload( $result ) {
		$status   = Cresume_Stats_Collector::status();
		$messages = array(
			'started'  => __( 'Collecting…', 'contributor-resume' ),
			'running'  => __( 'Already collecting…', 'contributor-resume' ),
			'cooldown' => __( 'Collected less than 15 minutes ago. Try again later.', 'contributor-resume' ),
			'disabled' => __( 'Stats are off.', 'contributor-resume' ),
		);

		if ( ! $status['running'] && Cresume_Stats_Peek::is_running() ) {
			$peek = Cresume_Stats_Peek::progress();

			return array(
				'running'       => true,
				'phase_done'    => $peek['done'],
				'phase_total'   => $peek['total'],
				/* translators: 1: requests done, 2: requests planned */
				'progress_text' => sprintf( __( 'Reading the other author: %1$d of %2$d', 'contributor-resume' ), $peek['done'], $peek['total'] ),
				'message'       => '',
			);
		}

		return array(
			'running'       => $status['running'],
			'phase_done'    => $status['phase_done'],
			'phase_total'   => $status['phase_total'],
			'progress_text' => $this->progress_text( $status ),
			'message'       => isset( $messages[ $result ] ) ? $messages[ $result ] : '',
		);
	}
}
