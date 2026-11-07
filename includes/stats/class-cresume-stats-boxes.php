<?php
/**
 * Stats module: the boxes of the Stats screen and each user's choices for them.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page of one plugin or theme shows its boxes as core meta boxes, in two
 * columns that stack on their own (no rows, so no gaps), and core's postbox.js
 * moves, folds and hides them. Core saves the order and the folded and hidden
 * boxes of each user (wp_ajax_meta_box_order() and wp_ajax_closed_postboxes(),
 * wp-admin/includes/ajax-actions.php:2006 and :1821), with their own nonces,
 * so this plugin adds no handler for that.
 *
 * What a box shows (which kinds of notes, how many reviews, how many search
 * positions) is a choice of each user on each site: a user option written by
 * the one handler of this class and read back through allowlists.
 */
class Cresume_Stats_Boxes {

	/**
	 * User option with the choices (prefixed with the site by update_user_option()).
	 *
	 * @var string
	 */
	const META = 'cresume_stats_boxes';

	/**
	 * Nonce action of the Configure forms.
	 *
	 * @var string
	 */
	const ACTION = 'cresume_stats_boxes';

	/**
	 * Kinds of notes of «Needs attention» (the `topic` of Cresume_Stats_Query::alerts()).
	 *
	 * @var string[]
	 */
	const TOPICS = array( 'support', 'release', 'downloads', 'reviews', 'compatibility' );

	/**
	 * Reviews shown.
	 *
	 * @var int[]
	 */
	const REVIEWS = array( 5, 10, 30 );

	/**
	 * Search positions shown (0 = all).
	 *
	 * @var int[]
	 */
	const POSITIONS = array( 5, 10, 0 );

	/**
	 * Boxes with something to configure.
	 *
	 * @var string[]
	 */
	const CONFIGURABLE = array( 'alerts', 'reviews', 'positions' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_cresume_stats_boxes', array( __CLASS__, 'handle' ) );
		add_filter( 'get_user_option_meta-box-order_' . self::screen(), array( __CLASS__, 'order_with_downloads' ) );
	}

	/**
	 * The downloads box at the top of the left column for whoever saved an
	 * order of the boxes before it existed (1.6.0): core would put a box that
	 * is not in the saved order at the end of its column, and the chart that
	 * used to open the page would end up last. Read only: the order is saved
	 * again, with the box, the next time the user moves one.
	 *
	 * @param mixed $order Saved order (context => comma-separated box ids), or false.
	 * @return mixed
	 */
	public static function order_with_downloads( $order ) {
		if ( ! is_array( $order ) ) {
			return $order;
		}

		foreach ( $order as $ids ) {
			if ( is_string( $ids ) && in_array( 'cresume-stats-downloads', explode( ',', $ids ), true ) ) {
				return $order;
			}
		}

		$normal          = ( isset( $order['normal'] ) && is_string( $order['normal'] ) ) ? $order['normal'] : '';
		$order['normal'] = 'cresume-stats-downloads' . ( '' !== $normal ? ',' . $normal : '' );

		return $order;
	}

	/**
	 * Screen id of the Stats page.
	 *
	 * @return string
	 */
	public static function screen() {
		return 'settings_page_' . Cresume_Stats_Admin::PAGE;
	}

	/**
	 * Register the boxes of the page of one plugin or theme, once. Left column
	 * ('normal') and right column ('side'), placed so both start about as tall.
	 *
	 * The titles are printed raw by core (do_meta_boxes() and meta_box_prefs()),
	 * so they go in escaped.
	 *
	 * @param bool $is_theme Whether the page is of a theme.
	 */
	public static function register( $is_theme ) {
		global $wp_meta_boxes;

		$screen = self::screen();

		if ( ! empty( $wp_meta_boxes[ $screen ] ) ) {
			return;
		}

		// Rows that line up by default (1.6.0, Fernando: «no hay dos iguales»):
		// downloads and active installs open the page side by side at the same
		// height (the downloads were a fixed card above the boxes until then),
		// then translations and version adoption, which stats.js makes the same
		// height when they sit side by side (initEqualBoxes()). The boxes whose
		// length depends on the data or on a choice come after.
		$boxes = array(
			array( 'downloads', esc_html__( 'Downloads per day', 'contributor-resume' ), 'normal', true ),
			array( 'translations', esc_html__( 'Translations', 'contributor-resume' ), 'normal', true ),
			array( 'ratings', esc_html__( 'Ratings', 'contributor-resume' ), 'normal', true ),
			array( 'tags', esc_html__( 'Tag pages', 'contributor-resume' ), 'normal', ! $is_theme ),
			array( 'installs', esc_html__( 'Active installs', 'contributor-resume' ), 'side', true ),
			array( 'versions', esc_html__( 'Version adoption', 'contributor-resume' ), 'side', ! $is_theme ),
			array( 'competitors', esc_html__( 'Competitors', 'contributor-resume' ), 'side', true ),
			array( 'positions', esc_html__( 'Search positions', 'contributor-resume' ), 'side', true ),
			array( 'reviews', esc_html__( 'Latest reviews', 'contributor-resume' ), 'side', true ),
		);

		foreach ( $boxes as $box ) {
			if ( $box[3] ) {
				add_meta_box( 'cresume-stats-' . $box[0], $box[1], array( 'Cresume_Stats_View', 'box_' . $box[0] ), $screen, $box[2], 'default' );
			}
		}
	}

