<?php
/**
 * Section: GitHub.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['login','name','bio','avatar','url','followers','repos','top_repos'].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['login'] ) ) {
	return;
}

$cresume_opts        = isset( $config['section_opts']['github'] ) ? $config['section_opts']['github'] : array();
$cresume_show_bio    = ! isset( $cresume_opts['show_bio'] ) || $cresume_opts['show_bio'];
$cresume_show_stats  = ! isset( $cresume_opts['show_stats'] ) || $cresume_opts['show_stats'];
$cresume_show_repos  = ! isset( $cresume_opts['show_repos'] ) || $cresume_opts['show_repos'];
$cresume_repos_count = isset( $cresume_opts['repos_count'] ) ? absint( $cresume_opts['repos_count'] ) : 6;
$cresume_repos       = ( $cresume_show_repos && $cresume_repos_count > 0 && ! empty( $data['top_repos'] ) )
	? array_slice( $data['top_repos'], 0, $cresume_repos_count )
	: array();
?>
<section class="cvr-section cvr-github">
	<h3 class="cvr-section__title"><?php esc_html_e( 'GitHub', 'contributor-resume' ); ?></h3>

	<div class="cvr-github__head">
		<?php if ( ! empty( $data['avatar'] ) ) : ?>
			<img class="cvr-github__avatar" src="<?php echo esc_url( $data['avatar'] ); ?>" alt="" loading="lazy" width="56" height="56" />
		<?php endif; ?>
		<div class="cvr-github__identity">
			<a class="cvr-github__name" href="<?php echo esc_url( $data['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
				<?php echo esc_html( $data['name'] ? $data['name'] : $data['login'] ); ?>
			</a>
			<?php if ( $cresume_show_bio && ! empty( $data['bio'] ) ) : ?>
				<p class="cvr-github__bio"><?php echo esc_html( $data['bio'] ); ?></p>
			<?php endif; ?>
			<?php if ( $cresume_show_stats ) : ?>
				<p class="cvr-github__meta">
					<span><?php echo esc_html( number_format_i18n( $data['followers'] ) ); ?> <?php esc_html_e( 'followers', 'contributor-resume' ); ?></span>
					<span><?php echo esc_html( number_format_i18n( $data['repos'] ) ); ?> <?php esc_html_e( 'repos', 'contributor-resume' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( ! empty( $cresume_repos ) ) : ?>
		<ul class="cvr-github__repos">
			<?php foreach ( $cresume_repos as $cresume_repo ) : ?>
				<li class="cvr-github__repo">
					<a href="<?php echo esc_url( $cresume_repo['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
						<span class="cvr-github__repo-name"><?php echo esc_html( $cresume_repo['name'] ); ?></span>
						<?php if ( $cresume_repo['stars'] > 0 ) : ?>
							<span class="cvr-github__repo-stars">★ <?php echo esc_html( number_format_i18n( $cresume_repo['stars'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $cresume_repo['lang'] ) ) : ?>
							<span class="cvr-github__repo-lang"><?php echo esc_html( $cresume_repo['lang'] ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
