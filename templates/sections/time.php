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
	<h3 class="cvr-section__title"><?php esc_html_e( 'Time commitment', 'contributor-resume' ); ?></h3>

	<p class="cvr-time__headline">
		<b data-cvr-count="<?php echo esc_attr( $data['hours'] ); ?>"><?php echo esc_html( $data['hours'] ); ?></b>
		<?php esc_html_e( 'hours per week contributing to WordPress', 'contributor-resume' ); ?>
	</p>

	<?php if ( ! empty( $data['sponsors'] ) ) : ?>
		<ul class="cvr-time__sponsors">
			<?php foreach ( $data['sponsors'] as $cresume_sponsor ) : ?>
				<li>
					<span class="cvr-time__sponsor-label"><?php echo esc_html( $cresume_sponsor['label'] ); ?></span>
					<?php if ( ! empty( $cresume_sponsor['hours'] ) ) : ?>
						<span class="cvr-time__sponsor-hours"><?php echo esc_html( $cresume_sponsor['hours'] ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
