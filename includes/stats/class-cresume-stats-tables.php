<?php
/**
 * Stats module: list tables of the Stats screen.
 *
 * Loaded only by the Stats screen, after core's WP_List_Table.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared behaviour: the rows come ready from Cresume_Stats_Query, sorting is
 * done in PHP from the validated view state (never from $_GET here), and there
 * is no pagination or bulk action, so the table navigation is left out (it
 * would also print a bulk-action nonce nobody uses).
 */
abstract class Cresume_Stats_Table extends WP_List_Table {

	/**
	 * Validated view state of the screen.
	 *
	 * @var array
	 */
	protected $state;

	/**
	 * Rows.
	 *
	 * @var array[]
	 */
	protected $rows;

	/**
	 * Constructor.
	 *
	 * @param array[] $rows  Rows.
	 * @param array   $state Validated view state.
	 */
	public function __construct( array $rows, array $state ) {
		parent::__construct(
			array(
				'singular' => 'cresume-stats-row',
				'plural'   => 'cresume-stats-rows',
				'ajax'     => false,
				'screen'   => 'settings_page_' . Cresume_Stats_Admin::PAGE,
			)
		);

		$this->rows  = $rows;
		$this->state = $state;
	}

	/**
	 * Default sort column.
	 *
	 * @return string
	 */
	abstract protected function default_orderby();

	/**
	 * Value a row is sorted by.
	 *
	 * @param array  $row     Row.
	 * @param string $orderby Column.
	 * @return mixed
	 */
	abstract protected function sort_value( array $row, $orderby );

	/**
	 * Sort and hand the rows to the table.
	 */
	public function prepare_items() {
		$sortable = $this->get_sortable_columns();
		$orderby  = isset( $sortable[ $this->state['orderby'] ] ) ? $this->state['orderby'] : $this->default_orderby();
		$desc     = '' !== $this->state['order'] ? 'desc' === $this->state['order'] : ! empty( $sortable[ $orderby ][1] );
		$rows     = $this->rows;

		usort(
			$rows,
			function ( $a, $b ) use ( $orderby, $desc ) {
				$va = $this->sort_value( $a, $orderby );
				$vb = $this->sort_value( $b, $orderby );

				// Rows without a value always go last.
				if ( null === $va || null === $vb ) {
					return ( null === $va ) <=> ( null === $vb );
				}

				$cmp = is_string( $va ) ? strcasecmp( $va, $vb ) : ( $va <=> $vb );

				return $desc ? -$cmp : $cmp;
			}
		);

		// Mark the sorted column for core's headers (the fifth element is the
		// initial order, wp-admin/includes/class-wp-list-table.php): the sort
		// may come from the remembered view, not from $_GET, which is all the
		// headers read otherwise.
		foreach ( $sortable as $key => $definition ) {
			if ( $definition[0] === $orderby ) {
				$sortable[ $key ] = array( $definition[0], $definition[1], '', '', $desc ? 'desc' : 'asc' );
			}
		}

		$this->items           = $rows;
		$this->_column_headers = array( $this->get_columns(), $this->hidden_columns(), $sortable, $this->get_primary_column_name() );
	}

	/**
	 * Columns the user hid in Screen Options. Only «Your plugins» offers them
	 * there, and every table of the screen shares its list, so none by default.
	 *
	 * @return string[]
	 */
	protected function hidden_columns() {
		return array();
	}

