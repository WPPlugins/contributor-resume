<?php
/**
 * Section: support forums.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['topics','replies','url'].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="cvr-section cvr-forums">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Support forums', 'contributor-resume' ); ?></h3>

	<div class="cvr-forums__cards">
		<div class="cvr-forums__card">
			<span class="cvr-forums__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
			</span>
			<b class="cvr-forums__num" data-cvr-count="<?php echo esc_attr( $data['topics'] ); ?>"><?php echo esc_html( number_format_i18n( $data['topics'] ) ); ?></b>
			<span class="cvr-forums__label"><?php esc_html_e( 'topics started', 'contributor-resume' ); ?></span>
		</div>
		<div class="cvr-forums__card">
			<span class="cvr-forums__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/></svg>
			</span>
			<b class="cvr-forums__num" data-cvr-count="<?php echo esc_attr( $data['replies'] ); ?>"><?php echo esc_html( number_format_i18n( $data['replies'] ) ); ?></b>
			<span class="cvr-forums__label"><?php esc_html_e( 'replies created', 'contributor-resume' ); ?></span>
		</div>
	</div>

	<?php if ( ! empty( $data['url'] ) ) : ?>
		<a class="cvr-forums__link" href="<?php echo esc_url( $data['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
			<?php esc_html_e( 'View forum profile', 'contributor-resume' ); ?> &rarr;
		</a>
	<?php endif; ?>
</section>
