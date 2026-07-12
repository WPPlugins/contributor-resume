<?php
/**
 * Section: WordPress releases.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['count','versions'=>[['version','role']],'roles'=>[]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['versions'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-releases">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'WordPress releases', 'contributor-resume' ); ?>
		<span class="cvr-section__count"><?php echo esc_html( number_format_i18n( $data['count'] ) ); ?></span>
	</h3>

	<?php if ( ! empty( $data['roles'] ) ) : ?>
		<p class="cvr-releases__roles"><?php echo esc_html( implode( ' · ', $data['roles'] ) ); ?></p>
	<?php endif; ?>

	<ul class="cvr-releases__chips">
		<?php foreach ( $data['versions'] as $cresume_release ) : ?>
			<li class="cvr-releases__chip cvr-role-<?php echo esc_attr( $cresume_release['role'] ); ?>">
				<?php echo esc_html( $cresume_release['version'] ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