	/**
	 * Column headers. Core builds the sort links on the address of the request
	 * (wp-admin/includes/class-wp-list-table.php:1411 in 7.1.3), which carries
	 * no view nonce when the screen opens from its tab or from «Reset view»:
	 * the links had none either, and Cresume_Stats_Admin::read_state() dropped
	 * the sort they asked for. They are built on the URL of the view instead,
	 * with a fresh nonce and without the feedback of a form handler.
	 *
	 * @param bool $with_id Whether to set the id attribute.
	 */
	public function print_column_headers( $with_id = true ) {
		$url     = Cresume_Stats_Admin::view_url( $this->state );
		$on_view = static function () use ( $url, &$on_view ) {
			remove_filter( 'set_url_scheme', $on_view );

			return $url;
		};

		// The address of the request is the first URL core asks for in there.
		// Only that one is replaced: a plugin may pass every link through
		// set_url_scheme() later, when core escapes them (`clean_url`).
		add_filter( 'set_url_scheme', $on_view );
		parent::print_column_headers( $with_id );
		remove_filter( 'set_url_scheme', $on_view );
	}

	/**
	 * No bulk actions or pagination: no navigation bars.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function display_tablenav( $which ) {
	}

	/**
	 * Table classes.
	 *
	 * @return string[]
	 */
	protected function get_table_classes() {
		return array( 'widefat', 'striped', 'cresume-stats-table' );
	}

	/**
	 * Icon and linked name of an item.
	 *
	 * @param array $item Item.
	 * @return string HTML.
	 */
	protected function item_cell( array $item ) {
		// A quick look at another author has no item pages: link to WordPress.org.
		$peek = ! empty( $this->state['peek'] );
		$icon = $item['icon']
			? sprintf( '<img class="cresume-stats-icon" src="%s" alt="" width="32" height="32" loading="lazy" />', esc_url( $item['icon'] ) )
			: '<span class="cresume-stats-icon cresume-stats-icon--empty" aria-hidden="true"></span>';

		return sprintf(
			'<span class="cresume-stats-item">%1$s<span><a class="row-title" href="%2$s"%5$s>%3$s</a>%4$s</span></span>',
			$icon,
			esc_url( $peek ? $item['url'] : Cresume_Stats_Admin::view_url( $this->state, array( 'view' => 'item', 'item' => $item['id'] ) ) ),
			esc_html( Cresume_Stats_Query::short_name( $item['name'] ) ),
			'' !== $item['version'] ? '<span class="cresume-stats-sub">' . esc_html( sprintf( /* translators: %s: version number */ __( 'Version %s', 'contributor-resume' ), $item['version'] ) ) . '</span>' : '',
			$peek ? ' target="_blank" rel="noopener"' : ''
		);
	}
}

/**
 * «Your plugins» / «Your themes».
 */
class Cresume_Stats_Items_Table extends Cresume_Stats_Table {

	/**
	 * Columns hidden in Screen Options (core saves them per user,
	 * wp_ajax_hidden_columns(), wp-admin/includes/ajax-actions.php:1858).
	 *
	 * @return string[]
	 */
	protected function hidden_columns() {
		return get_hidden_columns( $this->screen );
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'name'      => Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
			'installs'  => __( 'Active installs', 'contributor-resume' ),
			'downloads' => __( 'Downloads', 'contributor-resume' ),
			'change'    => __( 'Change', 'contributor-resume' ),
			'trend'     => __( 'Trend', 'contributor-resume' ),
			'rating'    => __( 'Rating', 'contributor-resume' ),
		);

		if ( Cresume_Stats_Store::TYPE_PLUGIN === $this->state['type'] ) {
			$columns['support'] = __( 'Support', 'contributor-resume' );
			$columns['latest']  = __( 'On latest version', 'contributor-resume' );
		}

		$columns['best'] = __( 'Best position', 'contributor-resume' );

		// A quick look reads neither version adoption nor positions.
		if ( ! empty( $this->state['peek'] ) ) {
			unset( $columns['latest'], $columns['best'] );
		}

