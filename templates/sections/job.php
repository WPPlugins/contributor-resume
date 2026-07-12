<?php
/**
 * Section: work (current job + history).
 *
 * @package Contributor_Resume
 *
 * @var array $data ['current'=>['role','company','dates'],'history'=>[…]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['current'] ) ) {
	return;
}

$cresume_all = array_merge( array( $data['current'] ), isset( $data['history'] ) ? $data['history'] : array() );
?>
<section class="cvr-section cvr-job">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Work', 'contributor-resume' ); ?></h3>

	<ul class="cvr-job__list">
		<?php foreach ( $cresume_all as $cresume_job ) : ?>
			<li class="cvr-job__entry">
				<span class="cvr-job__role"><?php echo esc_html( $cresume_job['role'] ); ?></span>
				<?php if ( ! empty( $cresume_job['company'] ) ) : ?>
					<span class="cvr-job__company"><?php echo esc_html( $cresume_job['company'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $cresume_job['dates'] ) ) : ?>
					<span class="cvr-job__dates"><?php echo esc_html( $cresume_job['dates'] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
