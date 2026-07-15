<?php
/**
 * Section: photo gallery with a native <dialog> lightbox.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['total','items'=>[['thumb','full','link','title']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}

Cresume_Assets::enqueue_lightbox();

$cresume_count = isset( $config['section_opts']['photos']['count'] ) ? absint( $config['section_opts']['photos']['count'] ) : 9;
$cresume_items = $cresume_count > 0 ? array_slice( $data['items'], 0, $cresume_count ) : $data['items'];
?>
<section class="cvr-section cvr-photos">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Photos', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( $data['total'], 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-photos' ); ?>
	</h3>

	<div class="cvr-photos__grid" data-cvr-lightbox>
		<?php foreach ( $cresume_items as $cresume_photo ) : ?>
			<button type="button" class="cvr-photos__item"
				data-cvr-full="<?php echo esc_url( $cresume_photo['full'] ); ?>"
				data-cvr-title="<?php echo esc_attr( $cresume_photo['title'] ); ?>"
				data-cvr-link="<?php echo esc_url( $cresume_photo['link'] ); ?>">
				<img src="<?php echo esc_url( $cresume_photo['thumb'] ); ?>" alt="<?php echo esc_attr( $cresume_photo['title'] ); ?>" loading="lazy" />
			</button>
		<?php endforeach; ?>
	</div>
</section>
