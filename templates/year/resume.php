<?php
/**
 * Template: year in review, «Like your résumé» style.
 *
 * Same tokens as the résumé (skin, accent, radius, shadow, dark mode), so it
 * sits well next to the résumé page.
 *
 * @package Contributor_Resume
 *
 * @var array             $photo   Photo of the year (Cresume_Year_Photo).
 * @var array             $on      «What shows», key => bool.
 * @var Cresume_Year_View $view    Helpers.
 * @var array             $config  Résumé display config (Cresume_Block::resolve_config()).
 * @var bool              $preview Settings preview (every item, hidden by classes).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cresume_p      = $photo;
$cresume_person = $cresume_p['person'];
$cresume_year   = (int) $cresume_p['year'];

$cresume_classes = array(
	'cvy',
	'cvy-cv',
	'cvr-resume',
	'cvr-skin-' . sanitize_html_class( isset( $config['skin'] ) ? $config['skin'] : 'modern' ),
	'cvr-shadow-' . sanitize_html_class( isset( $config['shadow'] ) ? $config['shadow'] : 'subtle' ),
);

if ( isset( $config['dark_mode'] ) && 'dark' === $config['dark_mode'] ) {
	$cresume_classes[] = 'cvr-dark';
} elseif ( isset( $config['dark_mode'] ) && 'auto' === $config['dark_mode'] ) {
	$cresume_classes[] = 'cvr-auto';
}

if ( $preview ) {
	$cresume_classes[] = 'cvy-preview';
}

$cresume_styles = array();

if ( ! empty( $config['use_theme_accent'] ) ) {
	$cresume_styles[] = '--cvr-accent:var(--wp--preset--color--primary, #3858e9)';
} elseif ( ! empty( $config['accent'] ) && sanitize_hex_color( $config['accent'] ) ) {
	$cresume_styles[] = '--cvr-accent:' . sanitize_hex_color( $config['accent'] );
}

if ( isset( $config['radius'] ) && '' !== $config['radius'] && null !== $config['radius'] ) {
	$cresume_styles[] = '--cvr-radius:' . absint( $config['radius'] ) . 'px';
}

$cresume_badge_total = ( $view->has( 'badges' ) ? count( $cresume_p['badges'] ) : 0 ) + ( $view->has( 'credits' ) ? count( $cresume_p['credits'] ) : 0 );
?>
<section class="<?php echo esc_attr( implode( ' ', $cresume_classes ) ); ?>" style="<?php echo esc_attr( implode( ';', $cresume_styles ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: year */ __( 'Year in review %d', 'contributor-resume' ), $cresume_year ) ); ?>">
	<div class="cvy-cv-hero">
		<?php if ( $view->has( 'photo' ) ) : ?>
			<img class="cvy-cv-ava" data-item="photo" src="<?php echo esc_url( $cresume_person['avatar'] ); ?>" alt="" width="96" height="96" loading="lazy">
		<?php endif; ?>
		<div>
			<p class="cvy-cv-name"><?php echo esc_html( sprintf( /* translators: %d: year */ __( 'My %d in WordPress', 'contributor-resume' ), $cresume_year ) ); ?></p>
			<p class="cvy-cv-job"><?php echo esc_html( $cresume_person['name'] ); ?></p>
			<p class="cvy-cv-meta">
				<b><?php echo esc_html( '@' . $cresume_person['username'] ); ?></b>
				<?php
				$cresume_meta = array();
				if ( $cresume_person['badges'] ) {
					/* translators: %s: number of badges */
					$cresume_meta[] = sprintf( _n( '%s badge', '%s badges', $cresume_person['badges'], 'contributor-resume' ), $view->num( $cresume_person['badges'] ) );
				}
				if ( $cresume_person['joined'] ) {
					/* translators: %d: year */
					$cresume_meta[] = sprintf( __( 'on WordPress.org since %d', 'contributor-resume' ), $cresume_person['joined'] );
				}
				if ( $cresume_meta ) {
					echo esc_html( ', ' . implode( ', ', $cresume_meta ) );
				}
				?>
			</p>
		</div>
	</div>

	<?php if ( $view->has( 'contrib' ) || $view->has( 'strings' ) || $view->has( 'downloads' ) || $view->has( 'hours' ) ) : ?>
		<h3 class="cvy-cv-title"><?php esc_html_e( 'Impact of the year', 'contributor-resume' ); ?></h3>
		<div class="cvy-cv-tiles">
			<?php if ( $view->has( 'contrib' ) ) : ?>
				<div class="cvy-cv-tile" data-item="contrib"><small><?php esc_html_e( 'Contributions', 'contributor-resume' ); ?></small><b data-cvy-count="<?php echo esc_attr( $cresume_p['contrib']['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['contrib']['total'] ) ); ?></b><span><?php echo esc_html( sprintf( /* translators: 1: high impact, 2: medium impact */ __( '%1$s high impact and %2$s medium impact', 'contributor-resume' ), $view->num( $cresume_p['contrib']['high'] ), $view->num( $cresume_p['contrib']['medium'] ) ) ); ?></span></div>
			<?php endif; ?>
			<?php if ( $view->has( 'strings' ) ) : ?>
				<div class="cvy-cv-tile" data-item="strings"><small><?php esc_html_e( 'Strings translated', 'contributor-resume' ); ?></small><b data-cvy-count="<?php echo esc_attr( $cresume_p['strings']['translated'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['strings']['translated'] ) ); ?></b><span><?php echo esc_html( sprintf( /* translators: %s: strings reviewed */ __( 'and %s reviewed', 'contributor-resume' ), $view->num( $cresume_p['strings']['reviewed'] ) ) ); ?></span></div>
			<?php endif; ?>
			<?php if ( $view->has( 'downloads' ) ) : ?>
				<div class="cvy-cv-tile" data-item="downloads"><small><?php esc_html_e( 'Downloads of your plugins and themes', 'contributor-resume' ); ?></small><b data-cvy-count="<?php echo esc_attr( $cresume_p['downloads']['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['downloads']['total'] ) ); ?></b><span><?php echo esc_html( sprintf( /* translators: %s: number of items */ _n( 'across %s item', 'across %s items', $cresume_p['downloads']['items'], 'contributor-resume' ), $view->num( $cresume_p['downloads']['items'] ) ) ); ?></span></div>
			<?php endif; ?>
			<?php if ( $view->has( 'hours' ) ) : ?>
				<div class="cvy-cv-tile" data-item="hours"><small><?php esc_html_e( 'Hours pledged', 'contributor-resume' ); ?></small><b><?php echo esc_html( '≈' . $view->num( $cresume_p['hours']['year'] ) ); ?></b><span><?php echo esc_html( sprintf( /* translators: %s: hours per week */ __( '%s hours a week', 'contributor-resume' ), $view->num( $cresume_p['hours']['week'] ) ) ); ?></span></div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $view->has( 'teams' ) ) : ?>
		<h3 class="cvy-cv-title" data-item="teams"><?php esc_html_e( 'Where you contributed', 'contributor-resume' ); ?></h3>
		<div class="cvy-cv-badges" data-item="teams">
			<?php foreach ( $cresume_p['teams'] as $cresume_i => $cresume_team ) : ?>
				<span class="cvy-cv-badge" style="--dot:<?php echo esc_attr( Cresume_Year_View::team_color( $cresume_i ) ); ?>"><?php echo esc_html( $cresume_team['team'] ); ?> <em><?php echo esc_html( $view->pct( $cresume_team['pct'] ) ); ?></em></span>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $cresume_badge_total > 0 ) : ?>
		<h3 class="cvy-cv-title"><?php esc_html_e( 'Badges and credits', 'contributor-resume' ); ?><span><?php echo esc_html( $view->num( $cresume_badge_total ) ); ?></span></h3>
		<ul class="cvy-cv-badges">
			<?php if ( $view->has( 'badges' ) ) : ?>
				<?php foreach ( $cresume_p['badges'] as $cresume_badge ) : ?>
					<li class="cvr-badge cvr-badge--<?php echo esc_attr( sanitize_html_class( $cresume_badge['type'] ) ); ?>" data-item="badges"><span class="cvr-badge__label"><?php echo esc_html( $cresume_badge['label'] ); ?></span><?php if ( $cresume_badge['month'] ) : ?> <span class="cvr-badge__year"><?php echo esc_html( $view->month( $cresume_badge['month'] ) ); ?></span><?php endif; ?></li>
				<?php endforeach; ?>
			<?php endif; ?>
			<?php if ( $view->has( 'credits' ) ) : ?>
				<?php foreach ( $cresume_p['credits'] as $cresume_version ) : ?>
					<li class="cvr-badge" data-item="credits"><span class="cvr-badge__label"><?php echo esc_html( sprintf( /* translators: %s: WordPress version */ __( 'Credit in WordPress %s', 'contributor-resume' ), $cresume_version ) ); ?></span></li>
				<?php endforeach; ?>
			<?php endif; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $view->has( 'events' ) ) : ?>
		<h3 class="cvy-cv-title" data-item="events"><?php esc_html_e( 'Talks and events', 'contributor-resume' ); ?><span><?php echo esc_html( $view->num( count( $cresume_p['events'] ) ) ); ?></span></h3>
		<div class="cvy-cv-list" data-item="events">
			<?php foreach ( $cresume_p['events'] as $cresume_event ) : ?>
				<div class="cvy-cv-card">
					<?php if ( $cresume_event['url'] ) : ?>
						<a href="<?php echo esc_url( $cresume_event['url'] ); ?>"><?php echo esc_html( $cresume_event['event'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $cresume_event['event'] ); ?>
					<?php endif; ?>
					<small><?php echo esc_html( $cresume_event['meetup'] ? sprintf( /* translators: %s: role */ __( 'Meetup, %s', 'contributor-resume' ), $view->role( $cresume_event ) ) : $view->role( $cresume_event ) ); ?></small>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $view->has( 'plugins' ) ) : ?>
		<h3 class="cvy-cv-title" data-item="plugins"><?php esc_html_e( 'New plugins', 'contributor-resume' ); ?><span><?php echo esc_html( $view->num( count( $cresume_p['plugins'] ) ) ); ?></span></h3>
		<div class="cvy-cv-badges" data-item="plugins">
			<?php foreach ( $cresume_p['plugins'] as $cresume_plugin ) : ?>
				<a class="cvy-cv-badge" href="<?php echo esc_url( $cresume_plugin['url'] ); ?>"><?php echo esc_html( $cresume_plugin['name'] ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $view->has( 'themes' ) ) : ?>
		<h3 class="cvy-cv-title" data-item="themes"><?php esc_html_e( 'New themes', 'contributor-resume' ); ?><span><?php echo esc_html( $view->num( count( $cresume_p['themes'] ) ) ); ?></span></h3>
		<div class="cvy-cv-badges" data-item="themes">
			<?php foreach ( $cresume_p['themes'] as $cresume_theme ) : ?>
				<a class="cvy-cv-badge" href="<?php echo esc_url( $cresume_theme['url'] ); ?>"><?php echo esc_html( $cresume_theme['name'] ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="cvy-cv-foot">
		<span><?php esc_html_e( 'Data from WordPress.org. Made with Contributor Résumé.', 'contributor-resume' ); ?></span>
	</div>
</section>
