<?php
/**
 * Section: core credits.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['count','items'=>[['branch','group']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}
?>
<section class="cvr-section cvr-credits">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Core credits', 'contributor-resume' ); ?>
		<span class="cvr-section__count"><?php echo esc_html( number_format_i18n( $data['count'] ) ); ?></span>
	</h3>

	<ul class="cvr-credits__chips">
		<?php foreach ( $data['items'] as $cresume_credit ) : ?>
			<li class="cvr-credits__chip" title="<?php echo esc_attr( $cresume_credit['group'] ); ?>">
				<?php echo esc_html( $cresume_credit['branch'] ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
