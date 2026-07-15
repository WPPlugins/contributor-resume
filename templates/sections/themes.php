<?php
/**
 * Section: themes grid.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['total','items'=>[['slug','name','screenshot','rating','ratings','url']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}

$cresume_count = isset( $config['section_opts']['themes']['count'] ) ? absint( $config['section_opts']['themes']['count'] ) : 8;
$cresume_items = $cresume_count > 0 ? array_slice( $data['items'], 0, $cresume_count ) : $data['items'];
?>
<section class="cvr-section cvr-themes">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Themes', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( $data['total'], 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-themes' ); ?>
	</h3>

	<div class="cvr-grid cvr-grid--media">
		<?php foreach ( $cresume_items as $cresume_theme ) : ?>
			<article class="cvr-card cvr-card--media">
				<?php if ( ! empty( $cresume_theme['screenshot'] ) ) : ?>
					<a class="cvr-card__shot" href="<?php echo esc_url( $cresume_theme['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
						<img src="<?php echo esc_url( $cresume_theme['screenshot'] ); ?>" alt="<?php echo esc_attr( $cresume_theme['name'] ); ?>" loading="lazy" />
					</a>
				<?php endif; ?>
				<div class="cvr-card__body">
					<h4 class="cvr-card__title">
						<a href="<?php echo esc_url( $cresume_theme['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
							<?php echo esc_html( $cresume_theme['name'] ); ?>
						</a>
					</h4>
					<?php if ( $cresume_theme['rating'] > 0 ) : ?>
						<p class="cvr-card__meta">
							<span class="cvr-card__rating">★ <?php echo esc_html( $cresume_theme['rating'] ); ?></span>
						</p>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
</section>
