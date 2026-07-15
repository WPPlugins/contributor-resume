<?php
/**
 * Section: favorites (plugins and themes).
 *
 * @package Contributor_Resume
 *
 * @var array $data     ['total' => int, 'groups' => [ ['key','label','total','items'=>[['name','url','icon']]], … ]].
 * @var array $config   Display config.
 * @var array $snapshot Full snapshot (for the profile URL).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Tolerate a pre-groups cached shape ({total, items}) until it refreshes.
$cresume_groups = isset( $data['groups'] ) ? $data['groups'] : array();

if ( empty( $cresume_groups ) && ! empty( $data['items'] ) ) {
	$cresume_groups = array(
		array(
			'key'   => 'plugins',
			'label' => __( 'Plugins', 'contributor-resume' ),
			'total' => isset( $data['total'] ) ? (int) $data['total'] : count( $data['items'] ),
			'items' => $data['items'],
		),
	);
}

if ( empty( $cresume_groups ) ) {
	return;
}

$cresume_count = isset( $config['section_opts']['favorites']['count'] ) ? absint( $config['section_opts']['favorites']['count'] ) : 8;
$cresume_count = max( 1, $cresume_count );

$cresume_group_labels = array(
	'plugins' => __( 'Plugins', 'contributor-resume' ),
	'themes'  => __( 'Themes', 'contributor-resume' ),
);
?>
<section class="cvr-section cvr-favorites">
	<h3 class="cvr-section__title">
		<?php esc_html_e( 'Favorites', 'contributor-resume' ); ?>
		<?php Cresume_Renderer::count_link( isset( $data['total'] ) ? (int) $data['total'] : 0, 'https://profiles.wordpress.org/' . rawurlencode( $snapshot['usernames']['wporg'] ) . '/#content-favorites' ); ?>
	</h3>

	<?php foreach ( $cresume_groups as $cresume_group ) : ?>
		<?php if ( empty( $cresume_group['items'] ) ) { continue; } ?>
		<div class="cvr-favorites__group">
			<?php if ( count( $cresume_groups ) > 1 ) : ?>
				<h4 class="cvr-favorites__label">
					<?php
					echo esc_html(
						isset( $cresume_group_labels[ $cresume_group['key'] ] )
							? $cresume_group_labels[ $cresume_group['key'] ]
							: $cresume_group['label']
					);
					?>
					<span class="cvr-favorites__gcount"><?php echo esc_html( number_format_i18n( $cresume_group['total'] ) ); ?></span>
				</h4>
			<?php endif; ?>

			<ul class="cvr-favorites__grid">
				<?php foreach ( array_slice( $cresume_group['items'], 0, $cresume_count ) as $cresume_favorite ) : ?>
					<li class="cvr-favorites__item">
						<a href="<?php echo esc_url( $cresume_favorite['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer">
							<?php if ( ! empty( $cresume_favorite['icon'] ) ) : ?>
								<img class="cvr-favorites__icon<?php echo 'themes' === $cresume_group['key'] ? ' cvr-favorites__icon--shot' : ''; ?>"
									src="<?php echo esc_url( $cresume_favorite['icon'] ); ?>" alt="" loading="lazy" width="40" height="40" />
							<?php endif; ?>
							<span class="cvr-favorites__name"><?php echo esc_html( $cresume_favorite['name'] ); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endforeach; ?>
</section>
