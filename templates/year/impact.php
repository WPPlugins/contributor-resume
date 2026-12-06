<?php
/**
 * Template: year in review, «Impact» style.
 *
 * @package Contributor_Resume
 *
 * @var array             $photo   Photo of the year (Cresume_Year_Photo).
 * @var array             $on      «What shows», key => bool.
 * @var Cresume_Year_View $view    Helpers.
 * @var bool              $preview Settings preview (every item, hidden by classes).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cresume_p      = $photo;
$cresume_person = $cresume_p['person'];
$cresume_year   = (int) $cresume_p['year'];
$cresume_claim  = $view->claim();
?>
<section class="cvy cvy-im<?php echo $preview ? ' cvy-preview' : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: year */ __( 'Year in review %d', 'contributor-resume' ), $cresume_year ) ); ?>">
	<div class="cvy-im-head">
		<?php if ( $view->has( 'photo' ) ) : ?>
			<img class="cvy-im-avatar" data-item="photo" src="<?php echo esc_url( $cresume_person['avatar'] ); ?>" alt="" width="56" height="56" loading="lazy">
		<?php endif; ?>
		<div>
			<strong><?php echo esc_html( $cresume_person['name'] ); ?></strong>
			<small>
				<?php
				echo esc_html(
					$cresume_person['joined']
						/* translators: 1: username, 2: year */
						? sprintf( __( '@%1$s, on WordPress.org since %2$d', 'contributor-resume' ), $cresume_person['username'], $cresume_person['joined'] )
						: '@' . $cresume_person['username']
				);
				?>
			</small>
		</div>
	</div>
	<div class="cvy-im-year"><?php echo esc_html( $cresume_year ); ?></div>
	<?php if ( '' !== $cresume_claim ) : ?>
		<p class="cvy-im-claim"><?php echo esc_html( $cresume_claim ); ?></p>
	<?php endif; ?>

	<div class="cvy-im-grid">
		<?php
		if ( $view->has( 'contrib' ) ) :
			$cresume_c = $cresume_p['contrib'];
			?>
			<div class="cvy-tile" data-item="contrib">
				<h3><?php esc_html_e( 'Contributions', 'contributor-resume' ); ?></h3>
				<div class="cvy-big" data-cvy-count="<?php echo esc_attr( $cresume_c['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_c['total'] ) ); ?></div>
				<div class="cvy-sub"><?php esc_html_e( 'in the last 12 months', 'contributor-resume' ); ?></div>
				<div class="cvy-split">
					<div><b><?php echo esc_html( $view->num( $cresume_c['high'] ) ); ?></b><?php esc_html_e( 'high impact', 'contributor-resume' ); ?></div>
					<div><b><?php echo esc_html( $view->num( $cresume_c['medium'] ) ); ?></b><?php esc_html_e( 'medium impact', 'contributor-resume' ); ?></div>
				</div>
			</div>
		<?php endif; ?>

		<?php
		if ( $view->has( 'teams' ) ) :
			$cresume_offset = 0;
			$cresume_circ   = 251.33;
			?>
			<div class="cvy-tile" data-item="teams">
				<h3><?php esc_html_e( 'Where you made them', 'contributor-resume' ); ?></h3>
				<div class="cvy-donut-row">
					<svg class="cvy-donut" viewBox="0 0 100 100" aria-hidden="true">
						<circle cx="50" cy="50" r="40" fill="none" stroke="#262c3b" stroke-width="16"/>
						<?php
						foreach ( $cresume_p['teams'] as $cresume_i => $cresume_team ) :
							$cresume_len = round( $cresume_circ * max( 1, $cresume_team['pct'] ) / 100, 2 );
							?>
							<circle cx="50" cy="50" r="40" fill="none" stroke="<?php echo esc_attr( Cresume_Year_View::team_color( $cresume_i ) ); ?>" stroke-width="16" stroke-dasharray="<?php echo esc_attr( $cresume_len . ' ' . $cresume_circ ); ?>" stroke-dashoffset="<?php echo esc_attr( - $cresume_offset ); ?>"/>
							<?php
							$cresume_offset += $cresume_len;
						endforeach;
						?>
					</svg>
					<ul class="cvy-legend">
						<?php foreach ( $cresume_p['teams'] as $cresume_i => $cresume_team ) : ?>
							<li><i style="background:<?php echo esc_attr( Cresume_Year_View::team_color( $cresume_i ) ); ?>"></i><?php echo esc_html( $cresume_team['team'] ); ?><span><?php echo esc_html( $view->pct( $cresume_team['pct'] ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $view->has( 'strings' ) ) : ?>
			<div class="cvy-tile" data-item="strings">
				<h3><?php esc_html_e( 'Translations', 'contributor-resume' ); ?></h3>
				<div class="cvy-big" data-cvy-count="<?php echo esc_attr( $cresume_p['strings']['translated'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['strings']['translated'] ) ); ?></div>
				<div class="cvy-sub"><?php esc_html_e( 'strings translated', 'contributor-resume' ); ?></div>
				<div class="cvy-split">
					<div><b><?php echo esc_html( $view->num( $cresume_p['strings']['reviewed'] ) ); ?></b><?php esc_html_e( 'reviewed', 'contributor-resume' ); ?></div>
				</div>
			</div>
		<?php endif; ?>

		<?php
		if ( $view->has( 'downloads' ) ) :
			$cresume_d    = $cresume_p['downloads'];
			$cresume_bars = $view->bars();
			?>
			<div class="cvy-tile cvy-wide" data-item="downloads">
				<h3><?php esc_html_e( 'Downloads of your plugins and themes', 'contributor-resume' ); ?></h3>
				<div class="cvy-big" data-cvy-count="<?php echo esc_attr( $cresume_d['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_d['total'] ) ); ?></div>
				<div class="cvy-sub">
					<?php
					if ( $cresume_d['best'] ) {
						echo esc_html(
							sprintf(
								/* translators: 1: month name, 2: downloads that month */
								__( 'Best month: %1$s (%2$s)', 'contributor-resume' ),
								$view->month( $cresume_d['best'] ),
								$view->num( $cresume_d['months'][ $cresume_d['best'] - 1 ] )
							)
						);
					}
					?>
				</div>
				<div class="cvy-bars" aria-hidden="true">
					<?php foreach ( $cresume_bars['heights'] as $cresume_m => $cresume_h ) : ?>
						<div<?php echo $cresume_m === $cresume_bars['partial'] ? ' class="cvy-partial"' : ''; ?> style="height:<?php echo esc_attr( $cresume_h ); ?>%"></div>
					<?php endforeach; ?>
				</div>
				<div class="cvy-bars-x" aria-hidden="true">
					<?php foreach ( $view->month_initials() as $cresume_initial ) : ?>
						<span><?php echo esc_html( $cresume_initial ); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $view->has( 'badges' ) || $view->has( 'credits' ) ) : ?>
			<div class="cvy-tile">
				<?php if ( $view->has( 'badges' ) ) : ?>
					<h3 data-item="badges"><?php esc_html_e( 'New badges', 'contributor-resume' ); ?></h3>
					<div class="cvy-chips" data-item="badges">
						<?php foreach ( $cresume_p['badges'] as $cresume_badge ) : ?>
							<span class="cvy-chip cvy-chip-badge"><?php echo esc_html( $cresume_badge['month'] ? $cresume_badge['label'] . ', ' . $view->month( $cresume_badge['month'] ) : $cresume_badge['label'] ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php if ( $view->has( 'credits' ) ) : ?>
					<h3 data-item="credits" class="cvy-h3-next"><?php esc_html_e( 'Credits in core', 'contributor-resume' ); ?></h3>
					<div class="cvy-chips" data-item="credits">
						<?php foreach ( $cresume_p['credits'] as $cresume_version ) : ?>
							<span class="cvy-chip"><?php echo esc_html( 'WordPress ' . $cresume_version ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $view->has( 'events' ) ) : ?>
			<div class="cvy-tile cvy-wide" data-item="events">
				<h3><?php esc_html_e( 'On stage', 'contributor-resume' ); ?></h3>
				<ul class="cvy-events">
					<?php foreach ( $cresume_p['events'] as $cresume_event ) : ?>
						<li>
							<?php if ( $cresume_event['url'] ) : ?>
								<a href="<?php echo esc_url( $cresume_event['url'] ); ?>"><?php echo esc_html( $cresume_event['event'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $cresume_event['event'] ); ?>
							<?php endif; ?>
							<span><?php echo esc_html( $view->role( $cresume_event ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<?php
		// New plugins and new themes, each with the installs and rating of all
		// the author's plugins or themes when the downloads are shown.
		$cresume_kinds = array();
		if ( $view->has( 'plugins' ) ) {
			$cresume_kinds['plugins'] = __( 'Plugins published', 'contributor-resume' );
		}
		if ( $view->has( 'themes' ) ) {
			$cresume_kinds['themes'] = __( 'Themes published', 'contributor-resume' );
		}
		foreach ( $cresume_kinds as $cresume_kind => $cresume_title ) :
			$cresume_items = $cresume_p[ $cresume_kind ];
			$cresume_reach = $view->reach( $cresume_kind );
			?>
			<div class="cvy-tile" data-item="<?php echo esc_attr( $cresume_kind ); ?>">
				<h3><?php echo esc_html( $cresume_title ); ?></h3>
				<div class="cvy-big"><?php echo esc_html( $view->num( count( $cresume_items ) ) ); ?></div>
				<div class="cvy-sub">
					<?php
					$cresume_names = wp_list_pluck( array_slice( $cresume_items, 0, 4 ), 'name' );
					$cresume_more  = count( $cresume_items ) - count( $cresume_names );
					if ( $cresume_more > 0 ) {
						/* translators: %s: number of other plugins or themes */
						$cresume_names[] = sprintf( _n( '%s more', '%s more', $cresume_more, 'contributor-resume' ), $view->num( $cresume_more ) );
					}
					echo esc_html( wp_sprintf( '%l', $cresume_names ) );
					?>
				</div>
				<?php if ( $view->has( 'downloads' ) && $cresume_reach['installs'] > 0 ) : ?>
					<div class="cvy-split" data-item="downloads">
						<div><b><?php echo esc_html( $view->num( $cresume_reach['installs'] ) ); ?></b><?php esc_html_e( 'active installs today', 'contributor-resume' ); ?></div>
						<?php if ( $cresume_reach['ratings'] > 0 ) : ?>
							<div><b><?php echo esc_html( $view->num( $cresume_reach['rating'], 2 ) . ' ★' ); ?></b><?php echo esc_html( sprintf( /* translators: %s: number of ratings */ _n( '%s rating', '%s ratings', $cresume_reach['ratings'], 'contributor-resume' ), $view->num( $cresume_reach['ratings'] ) ) ); ?></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<?php if ( $view->has( 'hours' ) ) : ?>
			<div class="cvy-tile" data-item="hours">
				<h3><?php esc_html_e( 'Hours pledged', 'contributor-resume' ); ?></h3>
				<div class="cvy-big"><?php echo esc_html( '≈' . $view->num( $cresume_p['hours']['year'] ) ); ?></div>
				<div class="cvy-sub"><?php echo esc_html( sprintf( /* translators: %s: hours per week */ __( '%s hours a week through Five for the Future', 'contributor-resume' ), $view->num( $cresume_p['hours']['week'] ) ) ); ?></div>
			</div>
		<?php endif; ?>
	</div>

	<div class="cvy-im-foot">
		<span><?php esc_html_e( 'Data from WordPress.org. Made with Contributor Résumé.', 'contributor-resume' ); ?></span>
	</div>
</section>