	/**
	 * Default choices.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'alerts'    => self::TOPICS,
			'reviews'   => 5,
			'positions' => 0,
		);
	}

	/**
	 * Choices of a user on this site.
	 *
	 * @param int $user_id User (0 = current).
	 * @return array
	 */
	public static function prefs( $user_id = 0 ) {
		$saved = get_user_option( self::META, $user_id ? (int) $user_id : get_current_user_id() );

		return self::sanitize( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Merge values over the current choices, keeping only allowed values. A key
	 * that is not sent keeps its current value; an empty list of notes means
	 * that none is shown.
	 *
	 * @param array $raw     Values to merge.
	 * @param array $current Current choices.
	 * @return array
	 */
	public static function sanitize( array $raw, array $current ) {
		$out = self::defaults();

		foreach ( array( $current, $raw ) as $source ) {
			if ( array_key_exists( 'alerts', $source ) ) {
				$alerts        = is_array( $source['alerts'] ) ? array_map( 'strval', array_filter( $source['alerts'], 'is_scalar' ) ) : array();
				$out['alerts'] = array_values( array_intersect( self::TOPICS, $alerts ) );
			}

			foreach ( array( 'reviews' => self::REVIEWS, 'positions' => self::POSITIONS ) as $key => $allowed ) {
				// Only the exact figures offered: «5abc» or «-1» are not 5 or 1.
				if ( isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) && in_array( (string) $source[ $key ], array_map( 'strval', $allowed ), true ) ) {
					$out[ $key ] = (int) $source[ $key ];
				}
			}
		}

		return $out;
	}

	/**
	 * Save the choices of one box, for the current user on this site.
	 */
	public static function handle() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$box = isset( $_POST['box'] ) ? sanitize_key( wp_unslash( $_POST['box'] ) ) : '';

		if ( ! in_array( $box, self::CONFIGURABLE, true ) ) {
			wp_die( esc_html__( 'This box has nothing to configure.', 'contributor-resume' ), '', array( 'response' => 400 ) );
		}

		$raw = array();

		if ( 'alerts' === $box ) {
			$raw['alerts'] = isset( $_POST['alerts'] ) && is_array( $_POST['alerts'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['alerts'] ) ) : array();
		} elseif ( isset( $_POST[ $box ] ) ) {
			$raw[ $box ] = sanitize_key( wp_unslash( $_POST[ $box ] ) );
		}

		update_user_option( get_current_user_id(), self::META, self::sanitize( $raw, self::prefs() ) );

		$back = wp_get_referer();

		wp_safe_redirect( $back ? $back : Cresume_Stats_Admin::page_url() );
		exit;
	}

	/**
	 * «Configure» of a box: a disclosure with its form.
	 *
	 * @param string $box   Box (one of CONFIGURABLE).
	 * @param array  $prefs Current choices.
	 */
	public static function form( $box, array $prefs ) {
		if ( ! in_array( $box, self::CONFIGURABLE, true ) ) {
			return;
		}
		?>
		<details class="cresume-stats-config">
			<summary><?php esc_html_e( 'Configure', 'contributor-resume' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cresume_stats_boxes" />
				<input type="hidden" name="box" value="<?php echo esc_attr( $box ); ?>" />
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php self::fields( $box, $prefs ); ?>
				<?php submit_button( __( 'Save', 'contributor-resume' ), 'secondary small', 'submit', false ); ?>
			</form>
		</details>
		<?php
	}

	/**
	 * Fields of a Configure form.
	 *
	 * @param string $box   Box.
	 * @param array  $prefs Current choices.
	 */
	private static function fields( $box, array $prefs ) {
		if ( 'alerts' === $box ) {
			$labels = array(
				'support'       => __( 'Open support threads', 'contributor-resume' ),
				'release'       => __( 'New releases', 'contributor-resume' ),
				'downloads'     => __( 'Big changes in downloads', 'contributor-resume' ),
				'reviews'       => __( 'New reviews', 'contributor-resume' ),
				'compatibility' => __( 'Compatibility with WordPress', 'contributor-resume' ),
			);
			?>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Notes to show', 'contributor-resume' ); ?></legend>
				<?php foreach ( $labels as $topic => $label ) : ?>
					<label>
						<input type="checkbox" name="alerts[]" value="<?php echo esc_attr( $topic ); ?>" <?php checked( in_array( $topic, $prefs['alerts'], true ) ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<?php
			return;
		}

		$options = 'reviews' === $box ? self::REVIEWS : self::POSITIONS;
		$label   = 'reviews' === $box ? __( 'Reviews to show', 'contributor-resume' ) : __( 'Keywords to show', 'contributor-resume' );
		?>
		<label>
			<?php echo esc_html( $label ); ?>
			<select name="<?php echo esc_attr( $box ); ?>">
				<?php foreach ( $options as $option ) : ?>
					<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $prefs[ $box ], $option ); ?>><?php echo 0 === $option ? esc_html__( 'All', 'contributor-resume' ) : esc_html( number_format_i18n( $option ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<?php
	}
}
