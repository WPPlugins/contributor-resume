<?php
/**
 * Section: hero (avatar, name, job, meta, badges).
 *
 * @package Contributor_Resume
 *
 * @var array $data   Hero data.
 * @var array $config Display config.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="cvr-section cvr-hero">
	<?php if ( ! empty( $data['avatar'] ) ) : ?>
		<div class="cvr-hero__avatar">
			<img src="<?php echo esc_url( $data['avatar'] ); ?>" alt="<?php echo esc_attr( $data['name'] ); ?>" loading="lazy" width="112" height="112" />
		</div>
	<?php endif; ?>

	<div class="cvr-hero__identity">
		<h2 class="cvr-hero__name"><?php echo esc_html( $data['name'] ); ?></h2>

		<?php if ( ! empty( $data['job'] ) ) : ?>
			<p class="cvr-hero__job"><?php echo esc_html( $data['job'] ); ?></p>
		<?php endif; ?>

		<p class="cvr-hero__meta">
			<?php if ( ! empty( $data['handle'] ) ) : ?>
				<a class="cvr-hero__handle"
					href="<?php echo esc_url( 'https://profiles.wordpress.org/' . rawurlencode( ltrim( $data['handle'], '@' ) ) . '/' ); ?>"
					target="_blank" rel="nofollow noopener noreferrer">
					<?php echo esc_html( $data['handle'] ); ?>
				</a>
			<?php endif; ?>
			<?php if ( ! empty( $data['location'] ) ) : ?>
				<span class="cvr-hero__loc"><?php echo esc_html( $data['location'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $data['joined'] ) ) : ?>
				<span class="cvr-hero__joined"><?php echo esc_html( $data['joined'] ); ?></span>
			<?php endif; ?>
		</p>

		<?php if ( ! empty( $data['links'] ) ) : ?>
			<p class="cvr-hero__links">
				<?php foreach ( $data['links'] as $cresume_link ) : ?>
					<a href="<?php echo esc_url( $cresume_link['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
						<?php echo esc_html( $cresume_link['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $data['badges'] ) ) : ?>
		<ul class="cvr-hero__badges">
			<?php foreach ( $data['badges'] as $cresume_badge ) : ?>
				<li class="cvr-badge cvr-badge--<?php echo esc_attr( $cresume_badge['type'] ); ?>"
					<?php echo $cresume_badge['title'] ? 'title="' . esc_attr( $cresume_badge['title'] ) . '"' : ''; ?>>
					<span class="cvr-badge__label"><?php echo esc_html( $cresume_badge['label'] ); ?></span>
					<?php if ( ! empty( $cresume_badge['year'] ) ) : ?>
						<span class="cvr-badge__year"><?php echo esc_html( $cresume_badge['year'] ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</header>
