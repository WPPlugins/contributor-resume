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
				<a class="cvr-translations__all" href="<?php echo esc_url( 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-translations' ); ?>" target="_blank" rel="nofollow noopener noreferrer">
					<?php esc_html_e( 'locales', 'contributor-resume' ); ?><svg class="cvr-ext" aria-hidden="true" viewBox="0 0 12 12" width="10" height="10"><path d="M3 9L9 3M5 3h4v4" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</a>
			</span>
		<?php endif; ?>
		<?php if ( $data['projects'] > 0 ) : ?>
			<span class="cvr-translations__stat">
				<b data-cvr-count="<?php echo esc_attr( $data['projects'] ); ?>"><?php echo esc_html( number_format_i18n( $data['projects'] ) ); ?></b>
				<?php esc_html_e( 'projects', 'contributor-resume' ); ?>
			</span>
		<?php endif; ?>
	</div>

	<?php
	$cresume_locale_count = isset( $config['section_opts']['translations']['count'] ) ? absint( $config['section_opts']['translations']['count'] ) : 10;
	?>
	<?php if ( ! empty( $data['roles'] ) ) : ?>
		<?php
		$cresume_locale_total = count( $data['roles'] );
		$cresume_locale_shown = min( $cresume_locale_total, max( 1, $cresume_locale_count ) );
		?>
		<ul class="cvr-translations__roles">
			<?php foreach ( array_slice( $data['roles'], 0, max( 1, $cresume_locale_count ) ) as $cresume_role ) : ?>
				<li class="cvr-translations__role">
					<span class="cvr-translations__locale"><?php echo esc_html( $cresume_role['name'] ); ?></span>
					<?php if ( ! empty( $cresume_role['badges'] ) ) : ?>
						<span class="cvr-translations__badge"><?php echo esc_html( implode( ', ', $cresume_role['badges'] ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $cresume_locale_shown < $cresume_locale_total ) : ?>
			<p class="cvr-translations__shown">
				<?php
				printf(
					/* translators: 1: number of locales listed, 2: total number of locales. */
					esc_html__( 'Showing %1$s of %2$s locales.', 'contributor-resume' ),
					esc_html( number_format_i18n( $cresume_locale_shown ) ),
					esc_html( number_format_i18n( $cresume_locale_total ) )
				);
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</section>