		return $columns;
	}

	/**
	 * Sortable columns (true = descending first).
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'name'      => array( 'name', false ),
			'installs'  => array( 'installs', true ),
			'downloads' => array( 'downloads', true ),
			'change'    => array( 'change', true ),
			'rating'    => array( 'rating', true ),
			'support'   => array( 'support', true ),
			'latest'    => array( 'latest', true ),
			'best'      => array( 'best', false ),
		);
	}

	/**
	 * Default sort.
	 *
	 * @return string
	 */
	protected function default_orderby() {
		return 'installs';
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'name';
	}

	/**
	 * Sort value.
	 *
	 * @param array  $row     Item.
	 * @param string $orderby Column.
	 * @return mixed
	 */
	protected function sort_value( array $row, $orderby ) {
		switch ( $orderby ) {
			case 'name':
				return Cresume_Stats_Query::short_name( $row['name'] );
			case 'downloads':
				return $row['cur'];
			case 'change':
				return $row['delta'];
			case 'rating':
				return $row['num_ratings'] ? $row['rating'] : null;
			case 'support':
				return null === $row['support_threads'] ? null : $row['support_threads'] - (int) $row['support_resolved'];
			case 'latest':
				return $row['latest']['share'];
			case 'best':
				return $row['best'] ? $row['best']['position'] : null;
			default:
				return $row['installs'];
		}
	}

	/**
	 * Cells.
	 *
	 * @param array  $item   Item.
	 * @param string $column Column.
	 * @return string HTML.
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'name':
				return $this->item_cell( $item );

			case 'installs':
				return null === $item['installs'] ? '—' : esc_html( number_format_i18n( $item['installs'] ) . '+' );

			case 'downloads':
				return esc_html( number_format_i18n( $item['cur'] ) );

			case 'change':
				return Cresume_Stats_View::delta_cell( $item['delta'] );

			case 'trend':
				ob_start();
				Cresume_Stats_Chart::spark( $item['series'], 96, 24, __( 'Downloads per day', 'contributor-resume' ) );
				return (string) ob_get_clean();

			case 'rating':
				if ( ! $item['num_ratings'] ) {
					return '<span class="cresume-stats-muted">' . esc_html__( 'No ratings', 'contributor-resume' ) . '</span>';
				}

				return sprintf(
					'<span class="cresume-stats-star" aria-hidden="true">★</span> %1$s <span class="cresume-stats-sub">(%2$s)</span>',
					esc_html( number_format_i18n( $item['rating'], 1 ) ),
					esc_html( number_format_i18n( $item['num_ratings'] ) )
				);

			case 'support':
				if ( ! $item['support_threads'] ) {
					return '<span class="cresume-stats-muted">' . esc_html__( 'No threads', 'contributor-resume' ) . '</span>';
				}

				$open = $item['support_threads'] - (int) $item['support_resolved'];
				$html = esc_html( $item['support_resolved'] . '/' . $item['support_threads'] );

				if ( $open > 0 ) {
					/* translators: %d: open support threads */
					$html .= ' <span class="cresume-stats-chip cresume-stats-chip--warn">' . esc_html( sprintf( _n( '%d open', '%d open', $open, 'contributor-resume' ), $open ) ) . '</span>';
				}

				return $html;

			case 'latest':
				return $this->latest_cell( $item );

			case 'best':
				if ( ! $item['best'] ) {
					return '<span class="cresume-stats-muted">—</span>';
				}

				return sprintf(
					'<strong>%1$s</strong> <span class="cresume-stats-sub">%2$s</span>',
					esc_html( '#' . $item['best']['position'] ),
					esc_html( $item['best']['label'] )
				);
		}

		return '';
	}

	/**
	 * Adoption of the current version.
	 *
	 * @param array $item Item.
	 * @return string HTML.
	 */
	private function latest_cell( array $item ) {
		switch ( $item['latest']['state'] ) {
			case 'ok':
				return sprintf(
					'<span class="cresume-stats-meter"><span style="width:%1$s%%"></span></span> %2$s',
					esc_attr( number_format( min( 100, max( 0, $item['latest']['share'] ) ), 1, '.', '' ) ),
					/* translators: 1: percentage, 2: major.minor version */
					esc_html( sprintf( __( '%1$s%% on %2$s', 'contributor-resume' ), number_format_i18n( $item['latest']['share'], 0 ), $item['latest']['key'] ) )
				);

			case 'released':
				return '<span class="cresume-stats-chip cresume-stats-chip--info">' . esc_html__( 'Released recently', 'contributor-resume' ) . '</span>';

			case 'missing':
				return '<span class="cresume-stats-muted">' . esc_html__( 'Not listed', 'contributor-resume' ) . '</span>';
		}

		return '<span class="cresume-stats-muted">' . esc_html__( 'Too few installs', 'contributor-resume' ) . '</span>';
	}

	/**
	 * Empty table.
	 */
	public function no_items() {
		esc_html_e( 'Nothing collected yet.', 'contributor-resume' );
	}
}

