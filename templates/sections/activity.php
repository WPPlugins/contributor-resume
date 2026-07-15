<?php
/**
 * Section: recent activity timeline.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['items'=>[['type','when','title','link']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}

/**
 * Label for an activity type (falls back to the raw type).
 */
$cresume_type_label = function ( $type ) {
	$labels = array(
		'forums'    => __( 'Forums', 'contributor-resume' ),
		'plugins'   => __( 'Plugins', 'contributor-resume' ),
		'themes'    => __( 'Themes', 'contributor-resume' ),
		'core'      => __( 'Core', 'contributor-resume' ),
		'polyglots' => __( 'Translations', 'contributor-resume' ),
		'meta'      => __( 'Meta', 'contributor-resume' ),
		'photos'    => __( 'Photos', 'contributor-resume' ),
	);
	return isset( $labels[ $type ] ) ? $labels[ $type ] : ucfirst( str_replace( '_', ' ', $type ) );
};
?>
<section class="cvr-section cvr-activity">
	<h3 class="cvr-section__title"><?php esc_html_e( 'Recent activity', 'contributor-resume' ); ?></h3>

	<?php
	$cresume_activity_count = isset( $config['section_opts']['activity']['count'] ) ? absint( $config['section_opts']['activity']['count'] ) : 8;
	?>
	<ol class="cvr-activity__timeline">
		<?php foreach ( array_slice( $data['items'], 0, max( 1, $cresume_activity_count ) ) as $cresume_item ) : ?>
			<li class="cvr-activity__item cvr-activity--<?php echo esc_attr( $cresume_item['type'] ); ?>">
				<span class="cvr-activity__dot" aria-hidden="true"></span>
				<div class="cvr-activity__body">
					<div class="cvr-activity__head">
						<?php if ( ! empty( $cresume_item['type'] ) ) : ?>
							<span class="cvr-activity__tag"><?php echo esc_html( $cresume_type_label( $cresume_item['type'] ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $cresume_item['when'] ) ) : ?>
							<span class="cvr-activity__when"><?php echo esc_html( $cresume_item['when'] ); ?></span>
						<?php endif; ?>
					</div>
					<p class="cvr-activity__title">
						<?php if ( ! empty( $cresume_item['link'] ) ) : ?>
							<a href="<?php echo esc_url( $cresume_item['link'] ); ?>" target="_blank" rel="nofollow noopener noreferrer"><?php echo esc_html( $cresume_item['title'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $cresume_item['title'] ); ?>
						<?php endif; ?>
					</p>
				</div>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
