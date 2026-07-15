<?php
/**
 * Section: community membership (teams, languages).
 *
 * @package Contributor_Resume
 *
 * @var array $data ['teams'=>[], 'languages'=>[]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['teams'] ) && empty( $data['languages'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-community">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Community', 'contributor-resume' ); ?></h3>

	<?php if ( ! empty( $data['teams'] ) ) : ?>
		<div class="cvr-community__row">
			<span class="cvr-community__label"><?php esc_html_e( 'Teams', 'contributor-resume' ); ?></span>
			<ul class="cvr-community__chips">
				<?php foreach ( $data['teams'] as $cresume_team ) : ?>
					<li class="cvr-community__chip cvr-community__chip--team"><?php echo esc_html( $cresume_team ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $data['languages'] ) ) : ?>
		<div class="cvr-community__row">
			<span class="cvr-community__label"><?php esc_html_e( 'Languages', 'contributor-resume' ); ?></span>
			<ul class="cvr-community__chips">
				<?php foreach ( $data['languages'] as $cresume_language ) : ?>
					<li class="cvr-community__chip"><?php echo esc_html( $cresume_language ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
</section>