/**
 * Search positions or tag pages.
 */
class Cresume_Stats_Rankings_Table extends Cresume_Stats_Table {

	/**
	 * Tracked items by id (for the plugin column).
	 *
	 * @var array[]
	 */
	private $items_by_id;

	/**
	 * Whether rows are tag pages.
	 *
	 * @var bool
	 */
	private $tags;

	/**
	 * Constructor.
	 *
	 * @param array[] $rows  Rankings.
	 * @param array   $state View state.
	 * @param array[] $items Items by id.
	 * @param bool    $tags  Tag pages instead of searches.
	 */
	public function __construct( array $rows, array $state, array $items, $tags ) {
		parent::__construct( $rows, $state );

		$this->items_by_id = $items;
		$this->tags        = (bool) $tags;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		if ( $this->tags ) {
			return array(
				'keyword'  => __( 'Tag', 'contributor-resume' ),
				'item'     => __( 'Plugin', 'contributor-resume' ),
				'position' => __( 'Position', 'contributor-resume' ),
				'page'     => __( 'Page', 'contributor-resume' ),
				'change'   => __( 'Change', 'contributor-resume' ),
				'results'  => __( 'Plugins with this tag', 'contributor-resume' ),
				'page_one' => __( 'Active installs for page 1', 'contributor-resume' ),
				'day'      => __( 'Checked', 'contributor-resume' ),
			);
		}

		return array(
			'keyword'  => __( 'Keyword', 'contributor-resume' ),
			'item'     => Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
			'position' => __( 'Position', 'contributor-resume' ),
			'change'   => __( 'Change', 'contributor-resume' ),
			'results'  => __( 'Results', 'contributor-resume' ),
			'leader'   => __( '#1 today', 'contributor-resume' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'keyword'  => array( 'keyword', false ),
			'item'     => array( 'item', false ),
			'position' => array( 'position', false ),
			'change'   => array( 'change', true ),
			'results'  => array( 'results', true ),
			'page'     => array( 'position', false ),
		);
	}

	/**
	 * Default sort.
	 *
	 * @return string
	 */
	protected function default_orderby() {
		return 'position';
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'keyword';
	}

	/**
	 * Sort value (outside the first 100 sorts after every position).
	 *
	 * @param array  $row     Ranking.
	 * @param string $orderby Column.
	 * @return mixed
	 */
	protected function sort_value( array $row, $orderby ) {
		switch ( $orderby ) {
			case 'keyword':
				return $row['label'];
			case 'item':
				return isset( $this->items_by_id[ $row['item_id'] ] ) ? Cresume_Stats_Query::short_name( $this->items_by_id[ $row['item_id'] ]['name'] ) : '';
			case 'change':
				return $row['change'];
			case 'results':
				return $row['results'];
			default:
				return null === $row['position'] ? null : ( 0 === $row['position'] ? 1000 : $row['position'] );
		}
	}

	/**
	 * Cells.
	 *
	 * @param array  $row    Ranking.
	 * @param string $column Column.
	 * @return string HTML.
	 */
	protected function column_default( $row, $column ) {
		switch ( $column ) {
			case 'keyword':
				$url = $this->tags
					? 'https://wordpress.org/plugins/tags/' . rawurlencode( $row['term'] ) . '/'
					: ( Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ? 'https://wordpress.org/themes/search/' : 'https://wordpress.org/plugins/search/' ) . rawurlencode( $row['label'] ) . '/';

				return sprintf( '<a class="row-title" href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $url ), esc_html( $row['label'] ) );

			case 'item':
				return isset( $this->items_by_id[ $row['item_id'] ] ) ? $this->item_cell( $this->items_by_id[ $row['item_id'] ] ) : '';

			case 'position':
				$class = ( $row['position'] && $row['position'] <= 3 ) ? ' cresume-stats-top' : '';
				return '<strong class="cresume-stats-position' . esc_attr( $class ) . '">' . esc_html( Cresume_Stats_View::position_text( $row['position'] ) ) . '</strong>';

			case 'change':
				return $this->change_cell( $row );

			case 'results':
				return null === $row['results'] ? '—' : esc_html( number_format_i18n( $row['results'] ) );

			case 'leader':
				if ( '' === $row['leader'] ) {
					return '—';
				}

				if ( $row['leader_own'] ) {
					return '<strong>' . esc_html__( 'You', 'contributor-resume' ) . '</strong>';
				}

				$base = Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ? 'https://wordpress.org/themes/' : 'https://wordpress.org/plugins/';

				return sprintf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $base . rawurlencode( $row['leader'] ) . '/' ), esc_html( $row['leader'] ) );

			case 'page':
				/* translators: %d: page number of a tag page */
				return null === $row['page'] ? '<span class="cresume-stats-muted">&gt;5</span>' : esc_html( sprintf( __( 'Page %d', 'contributor-resume' ), $row['page'] ) );

			case 'page_one':
				return null === $row['page_one']
					? '<span class="cresume-stats-muted">' . esc_html__( 'Everyone fits', 'contributor-resume' ) . '</span>'
					: esc_html( number_format_i18n( $row['page_one'] ) . '+' );

			case 'day':
				return '' === $row['day'] ? '—' : esc_html( Cresume_Stats_Query::date( $row['day'] ) );
		}

		return '';
	}

