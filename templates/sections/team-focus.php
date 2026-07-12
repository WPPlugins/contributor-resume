<?php
/**
 * Section: team focus (specialization bars).
 *
 * @package Contributor_Resume
 *
 * @var array $data   Team focus data: ['teams' => [ ['team','pct','pct_label','segment'], … ]].
 * @var array $config Display config.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['teams'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-teams">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Team focus', 'contributor-resume' ); ?></h3>

	<ul class="cvr-teams__list">
		<?php foreach ( $data['teams'] as $cresume_team ) : ?>
			<li class="cvr-teams__row">
				<span class="cvr-teams__name"><?php echo esc_html( $cresume_team['team'] ); ?></span>
				<span class="cvr-teams__bar" aria-hidden="true">
					<span class="cvr-teams__fill cvr-seg-<?php echo esc_attr( $cresume_team['segment'] ); ?>"
						style="width:<?php echo esc_attr( min( 100, max( 1, $cresume_team['pct'] ) ) ); ?>%"></span>
				</span>
				<span class="cvr-teams__pct"><?php echo esc_html( $cresume_team['pct_label'] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
