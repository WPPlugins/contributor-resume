<?php
/**
 * Section: bio.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['bio','interests'].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['bio'] ) && empty( $data['interests'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-bio">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Bio', 'contributor-resume' ); ?></h3>

	<?php if ( ! empty( $data['bio'] ) ) : ?>
		<div class="cvr-bio__text">
			<?php foreach ( explode( "\n", $data['bio'] ) as $cresume_line ) : ?>
				<p><?php echo esc_html( $cresume_line ); ?></p>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $data['interests'] ) ) : ?>
		<p class="cvr-bio__interests">
			<strong><?php esc_html_e( 'Interests:', 'contributor-resume' ); ?></strong>
			<?php echo esc_html( $data['interests'] ); ?>
		</p>
	<?php endif; ?>
</section>