	/**
	 * Change of position within the period (for a tag page, since its reading
	 * before the latest when the period holds no other).
	 *
	 * @param array $row Ranking.
	 * @return string HTML.
	 */
	private function change_cell( array $row ) {
		if ( null === $row['position'] ) {
			return '<span class="cresume-stats-muted">—</span>';
		}

		if ( null === $row['before'] ) {
			return '<span class="cresume-stats-chip cresume-stats-chip--info">' . esc_html__( 'new', 'contributor-resume' ) . '</span>';
		}

		if ( null === $row['change'] ) {
			// In or out of the first 100.
			return $row['position'] > 0
				? '<span class="cresume-stats-delta cresume-stats-delta--up">' . esc_html__( 'entered', 'contributor-resume' ) . '</span>'
				: '<span class="cresume-stats-delta cresume-stats-delta--down">' . esc_html__( 'dropped out', 'contributor-resume' ) . '</span>';
		}

		if ( 0 === $row['change'] ) {
			return '<span class="cresume-stats-muted">=</span>';
		}

		return sprintf(
			'<span class="cresume-stats-delta cresume-stats-delta--%1$s"><span aria-hidden="true">%2$s</span> %3$s</span>',
			$row['change'] > 0 ? 'up' : 'down',
			$row['change'] > 0 ? '▲' : '▼',
			esc_html( number_format_i18n( abs( $row['change'] ) ) )
		);
	}

	/**
	 * Empty table.
	 */
	public function no_items() {
		if ( $this->tags ) {
			esc_html_e( 'No tag pages checked yet. Each tag is checked once a week.', 'contributor-resume' );
			return;
		}

		esc_html_e( 'No search keywords yet. Choose a plugin above and add the searches people use to find it.', 'contributor-resume' );
	}
}
