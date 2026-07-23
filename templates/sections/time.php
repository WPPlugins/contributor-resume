<?php
/**
 * Section: time commitment.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['hours','sponsors'=>[['label','hours']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['hours'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-time">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Time commitment', 'contributor-resume' ); ?>
		<a class="cvr-time__pledge" href="https://wordpress.org/five-for-the-future/" target="_blank" rel="nofollow noopener noreferrer">
			<svg class="cvr-time__pledge-mark" aria-hidden="true" viewBox="0 0 20 20" width="12" height="12"><path d="M10 1.6l2.6 5.2 5.8.8-4.2 4.1 1 5.7-5.2-2.7-5.2 2.7 1-5.7-4.2-4.1 5.8-.8z" fill="currentColor"/></svg>
			<?php esc_html_e( 'Five for the Future', 'contributor-resume' ); ?>
		</a>
	</h3>

	<p class="cvr-time__headline">
		<b data-cvr-count="<?php echo esc_attr( $data['hours'] ); ?>"><?php echo esc_html( $data['hours'] ); ?></b>
		<?php esc_html_e( 'hours per week contributing to WordPress', 'contributor-resume' ); ?>
	</p>

	<?php if ( ! empty( $data['sponsors'] ) ) : ?>
		<ul class="cvr-time__sponsors">
			<?php foreach ( $data['sponsors'] as $cresume_sponsor ) : ?>
				<li>
					<?php if ( ! empty( $cresume_sponsor['url'] ) ) : ?>
						<a class="cvr-time__sponsor-label cvr-time__sponsor-label--linked" href="<?php echo esc_url( $cresume_sponsor['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer"><?php echo esc_html( $cresume_sponsor['label'] ); ?></a>
					<?php else : ?>
						<span class="cvr-time__sponsor-label"><?php echo esc_html( $cresume_sponsor['label'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $cresume_sponsor['hours'] ) ) : ?>
						<span class="cvr-time__sponsor-hours"><?php echo esc_html( $cresume_sponsor['hours'] ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
