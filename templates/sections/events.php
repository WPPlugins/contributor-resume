<?php
/**
 * Section: community events with per-event role.
 *
 * @package Contributor_Resume
 *
 * @var array $data ['count','items'=>[['role','event','url','ts']]].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['items'] ) ) {
	return;
}

$cresume_role_labels = array(
	'speaker'     => __( 'Speaker', 'contributor-resume' ),
	'organizer'   => __( 'Organizer', 'contributor-resume' ),
	'volunteer'   => __( 'Volunteer', 'contributor-resume' ),
	'attendee'    => __( 'Attendee', 'contributor-resume' ),
	'sponsor'     => __( 'Sponsor', 'contributor-resume' ),
	'participant' => __( 'Participant', 'contributor-resume' ),
);
?>
<section class="cvr-section cvr-events">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Events', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( $data['count'], 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/' ); ?>
	</h3>

	<?php
	$cresume_events_count = isset( $config['section_opts']['events']['count'] ) ? absint( $config['section_opts']['events']['count'] ) : 10;
	?>
	<ul class="cvr-events__list">
		<?php foreach ( array_slice( $data['items'], 0, max( 1, $cresume_events_count ) ) as $cresume_event ) : ?>
			<li class="cvr-events__item cvr-role-<?php echo esc_attr( $cresume_event['role'] ); ?>">
				<span class="cvr-events__role"><?php echo esc_html( isset( $cresume_role_labels[ $cresume_event['role'] ] ) ? $cresume_role_labels[ $cresume_event['role'] ] : ucfirst( $cresume_event['role'] ) ); ?></span>
				<span class="cvr-events__name">
					<?php if ( ! empty( $cresume_event['url'] ) ) : ?>
						<a href="<?php echo esc_url( $cresume_event['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
							<?php echo esc_html( $cresume_event['event'] ); ?>
						</a>
					<?php else : ?>
						<?php echo esc_html( $cresume_event['event'] ); ?>
					<?php endif; ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
