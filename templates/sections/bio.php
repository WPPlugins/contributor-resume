<?php
/**
 * Section: bio (+ interests, WordPress origin story).
 *
 * @package Contributor_Resume
 *
 * @var array $data ['bio','interests','origin'].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['bio'] ) && empty( $data['interests'] ) && empty( $data['origin'] ) ) {
	return;
}

// Long bios collapse behind a "Read more" toggle. Progressive enhancement:
// the script adds the collapsed state, so without JS the full bio shows.
$cresume_origin = isset( $data['origin'] ) ? $data['origin'] : '';
$cresume_long   = strlen( $data['bio'] . $cresume_origin ) > 400;

if ( $cresume_long ) {
	Cresume_Assets::enqueue_readmore();
}
?>
<section class="cvr-section cvr-bio">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Bio', 'contributor-resume' ); ?></h3>

	<div class="cvr-bio__body" <?php if ( $cresume_long ) : ?>data-cvr-readmore="1" data-cvr-more="<?php esc_attr_e( 'Read more', 'contributor-resume' ); ?>" data-cvr-less="<?php esc_attr_e( 'Show less', 'contributor-resume' ); ?>"<?php endif; ?>>
		<?php if ( ! empty( $data['bio'] ) ) : ?>
			<div class="cvr-bio__text">
				<?php foreach ( explode( "\n", $data['bio'] ) as $cresume_line ) : ?>
					<p><?php echo esc_html( $cresume_line ); ?></p>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $cresume_origin ) ) : ?>
			<h4 class="cvr-bio__subtitle"><?php esc_html_e( 'WordPress origin story', 'contributor-resume' ); ?></h4>
			<div class="cvr-bio__text">
				<?php foreach ( explode( "\n", $cresume_origin ) as $cresume_line ) : ?>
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
	</div>
</section>
