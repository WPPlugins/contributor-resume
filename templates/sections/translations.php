<?php
/**
 * Section: translations.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['locales','projects','roles'=>[['code','name','badges']],'chips'=>[]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['roles'] ) && empty( $data['locales'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-translations">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Translations', 'contributor-resume' ); ?></h3>

	<div class="cvr-translations__stats">
		<?php if ( $data['locales'] > 0 ) : ?>
			<span class="cvr-translations__stat">
				<b data-cvr-count="<?php echo esc_attr( $data['locales'] ); ?>"><?php echo esc_html( number_format_i18n( $data['locales'] ) ); ?></b>
				<?php esc_html_e( 'locales', 'contributor-resume' ); ?>
			</span>
		<?php endif; ?>
		<?php if ( $data['projects'] > 0 ) : ?>
			<span class="cvr-translations__stat">
				<b data-cvr-count="<?php echo esc_attr( $data['projects'] ); ?>"><?php echo esc_html( number_format_i18n( $data['projects'] ) ); ?></b>
				<?php esc_html_e( 'projects', 'contributor-resume' ); ?>
			</span>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $data['roles'] ) ) : ?>
		<ul class="cvr-translations__roles">
			<?php foreach ( array_slice( $data['roles'], 0, 8 ) as $cresume_role ) : ?>
				<li class="cvr-translations__role">
					<span class="cvr-translations__locale"><?php echo esc_html( $cresume_role['name'] ); ?></span>
					<?php if ( ! empty( $cresume_role['badges'] ) ) : ?>
						<span class="cvr-translations__badge"><?php echo esc_html( implode( ', ', $cresume_role['badges'] ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
