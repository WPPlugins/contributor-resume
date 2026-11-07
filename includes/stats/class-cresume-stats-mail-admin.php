<?php
/**
 * Stats module: the Emails screen and its two handlers.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form where each administrator chooses the emails they get, and the button
 * that sends them a test.
 *
 * Both handlers require `manage_options` plus their own nonce, and write only to
 * the options of the user who is logged in on this site: no user id travels in
 * the request. What is posted is read through allowlists and then goes through
 * Cresume_Stats_Mail::sanitize(), which keeps only values of its closed lists.
 * The result is told on the screen by code (see Cresume_Stats_Admin::render_notice()),
 * never with text sent in the request.
 */
class Cresume_Stats_Mail_Admin {

	/**
	 * Nonce actions of the settings form and of the test button.
	 */
	const ACTION      = 'cresume_stats_mail';
	const TEST_ACTION = 'cresume_stats_mail_test';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_cresume_stats_mail', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_cresume_stats_mail_test', array( __CLASS__, 'handle_test' ) );
	}

	/**
	 * URL of the Emails screen, where the handlers send you back.
	 *
	 * @return string
	 */
	public static function url() {
		return Cresume_Stats_Admin::mail_url();
	}

	/*
	 * Handlers.
	 */

	/**
	 * Save the choices of the current user.
	 */
	public static function handle_save() {
		check_admin_referer( self::ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$raw = array();

		foreach ( Cresume_Stats_Mail::SCHEDULES as $schedule ) {
			$raw[ $schedule ] = isset( $_POST[ $schedule ] ) ? sanitize_key( wp_unslash( $_POST[ $schedule ] ) ) : '';
		}

		// Always sent, even when empty: with every box unticked nothing arrives,
		// and that has to mean «no topic» and not «the default».
		$raw['topics'] = ( isset( $_POST['topics'] ) && is_array( $_POST['topics'] ) ) ? array_map( 'sanitize_key', wp_unslash( $_POST['topics'] ) ) : array();
		// The topics the form showed: one it did not show comes on (1.6.0). A
		// form without the list (one from before 1.6.0) knew the old topics.
		if ( isset( $_POST['seen'] ) && is_array( $_POST['seen'] ) ) {
			$raw['seen'] = array_map( 'sanitize_key', wp_unslash( $_POST['seen'] ) );
		}

		$raw['overtakes'] = isset( $_POST['overtakes'] ) ? sanitize_key( wp_unslash( $_POST['overtakes'] ) ) : '';
		$raw['scope']  = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		$raw['jump']   = isset( $_POST['jump'] ) ? sanitize_key( wp_unslash( $_POST['jump'] ) ) : '';
		$raw['picked'] = ( isset( $_POST['picked'] ) && is_array( $_POST['picked'] ) ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['picked'] ) ) : array();

		Cresume_Stats_Mail::save( get_current_user_id(), Cresume_Stats_Mail::sanitize( $raw ) );

		wp_safe_redirect( Cresume_Stats_Admin::notice_url( 'mail_saved', self::url() ) );
		exit;
	}

	/**
	 * Send the current user a test email.
	 */
	public static function handle_test() {
		check_admin_referer( self::TEST_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$result = Cresume_Stats_Mail::send_test( get_current_user_id() );
		$code   = 'mail_test_sent';

		if ( is_wp_error( $result ) ) {
			$codes = array(
				'cresume_mail_wait'   => 'mail_test_wait',
				'cresume_mail_nodata' => 'mail_test_nodata',
			);
			$code  = isset( $codes[ $result->get_error_code() ] ) ? $codes[ $result->get_error_code() ] : 'mail_test_failed';
		}

		wp_safe_redirect( Cresume_Stats_Admin::notice_url( $code, self::url() ) );
		exit;
	}

	/*
	 * Screen.
	 */

	/**
	 * Print the content of the screen: the choices, where the emails go and the
	 * test button.
	 */
	public static function render() {
		$user_id = get_current_user_id();

		self::render_form( Cresume_Stats_Mail::prefs( $user_id ) );
		self::render_status( $user_id );
	}

	/**
	 * The form of choices.
	 *
	 * @param array $prefs Choices of the user.
	 */
	private static function render_form( array $prefs ) {
		$items     = Cresume_Stats_Store::tracked_items();
		$modes     = array(
			'off'     => __( 'Off', 'contributor-resume' ),
			'summary' => __( 'Summary', 'contributor-resume' ),
			'alerts'  => __( 'Alerts only', 'contributor-resume' ),
		);
		$schedules = array(
			'daily'   => array( __( 'Daily', 'contributor-resume' ), __( 'Sent after the daily collection.', 'contributor-resume' ) ),
			'weekly'  => array( __( 'Weekly', 'contributor-resume' ), __( 'Sent after the first collection of each week (Monday, UTC).', 'contributor-resume' ) ),
			'monthly' => array( __( 'Monthly', 'contributor-resume' ), __( 'Sent after the first collection of each month.', 'contributor-resume' ) ),
		);
		$topics    = array(
			'downloads'     => __( 'Big changes in downloads', 'contributor-resume' ),
			'installs'      => __( 'Active installs changing range', 'contributor-resume' ),
			'searches'      => __( 'Search positions', 'contributor-resume' ),
			'tags'          => __( 'Tag page positions', 'contributor-resume' ),
			'reviews'       => __( 'New reviews', 'contributor-resume' ),
			'rating'        => __( 'Changes in the average rating', 'contributor-resume' ),
			'support'       => __( 'More open support threads', 'contributor-resume' ),
			'compatibility' => __( 'Plugins not tested with a new WordPress version', 'contributor-resume' ),
			'competitors'   => __( 'Competitors: who passed whom, releases, closings and more', 'contributor-resume' ),
		);
		?>
		<section class="cresume-card cresume-stats-mail">
			<h2><?php esc_html_e( 'Stats by email', 'contributor-resume' ); ?></h2>
			<p class="cresume-stats-intro"><?php esc_html_e( 'Follow your plugins and themes from your inbox. Nothing is sent until you turn it on, and the choice is yours alone: each administrator sets up their own emails.', 'contributor-resume' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cresume-stats-mail-form">
				<input type="hidden" name="action" value="cresume_stats_mail" />
				<?php wp_nonce_field( self::ACTION ); ?>

				<div class="cresume-stats-mail-grid">
					<?php foreach ( $schedules as $key => $schedule ) : ?>
						<p class="cresume-stats-mail-field">
							<label for="cresume-mail-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $schedule[0] ); ?></strong></label>
							<select id="cresume-mail-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>">
								<?php foreach ( $modes as $mode => $label ) : ?>
									<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $prefs[ $key ], $mode ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<span class="description"><?php echo esc_html( $schedule[1] ); ?></span>
						</p>
					<?php endforeach; ?>
				</div>

				<p class="description"><?php esc_html_e( 'A summary brings the figures of the period, the biggest changes and the alerts. Alerts only sends an email when something happened, and none when nothing did. You get one email a day at most: schedules due on the same day are merged into one.', 'contributor-resume' ); ?></p>

				<fieldset class="cresume-stats-mail-fieldset">
					<legend><?php esc_html_e( 'What to include', 'contributor-resume' ); ?></legend>
					<div class="cresume-stats-mail-topics">
						<?php foreach ( $topics as $key => $label ) : ?>
							<label class="cresume-inline">
								<input type="checkbox" name="topics[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $prefs['topics'], true ) ); ?> />
								<input type="hidden" name="seen[]" value="<?php echo esc_attr( $key ); ?>" />
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>

				<p class="cresume-stats-mail-field">
					<label for="cresume-mail-overtakes"><strong><?php esc_html_e( 'Overtakes in searches and tags', 'contributor-resume' ); ?></strong></label>
					<select id="cresume-mail-overtakes" name="overtakes">
						<option value="rivals" <?php selected( $prefs['overtakes'], 'rivals' ); ?>><?php esc_html_e( 'Only from competitors, when there are some', 'contributor-resume' ); ?></option>
						<option value="all" <?php selected( $prefs['overtakes'], 'all' ); ?>><?php esc_html_e( 'From any plugin or theme next to yours', 'contributor-resume' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'With the first choice, a plugin or theme that has competitors only hears how they pass it or fall behind, in the Competitors group. One without competitors hears every overtake.', 'contributor-resume' ); ?></span>
				</p>

				<p class="cresume-stats-mail-field">
					<label for="cresume-mail-jump"><strong><?php esc_html_e( 'Smallest position change to report', 'contributor-resume' ); ?></strong></label>
					<select id="cresume-mail-jump" name="jump">
						<?php foreach ( Cresume_Stats_Mail::JUMPS as $jump ) : ?>
							<option value="<?php echo esc_attr( $jump ); ?>" <?php selected( (int) $prefs['jump'], $jump ); ?>>
								<?php
								/* translators: %d: number of places */
								echo esc_html( sprintf( _n( '%d place', '%d places', $jump, 'contributor-resume' ), $jump ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
					<span class="description"><?php esc_html_e( 'Smaller moves are left out. Entering or leaving the top 10, the first 100 or the first page of a tag is always reported.', 'contributor-resume' ); ?></span>
				</p>

				<fieldset class="cresume-stats-mail-fieldset cresume-stats-mail-scope">
					<legend><?php esc_html_e( 'Plugins and themes', 'contributor-resume' ); ?></legend>
					<label class="cresume-inline">
						<input type="radio" name="scope" value="all" <?php checked( $prefs['scope'], 'all' ); ?> />
						<?php esc_html_e( 'All of them', 'contributor-resume' ); ?>
					</label>
					<label class="cresume-inline">
						<input type="radio" name="scope" value="picked" <?php checked( $prefs['scope'], 'picked' ); ?> />
						<?php esc_html_e( 'Only the ones I pick', 'contributor-resume' ); ?>
					</label>
					<div class="cresume-stats-mail-pick">
						<?php foreach ( $items as $item ) : ?>
							<label>
								<input type="checkbox" name="picked[]" value="<?php echo esc_attr( $item->id ); ?>" <?php checked( in_array( (int) $item->id, array_map( 'intval', $prefs['picked'] ), true ) ); ?> />
								<?php echo esc_html( Cresume_Stats_Query::short_name( $item->name ) ); ?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'With none picked, all of them are included.', 'contributor-resume' ); ?></p>
					</div>
				</fieldset>

				<?php submit_button( __( 'Save email settings', 'contributor-resume' ), 'primary', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Where the emails go, the last one and the last error, and the test button.
	 *
	 * @param int $user_id Current user.
	 */
	private static function render_status( $user_id ) {
		$status = Cresume_Stats_Mail::status( $user_id );
		$format = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );
		?>
		<section class="cresume-card cresume-stats-mail">
			<h2><?php esc_html_e( 'Delivery', 'contributor-resume' ); ?></h2>

			<dl class="cresume-stats-facts">
				<dt><?php esc_html_e( 'Sent to', 'contributor-resume' ); ?></dt>
				<dd>
					<?php if ( '' !== $status['email'] ) : ?>
						<?php echo esc_html( $status['email'] ); ?>
						<span class="cresume-stats-sub"> · <a href="<?php echo esc_url( get_edit_profile_url( $user_id ) ); ?>"><?php esc_html_e( 'Change it in your profile', 'contributor-resume' ); ?></a></span>
					<?php else : ?>
						<?php esc_html_e( 'Your account has no valid email address.', 'contributor-resume' ); ?>
						<span class="cresume-stats-sub"> · <a href="<?php echo esc_url( get_edit_profile_url( $user_id ) ); ?>"><?php esc_html_e( 'Set it in your profile', 'contributor-resume' ); ?></a></span>
					<?php endif; ?>
				</dd>

				<dt><?php esc_html_e( 'Last email', 'contributor-resume' ); ?></dt>
				<dd><?php echo $status['last'] ? esc_html( wp_date( $format, $status['last'] ) ) : esc_html__( 'None yet', 'contributor-resume' ); ?></dd>

				<?php if ( $status['error_time'] ) : ?>
					<dt><?php esc_html_e( 'Last error', 'contributor-resume' ); ?></dt>
					<dd>
						<?php echo esc_html( '' !== $status['error'] ? $status['error'] : __( 'WordPress gave no details.', 'contributor-resume' ) ); ?>
						<span class="cresume-stats-sub"> · <?php echo esc_html( wp_date( $format, $status['error_time'] ) ); ?></span>
					</dd>
				<?php endif; ?>
			</dl>

			<?php if ( $status['error_time'] ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'The last email could not be sent. Check how your site sends email: an SMTP plugin or the settings of your host usually fix it.', 'contributor-resume' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cresume_stats_mail_test" />
				<?php wp_nonce_field( self::TEST_ACTION ); ?>
				<?php submit_button( __( 'Send me a test email', 'contributor-resume' ), 'secondary', 'submit', false, '' !== $status['email'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
				<p class="description"><?php esc_html_e( 'Sends the weekly summary with the alerts of the last 7 days, using your real data and the settings saved above. It does not affect your schedules.', 'contributor-resume' ); ?></p>
			</form>
		</section>
		<?php
	}
}
