<?php
/**
 * Section: plugins grid.
 *
 * @package Contributor_Resume
 *
 * @var array $data   Plugins data: ['total' => int, 'items' => [ ['slug','name','icon','installs','rating','excerpt','url'], … ]].
 * @var array $config Display config.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}

$cresume_count = isset( $config['section_opts']['plugins']['count'] ) ? absint( $config['section_opts']['plugins']['count'] ) : 8;
$cresume_items = $cresume_count > 0 ? array_slice( $data['items'], 0, $cresume_count ) : $data['items'];
?>
<section class="cvr-section cvr-plugins">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Plugins', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( $data['total'], 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-plugins' ); ?>
	</h3>

	<div class="cvr-grid">
		<?php foreach ( $cresume_items as $cresume_plugin ) : ?>
			<article class="cvr-card">
				<div class="cvr-card__head">
					<?php if ( ! empty( $cresume_plugin['icon'] ) ) : ?>
						<img class="cvr-card__icon" src="<?php echo esc_url( $cresume_plugin['icon'] ); ?>" alt="" loading="lazy" width="48" height="48" />
					<?php endif; ?>
					<h4 class="cvr-card__title">
						<a href="<?php echo esc_url( $cresume_plugin['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
							<?php echo esc_html( $cresume_plugin['name'] ); ?>
						</a>
					</h4>
				</div>

				<?php if ( ! empty( $cresume_plugin['excerpt'] ) ) : ?>
					<p class="cvr-card__excerpt"><?php echo esc_html( $cresume_plugin['excerpt'] ); ?></p>
				<?php endif; ?>

				<p class="cvr-card__meta">
					<?php if ( $cresume_plugin['installs'] > 0 ) : ?>
						<span class="cvr-card__installs">
							<?php
							printf(
								/* translators: %s: number of active installations */
								esc_html__( '%s+ active installs', 'contributor-resume' ),
								esc_html( number_format_i18n( $cresume_plugin['installs'] ) )
							);
							?>
						</span>
					<?php endif; ?>
					<?php if ( $cresume_plugin['rating'] > 0 ) : ?>
						<span class="cvr-card__rating" aria-label="<?php echo esc_attr( $cresume_plugin['rating'] ); ?>/5">
							★ <?php echo esc_html( $cresume_plugin['rating'] ); ?>
						</span>
					<?php endif; ?>
				</p>
			</article>
		<?php endforeach; ?>
	</div>
</section>
