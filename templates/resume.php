<?php
/**
 * Template: résumé wrapper.
 *
 * @package Contributor_Resume
 *
 * @var array $snapshot Snapshot from Cresume_Snapshot::get().
 * @var array $config   Resolved display config: skin, accent, radius, shadow,
 *                      columns, compact, animate, sections (ordered id => bool),
 *                      can_edit (bool: current viewer may see empty/pending states).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cresume_classes = array(
	'cvr-resume',
	'cvr-skin-' . sanitize_html_class( $config['skin'] ),
	'cvr-shadow-' . sanitize_html_class( $config['shadow'] ),
);

if ( ! empty( $config['compact'] ) ) {
	$cresume_classes[] = 'cvr-compact';
}

if ( 'dark' === $config['dark_mode'] ) {
	$cresume_classes[] = 'cvr-dark';
} elseif ( 'auto' === $config['dark_mode'] ) {
	$cresume_classes[] = 'cvr-auto';
}

// Instance tokens as inline CSS custom properties (photo-gallery pattern).
$cresume_styles = array();

if ( ! empty( $config['use_theme_accent'] ) ) {
	$cresume_styles[] = '--cvr-accent:var(--wp--preset--color--primary, #3858e9)';
} elseif ( ! empty( $config['accent'] ) ) {
	$cresume_styles[] = '--cvr-accent:' . sanitize_hex_color( $config['accent'] );
}

if ( '' !== $config['radius'] && null !== $config['radius'] ) {
	$cresume_styles[] = '--cvr-radius:' . absint( $config['radius'] ) . 'px';
}

$cresume_styles[] = '--cvr-columns:' . max( 1, min( 6, absint( $config['columns'] ) ) );

$cresume_empty_states = Cresume_Snapshot::empty_states();
?>
<div class="<?php echo esc_attr( implode( ' ', $cresume_classes ) ); ?>"
	style="<?php echo esc_attr( implode( ';', $cresume_styles ) ); ?>"
	<?php echo $config['animate'] ? 'data-cvr-animate="1"' : ''; ?>>

	<?php
	foreach ( $config['sections'] as $cresume_section_id => $cresume_enabled ) {
		if ( ! $cresume_enabled || ! isset( $snapshot['sections'][ $cresume_section_id ] ) ) {
			continue;
		}

		$cresume_section = $snapshot['sections'][ $cresume_section_id ];

		if ( 'ok' === $cresume_section['status'] ) {
			// The section template escapes its own output as it prints it.
			Cresume_Renderer::output(
				'sections/' . str_replace( '_', '-', $cresume_section_id ),
				array(
					'data'     => $cresume_section['data'],
					'config'   => $config,
					'snapshot' => $snapshot,
				)
			);
			continue;
		}

		// Non-ok states: only shown to people who can act on them, never to visitors.
		if ( empty( $config['can_edit'] ) ) {
			continue;
		}

		if ( 'empty' === $cresume_section['status'] && isset( $cresume_empty_states[ $cresume_section_id ] ) ) {
			$cresume_state = $cresume_empty_states[ $cresume_section_id ];
			?>
			<div class="cvr-section cvr-state cvr-state--empty">
				<p><?php echo esc_html( $cresume_state['message'] ); ?></p>
				<a href="<?php echo esc_url( $cresume_state['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
					<?php echo esc_html( $cresume_state['cta'] ); ?> &rarr;
				</a>
			</div>
			<?php
		} elseif ( 'pending' === $cresume_section['status'] ) {
			?>
			<div class="cvr-section cvr-state cvr-state--pending">
				<p><?php esc_html_e( 'This section is being prepared — data is loading in the background.', 'contributor-resume' ); ?></p>
			</div>
			<?php
		} elseif ( 'unavailable' === $cresume_section['status'] ) {
			?>
			<div class="cvr-section cvr-state cvr-state--unavailable">
				<p><?php esc_html_e( 'This data source is not available right now. Check the source status in the Contributor Résumé settings.', 'contributor-resume' ); ?></p>
			</div>
			<?php
		}
	}

	// Freshness line: when the profile snapshot was last fetched.
	$cresume_profile_entry = Cresume_Cache::get_entry( 'cresume_profile_' . strtolower( $snapshot['usernames']['wporg'] ) );

	if ( $cresume_profile_entry && ! empty( $cresume_profile_entry['fetched_at'] ) ) :
		?>
		<p class="cvr-updated">
			<?php
			printf(
				/* translators: %s: human time diff, e.g. "2 hours" */
				esc_html__( 'Profile data updated %s ago.', 'contributor-resume' ),
				esc_html( human_time_diff( $cresume_profile_entry['fetched_at'] ) )
			);
			?>
		</p>
	<?php endif; ?>
</div>
