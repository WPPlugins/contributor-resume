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
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Translations', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( $data['locales'], 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-translations' ); ?>
	</h3>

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
						<span class="cvr-translations__badges">
							<?php
							foreach ( $cresume_role['badges'] as $cresume_badge ) :
								// Coordination roles (GTE/PTE/Locale Manager) get a highlighted
								// chip; plain contributor badges stay muted.
								$cresume_is_lead = (bool) preg_match( '/editor|manager|coordinator|maintainer|lead|\bGTE\b|\bPTE\b/i', $cresume_badge );
								?>
								<span class="cvr-translations__role-badge<?php echo $cresume_is_lead ? ' cvr-translations__role-badge--lead' : ''; ?>"><?php echo esc_html( $cresume_badge ); ?></span>
							<?php endforeach; ?>
						</span>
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
