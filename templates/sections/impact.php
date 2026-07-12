<?php
/**
 * Section: recent impact (contribution counters).
 *
 * @package Contributor_Resume
 *
 * @var array $data   Impact data: ['periods' => [ ['label','total','high','medium','score'], … ]].
 * @var array $config Display config.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['periods'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-impact">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Recent impact', 'contributor-resume' ); ?></h3>

	<div class="cvr-impact__tiles">
		<?php foreach ( $data['periods'] as $cresume_period ) : ?>
			<div class="cvr-impact__tile">
				<span class="cvr-impact__window"><?php echo esc_html( $cresume_period['label'] ); ?></span>
				<span class="cvr-impact__number" data-cvr-count="<?php echo esc_attr( $cresume_period['total'] ); ?>">
					<?php echo esc_html( number_format_i18n( $cresume_period['total'] ) ); ?>
				</span>
				<span class="cvr-impact__unit"><?php esc_html_e( 'contributions', 'contributor-resume' ); ?></span>

				<?php if ( isset( $cresume_period['score'] ) && empty( $config['compact'] ) ) : ?>
					<span class="cvr-impact__score">
						<?php
						printf(
							/* translators: %s: weighted impact score */
							esc_html__( 'score %s', 'contributor-resume' ),
							esc_html( number_format_i18n( $cresume_period['score'] ) )
						);
						?>
					</span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</section>
