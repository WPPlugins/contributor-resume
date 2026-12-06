<?php
/**
 * Template: year in review, «Passport» style.
 *
 * Without JavaScript the pages stack one under the other; year.js turns them
 * into a book (one spread at a time) and honours «reduce motion».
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
$cresume_uid    = wp_unique_id( 'cvy-' );

// Pages, paired later into spreads. Optional pages only when they have something.
$cresume_pages = array( 'identity', 'figures' );

if ( $view->has( 'badges' ) || $view->has( 'credits' ) ) {
	$cresume_pages[] = 'visas';
}
if ( $view->has( 'events' ) ) {
	$cresume_pages[] = 'entries';
}
if ( $view->has( 'teams' ) ) {
	$cresume_pages[] = 'teams';
}
if ( 0 === count( $cresume_pages ) % 2 ) {
	$cresume_pages[] = 'notes';
}
$cresume_pages[] = 'luggage';

$cresume_spreads = array_chunk( $cresume_pages, 2 );
$cresume_folio   = 0;
?>
<section class="cvy cvy-pp cvy-static<?php echo $preview ? ' cvy-preview' : ''; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: year */ __( 'Contribution passport %d', 'contributor-resume' ), $cresume_year ) ); ?>" data-cvy-book>
	<svg width="0" height="0" class="cvy-defs" aria-hidden="true" focusable="false">
		<filter id="<?php echo esc_attr( $cresume_uid ); ?>-ink" x="-10%" y="-10%" width="120%" height="120%">
			<feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="2" seed="7" result="n"/>
			<feDisplacementMap in="SourceGraphic" in2="n" scale="2.2" xChannelSelector="R" yChannelSelector="G" result="d"/>
			<feColorMatrix in="n" type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 -2.4 2.05" result="holes"/>
			<feComposite in="d" in2="holes" operator="in"/>
		</filter>
	</svg>
	<div class="cvy-pp-book" style="--cvy-ink-filter:url(#<?php echo esc_attr( $cresume_uid ); ?>-ink)">

		<div class="cvy-pp-spread" data-i="0">
			<button class="cvy-pp-cover" type="button" data-go="next" aria-label="<?php esc_attr_e( 'Open the passport', 'contributor-resume' ); ?>">
				<span class="cvy-t1"><?php esc_html_e( 'WordPress community', 'contributor-resume' ); ?></span>
				<img class="cvy-pp-emblem" src="<?php echo esc_url( CRESUME_URL . 'assets/year/emblem.svg' ); ?>" alt="" width="120" height="120">
				<span>
					<span class="cvy-t2"><?php esc_html_e( 'Contribution passport', 'contributor-resume' ); ?></span>
					<span class="cvy-yy"><?php echo esc_html( $cresume_year ); ?></span>
				</span>
				<span class="cvy-open"><?php esc_html_e( 'Click to open it', 'contributor-resume' ); ?></span>
			</button>
		</div>

		<?php foreach ( $cresume_spreads as $cresume_si => $cresume_spread ) : ?>
		<div class="cvy-pp-spread" data-i="<?php echo esc_attr( $cresume_si + 1 ); ?>">
			<?php
			foreach ( $cresume_spread as $cresume_side => $cresume_page ) :
				++$cresume_folio;
				$cresume_lr   = 0 === $cresume_side ? 'l' : 'r';
				$cresume_last = $cresume_si === count( $cresume_spreads ) - 1 && 'r' === $cresume_lr;
				?>
			<div class="cvy-pp-page <?php echo esc_attr( $cresume_lr ); ?>">

				<?php if ( 'identity' === $cresume_page ) : ?>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'WordPress community', 'contributor-resume' ); ?></span><span><?php esc_html_e( 'Holder', 'contributor-resume' ); ?></span></div>
					<?php if ( $view->has( 'photo' ) ) : ?>
						<span class="cvy-pp-ghost" data-item="photo" aria-hidden="true" style="background-image:url('<?php echo esc_attr( Cresume_Year_View::css_url( $cresume_person['avatar'] ) ); ?>')"></span>
					<?php endif; ?>
					<div class="cvy-pp-id-grid">
						<?php if ( $view->has( 'photo' ) ) : ?>
							<img class="cvy-pp-photo" data-item="photo" src="<?php echo esc_url( $cresume_person['avatar'] ); ?>" alt="<?php echo esc_attr( sprintf( /* translators: %s: person name */ __( 'Profile photo of %s', 'contributor-resume' ), $cresume_person['name'] ) ); ?>" width="92" height="123" loading="lazy">
						<?php else : ?>
							<span class="cvy-pp-photo cvy-pp-photo--none" aria-hidden="true"></span>
						<?php endif; ?>
						<dl class="cvy-pp-fields">
							<?php if ( '' !== $cresume_person['last'] ) : ?>
								<div><dt><?php esc_html_e( 'Surname', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( $view->upper( $cresume_person['last'] ) ); ?></dd></div>
							<?php endif; ?>
							<div><dt><?php esc_html_e( 'Given name', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( $view->upper( $cresume_person['first'] ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'WordPress.org username', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( $cresume_person['username'] ); ?></dd></div>
							<?php if ( ! empty( $cresume_person['joined'] ) ) : ?>
								<div><dt><?php esc_html_e( 'Member since', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( $cresume_person['joined'] ); ?></dd></div>
							<?php endif; ?>
							<?php if ( $view->has( 'teams' ) ) : ?>
								<div data-item="teams"><dt><?php esc_html_e( 'Main team', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( $cresume_p['teams'][0]['team'] ); ?></dd></div>
							<?php endif; ?>
							<?php if ( $view->has( 'hours' ) ) : ?>
								<div data-item="hours"><dt><?php esc_html_e( 'Commitment', 'contributor-resume' ); ?></dt><dd><?php echo esc_html( sprintf( /* translators: %s: hours per week */ __( '%s h a week', 'contributor-resume' ), $view->num( $cresume_p['hours']['week'] ) ) ); ?></dd></div>
							<?php endif; ?>
						</dl>
					</div>
					<?php if ( $view->has( 'signature' ) ) : ?>
						<div class="cvy-pp-sign" data-item="signature"><?php esc_html_e( 'Signature of the holder', 'contributor-resume' ); ?><span aria-hidden="true"><?php echo esc_html( $cresume_person['name'] ); ?></span></div>
						<div class="cvy-pp-mrz" data-item="signature" aria-hidden="true">
							<?php foreach ( $view->mrz() as $cresume_line ) : ?>
								<span><?php echo esc_html( $cresume_line ); ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

				<?php elseif ( 'figures' === $cresume_page ) : ?>
					<span class="cvy-pp-wm" aria-hidden="true"><?php echo esc_html( $view->short_year() ); ?></span>
					<div class="cvy-pp-hdr"><span><?php echo esc_html( sprintf( /* translators: %d: year */ __( 'Year %d', 'contributor-resume' ), $cresume_year ) ); ?></span><span><?php echo esc_html( $view->until_label() ); ?></span></div>
					<h3><?php esc_html_e( 'Your year in numbers', 'contributor-resume' ); ?></h3>
					<?php
					if ( $view->has( 'contrib' ) ) :
						$cresume_c     = $cresume_p['contrib'];
						$cresume_share_high = $cresume_c['total'] > 0 ? round( 100 * $cresume_c['high'] / $cresume_c['total'], 1 ) : 0;
						?>
						<div class="cvy-pp-big" data-item="contrib" data-cvy-count="<?php echo esc_attr( $cresume_c['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_c['total'] ) ); ?></div>
						<div class="cvy-pp-cap" data-item="contrib"><?php esc_html_e( 'contributions on WordPress.org', 'contributor-resume' ); ?></div>
						<div class="cvy-pp-split" data-item="contrib" aria-hidden="true"><i style="width:<?php echo esc_attr( $cresume_share_high ); ?>%"></i><i style="width:<?php echo esc_attr( 100 - $cresume_share_high ); ?>%"></i></div>
						<div class="cvy-pp-legend" data-item="contrib">
							<span><?php echo wp_kses( sprintf( /* translators: %s: number */ __( '%s high impact', 'contributor-resume' ), '<b>' . esc_html( $view->num( $cresume_c['high'] ) ) . '</b>' ), array( 'b' => array() ) ); ?></span>
							<span><?php echo wp_kses( sprintf( /* translators: %s: number */ __( '%s medium impact', 'contributor-resume' ), '<b>' . esc_html( $view->num( $cresume_c['medium'] ) ) . '</b>' ), array( 'b' => array() ) ); ?></span>
						</div>
					<?php endif; ?>
					<div class="cvy-pp-rows">
						<?php if ( $view->has( 'strings' ) ) : ?>
							<div data-item="strings"><span><?php esc_html_e( 'Strings translated', 'contributor-resume' ); ?></span><b data-cvy-count="<?php echo esc_attr( $cresume_p['strings']['translated'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['strings']['translated'] ) ); ?></b></div>
							<div data-item="strings"><span><?php esc_html_e( 'Strings reviewed', 'contributor-resume' ); ?></span><b data-cvy-count="<?php echo esc_attr( $cresume_p['strings']['reviewed'] ); ?>"><?php echo esc_html( $view->num( $cresume_p['strings']['reviewed'] ) ); ?></b></div>
						<?php endif; ?>
						<?php if ( $view->has( 'events' ) && $view->talks() > 0 ) : ?>
							<div data-item="events"><span><?php esc_html_e( 'Talks at WordCamps and meetups', 'contributor-resume' ); ?></span><b><?php echo esc_html( $view->num( $view->talks() ) ); ?></b></div>
						<?php endif; ?>
						<?php if ( $view->has( 'events' ) && $view->organized() > 0 ) : ?>
							<div data-item="events"><span><?php esc_html_e( 'Events organized', 'contributor-resume' ); ?></span><b><?php echo esc_html( $view->num( $view->organized() ) ); ?></b></div>
						<?php endif; ?>
						<?php if ( $view->has( 'hours' ) ) : ?>
							<div data-item="hours"><span><?php esc_html_e( 'Hours pledged', 'contributor-resume' ); ?></span><b><?php echo esc_html( '≈' . $view->num( $cresume_p['hours']['year'] ) ); ?></b></div>
						<?php endif; ?>
					</div>

				<?php elseif ( 'visas' === $cresume_page ) : ?>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'Visas granted', 'contributor-resume' ); ?></span><span><?php echo esc_html( $cresume_year ); ?></span></div>
					<h3><?php esc_html_e( 'Badges and credits', 'contributor-resume' ); ?></h3>
					<div class="cvy-pp-visas">
						<?php
						$cresume_i = 0;
						if ( $view->has( 'badges' ) ) :
							foreach ( $cresume_p['badges'] as $cresume_badge ) :
								?>
								<span class="cvy-stamp cvy-stamp-rect" data-item="badges" style="--c:<?php echo esc_attr( $view->ink( $cresume_i + 1 ) ); ?>;--r:<?php echo esc_attr( ( 0 === $cresume_i % 2 ? -4 : 5 ) ); ?>deg;--i:<?php echo esc_attr( $cresume_i ); ?>"><small><?php esc_html_e( 'Visa', 'contributor-resume' ); ?></small><strong><?php echo esc_html( $cresume_badge['label'] ); ?></strong><small><?php echo esc_html( $cresume_badge['month'] ? $view->month( $cresume_badge['month'] ) . ' ' . $cresume_year : (string) $cresume_year ); ?></small></span>
								<?php
								++$cresume_i;
							endforeach;
						endif;
						if ( $view->has( 'credits' ) ) :
							foreach ( $cresume_p['credits'] as $cresume_version ) :
								?>
								<span class="cvy-stamp cvy-stamp-oval" data-item="credits" style="--c:<?php echo esc_attr( $view->ink( $cresume_i ) ); ?>;--r:<?php echo esc_attr( ( 0 === $cresume_i % 2 ? -9 : 7 ) ); ?>deg;--i:<?php echo esc_attr( $cresume_i ); ?>"><?php esc_html_e( 'Credit in', 'contributor-resume' ); ?><strong><?php echo esc_html( 'WordPress ' . $cresume_version ); ?></strong></span>
								<?php
								++$cresume_i;
							endforeach;
						endif;
						?>
					</div>

				<?php elseif ( 'entries' === $cresume_page ) : ?>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'Entries recorded', 'contributor-resume' ); ?></span><span><?php echo esc_html( $cresume_year ); ?></span></div>
					<h3 data-item="events"><?php esc_html_e( 'Where you spoke and organized', 'contributor-resume' ); ?></h3>
					<div class="cvy-pp-entries" data-item="events">
						<?php
						$cresume_rot = array( -12, 9, -4, 14, -15, 6, -8, 11 );
						foreach ( array_slice( $cresume_p['events'], 0, 8 ) as $cresume_i => $cresume_event ) :
							$cresume_style = '--c:' . $view->ink( $cresume_i ) . ';--r:' . $cresume_rot[ $cresume_i % 8 ] . 'deg;--i:' . $cresume_i;
							if ( empty( $cresume_event['meetup'] ) ) :
								$cresume_top  = $view->upper( $view->stamp_name( $cresume_event['event'] ) );
								$cresume_size = $view->length( $cresume_top ) > 15 ? max( 6.4, 9.4 - ( $view->length( $cresume_top ) - 15 ) * 0.5 ) : 9.4;
								$cresume_arc  = $cresume_uid . '-arc' . $cresume_i;
								?>
								<span class="cvy-stamp cvy-stamp-round" style="<?php echo esc_attr( $cresume_style ); ?>" role="img" aria-label="<?php echo esc_attr( $cresume_event['event'] . ', ' . $view->role( $cresume_event ) ); ?>"><svg viewBox="0 0 120 120" aria-hidden="true"><defs><path id="<?php echo esc_attr( $cresume_arc ); ?>t" d="M 16,60 A 44,44 0 0,1 104,60"/><path id="<?php echo esc_attr( $cresume_arc ); ?>b" d="M 13,60 A 47,47 0 0,0 107,60"/></defs><circle cx="60" cy="60" r="56" fill="none" stroke="currentColor" stroke-width="3"/><circle cx="60" cy="60" r="37" fill="none" stroke="currentColor" stroke-width="1.4"/><text font-size="<?php echo esc_attr( round( $cresume_size, 1 ) ); ?>" letter-spacing="0.8"><textPath href="#<?php echo esc_attr( $cresume_arc ); ?>t" startOffset="50%" text-anchor="middle"><?php echo esc_html( $cresume_top ); ?></textPath></text><text font-size="8" letter-spacing="2"><textPath href="#<?php echo esc_attr( $cresume_arc ); ?>b" startOffset="50%" text-anchor="middle"><?php echo esc_html( $view->upper( $view->role( $cresume_event ) ) ); ?></textPath></text><circle cx="12" cy="60" r="1.8" fill="currentColor"/><circle cx="108" cy="60" r="1.8" fill="currentColor"/><text x="60" y="66" text-anchor="middle" font-size="18"><?php echo esc_html( $cresume_year ); ?></text></svg></span>
							<?php else : ?>
								<span class="cvy-stamp cvy-stamp-rect" style="<?php echo esc_attr( $cresume_style ); ?>"><small><?php esc_html_e( 'Meetup', 'contributor-resume' ); ?></small><strong><?php echo esc_html( $view->meetup_group( $cresume_event['event'] ) ); ?></strong><small><?php echo esc_html( ( $cresume_event['ts'] ? wp_date( _x( 'M j', 'year in review: meetup stamp date', 'contributor-resume' ), $cresume_event['ts'] ) . ' · ' : '' ) . $view->role( $cresume_event ) ); ?></small></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>

				<?php elseif ( 'teams' === $cresume_page ) : ?>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'Teams', 'contributor-resume' ); ?></span><span><?php esc_html_e( 'Share of your contributions', 'contributor-resume' ); ?></span></div>
					<h3 data-item="teams"><?php esc_html_e( 'Where you contributed', 'contributor-resume' ); ?></h3>
					<div class="cvy-seals" data-item="teams">
						<?php
						$cresume_rot = array( -8, 10, -14, 12, -6, 8 );
						foreach ( $cresume_p['teams'] as $cresume_i => $cresume_team ) :
							$cresume_s = (int) max( 74, min( 150, 70 + $cresume_team['pct'] * 1.5 ) );
							?>
							<span class="cvy-stamp cvy-seal" style="--c:<?php echo esc_attr( $view->ink( $cresume_i ) ); ?>;--s:<?php echo esc_attr( $cresume_s ); ?>px;--r:<?php echo esc_attr( $cresume_rot[ $cresume_i % 6 ] ); ?>deg;--i:<?php echo esc_attr( $cresume_i ); ?>"><span><b><?php echo esc_html( $view->pct( $cresume_team['pct'] ) ); ?></b><?php echo esc_html( $cresume_team['team'] ); ?></span></span>
						<?php endforeach; ?>
					</div>

				<?php elseif ( 'notes' === $cresume_page ) : ?>
					<span class="cvy-pp-wm" aria-hidden="true"><?php echo esc_html( $view->short_year() ); ?></span>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'Observations', 'contributor-resume' ); ?></span><span><?php echo esc_html( $cresume_year ); ?></span></div>

				<?php elseif ( 'luggage' === $cresume_page ) : ?>
					<div class="cvy-pp-hdr"><span><?php esc_html_e( 'Luggage', 'contributor-resume' ); ?></span><span><?php echo esc_html( $cresume_year ); ?></span></div>
					<?php
					// A whole year of plugins and themes does not fit on a page: the
					// first ones as tags (fewer when the downloads or the other list
					// share the page), and how many more.
					$cresume_lists = array();
					if ( $view->has( 'plugins' ) ) {
						$cresume_n                = count( $cresume_p['plugins'] );
						$cresume_lists['plugins'] = array(
							'items' => $cresume_p['plugins'],
							/* translators: %s: number of plugins */
							'title' => sprintf( _n( '%s new plugin', '%s new plugins', $cresume_n, 'contributor-resume' ), $view->num( $cresume_n ) ),
						);
					}
					if ( $view->has( 'themes' ) ) {
						$cresume_n               = count( $cresume_p['themes'] );
						$cresume_lists['themes'] = array(
							'items' => $cresume_p['themes'],
							/* translators: %s: number of themes */
							'title' => sprintf( _n( '%s new theme', '%s new themes', $cresume_n, 'contributor-resume' ), $view->num( $cresume_n ) ),
						);
					}
					$cresume_room = Cresume_Year_View::luggage_room(
						isset( $cresume_lists['plugins'] ) ? count( $cresume_lists['plugins']['items'] ) : 0,
						isset( $cresume_lists['themes'] ) ? count( $cresume_lists['themes']['items'] ) : 0,
						$view->has( 'downloads' ) ? 8 : 12
					);
					foreach ( $cresume_lists as $cresume_kind => $cresume_list ) :
						$cresume_total = count( $cresume_list['items'] );
						$cresume_max   = 'plugins' === $cresume_kind ? $cresume_room[0] : $cresume_room[1];
						$cresume_shown = $cresume_total > $cresume_max ? array_slice( $cresume_list['items'], 0, max( 1, $cresume_max - 1 ) ) : $cresume_list['items'];
						?>
						<h3 data-item="<?php echo esc_attr( $cresume_kind ); ?>"><?php echo esc_html( $cresume_list['title'] ); ?></h3>
						<div class="cvy-tags" data-item="<?php echo esc_attr( $cresume_kind ); ?>">
							<?php foreach ( $cresume_shown as $cresume_i => $cresume_item ) : ?>
								<a class="cvy-tag" style="--r:<?php echo esc_attr( array( -3, 2, -1, 3, -2 )[ $cresume_i % 5 ] ); ?>deg" href="<?php echo esc_url( $cresume_item['url'] ); ?>" title="<?php echo esc_attr( $cresume_item['name'] ); ?>"><?php echo esc_html( $cresume_item['name'] ); ?></a>
							<?php endforeach; ?>
							<?php if ( $cresume_total > count( $cresume_shown ) ) : ?>
								<span class="cvy-tag cvy-tag-more"><?php echo esc_html( sprintf( /* translators: %s: number of other plugins or themes */ _n( 'and %s more', 'and %s more', $cresume_total - count( $cresume_shown ), 'contributor-resume' ), $view->num( $cresume_total - count( $cresume_shown ) ) ) ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<?php
					if ( $view->has( 'downloads' ) ) :
						$cresume_bars = $view->bars();
						$cresume_d    = $cresume_p['downloads'];
						?>
						<div class="cvy-pp-rows" data-item="downloads">
							<div><span><?php esc_html_e( 'Downloads of your plugins and themes in the year', 'contributor-resume' ); ?></span><b data-cvy-count="<?php echo esc_attr( $cresume_d['total'] ); ?>"><?php echo esc_html( $view->num( $cresume_d['total'] ) ); ?></b></div>
						</div>
						<div class="cvy-minibars" data-item="downloads" aria-hidden="true">
							<?php foreach ( $cresume_bars['heights'] as $cresume_m => $cresume_h ) : ?>
								<i<?php echo $cresume_m === $cresume_bars['partial'] ? ' class="cvy-partial"' : ''; ?> style="height:<?php echo esc_attr( $cresume_h ); ?>%"></i>
							<?php endforeach; ?>
						</div>
						<?php if ( $cresume_d['installs'] > 0 || $cresume_d['ratings'] > 0 ) : ?>
							<div class="cvy-pp-rows cvy-pp-rows-small" data-item="downloads">
								<?php if ( $cresume_d['installs'] > 0 ) : ?>
									<div><span><?php esc_html_e( 'Active installs of your plugins and themes today', 'contributor-resume' ); ?></span><b><?php echo esc_html( $view->num( $cresume_d['installs'] ) ); ?></b></div>
								<?php endif; ?>
								<?php if ( $cresume_d['ratings'] > 0 ) : ?>
									<div><span><?php echo esc_html( sprintf( /* translators: %s: number of ratings */ _n( 'Average rating, %s rating', 'Average rating, %s ratings', $cresume_d['ratings'], 'contributor-resume' ), $view->num( $cresume_d['ratings'] ) ) ); ?></span><b><?php echo esc_html( $view->num( $cresume_d['rating'], 2 ) . ' ★' ); ?></b></div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					<?php endif; ?>
					<div class="cvy-credit"><?php esc_html_e( 'Data from WordPress.org. Made with Contributor Résumé.', 'contributor-resume' ); ?></div>
				<?php endif; ?>

				<span class="cvy-pp-folio"><?php echo esc_html( $cresume_folio ); ?></span>
				<?php if ( 'r' === $cresume_lr && ! $cresume_last ) : ?>
					<button class="cvy-dogear" type="button" data-go="next" aria-label="<?php esc_attr_e( 'Turn the page', 'contributor-resume' ); ?>"></button>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endforeach; ?>

	</div>
	<div class="cvy-pp-nav">
		<button type="button" data-go="prev" disabled><?php esc_html_e( 'Previous page', 'contributor-resume' ); ?></button>
		<span class="cvy-pp-count" aria-live="polite" data-cover="<?php esc_attr_e( 'Cover', 'contributor-resume' ); ?>" data-pages="<?php /* translators: 1: first page, 2: second page, 3: total pages */ esc_attr_e( 'Pages %1$s and %2$s of %3$s', 'contributor-resume' ); ?>" data-total="<?php echo esc_attr( count( $cresume_pages ) ); ?>"><?php esc_html_e( 'Cover', 'contributor-resume' ); ?></span>
		<button type="button" data-go="next"><?php esc_html_e( 'Next page', 'contributor-resume' ); ?></button>
	</div>
	<p class="cvy-pp-hint"><?php esc_html_e( 'Turn the pages with the buttons, the arrow keys or the folded corner of each page.', 'contributor-resume' ); ?></p>
</section>
