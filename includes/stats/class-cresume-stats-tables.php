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

		// Competitors (1.6.0): the score of the duels, for the items that have some.
		$columns['duels'] = __( 'You rank better', 'contributor-resume' );

		// A quick look reads neither version adoption nor positions, and has no competitors.
		if ( ! empty( $this->state['peek'] ) ) {
			unset( $columns['latest'], $columns['best'], $columns['duels'] );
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
			'duels'     => array( 'duels', true ),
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
			case 'duels':
				$duels = $this->duels_of( $row );
				return $duels && $duels['total'] ? $duels['won'] / $duels['total'] : null;
			default:
				return $row['installs'];
		}
	}

	/**
	 * Duels of an item against its competitors, or null without any.
	 *
	 * @param array $row Item.
	 * @return array|null won and total.
	 */
	private function duels_of( array $row ) {
		static $counts = null;

		if ( null === $counts ) {
			$counts = Cresume_Stats_Rivals::counts_by_item( (int) $this->state['type'] );
		}

		if ( empty( $counts[ (string) $row['slug'] ] ) ) {
			return null;
		}

		$item = Cresume_Stats_Store::item( (int) $row['id'] );

		return $item ? Cresume_Stats_Rival_Board::build( $item, (int) $this->state['days'] )['duels'] : null;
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

			case 'duels':
				$duels = $this->duels_of( $item );

				if ( ! $duels ) {
					return '<span class="cresume-stats-muted">—</span>';
				}

				return sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( Cresume_Stats_Admin::view_url( $this->state, array( 'view' => 'competitors', 'item' => $item['id'] ) ) ),
					/* translators: 1: keywords where you rank better than a competitor, 2: keywords where you or it rank in the first 100 */
					esc_html( sprintf( __( 'in %1$s of %2$s', 'contributor-resume' ), number_format_i18n( $duels['won'] ), number_format_i18n( $duels['total'] ) ) )
				);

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
		$this->rivals      = Cresume_Stats_Rivals::map( (int) $state['type'] );
		$this->names       = array();

		foreach ( Cresume_Stats_Store::rival_items( (int) $state['type'] ) as $rival ) {
			$this->names[ (string) $rival->slug ] = (string) $rival->name;
		}

		foreach ( $items as $item ) {
			$this->names[ (string) $item['slug'] ] = (string) $item['name'];
		}
	}

	/**
	 * Competitors of each tracked item (Cresume_Stats_Rivals::map()).
	 *
	 * @var array
	 */
	private $rivals;

	/**
	 * Names of the competitors and of the own items, by slug.
	 *
	 * @var string[]
	 */
	private $names;

	/**
	 * Places in the last whole list of each keyword, by slug.
	 *
	 * @var array
	 */
	private $places = array();

	/**
	 * Where the competitors of the item of a row rank in its keyword: «Name
	 * #3» chips, best first, from the whole list of the last reading.
	 *
	 * @param array $row Ranking.
	 * @return string HTML.
	 */
	private function rival_chips( array $row ) {
		if ( empty( $this->rivals[ (int) $row['item_id'] ] ) ) {
			return '';
		}

		$keyword_id = (int) $row['keyword_id'];

		if ( ! isset( $this->places[ $keyword_id ] ) ) {
			$this->places[ $keyword_id ] = array();

			foreach ( Cresume_Stats_Store::keyword_listing( $keyword_id )['list'] as $index => $place ) {
				if ( is_array( $place ) && isset( $place[0] ) && is_string( $place[0] ) && ! isset( $this->places[ $keyword_id ][ $place[0] ] ) ) {
					$this->places[ $keyword_id ][ $place[0] ] = $index + 1;
				}
			}
		}

		$found = array();

		foreach ( $this->rivals[ (int) $row['item_id'] ] as $slug ) {
			if ( isset( $this->places[ $keyword_id ][ $slug ] ) ) {
				$found[ $slug ] = $this->places[ $keyword_id ][ $slug ];
			}
		}

		if ( ! $found ) {
			return '';
		}

		asort( $found );
		$chips = '';

		foreach ( $found as $slug => $place ) {
			$name   = isset( $this->names[ $slug ] ) ? Cresume_Stats_View::label( $this->names[ $slug ], 18 ) : $slug;
			$chips .= '<span class="cresume-stats-chip">' . esc_html( $name . ' #' . number_format_i18n( $place ) ) . '</span>';
		}

		return '<span class="cresume-stats-rival-chips">' . $chips . '</span>';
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
				return '<strong class="cresume-stats-position' . esc_attr( $class ) . '">' . esc_html( Cresume_Stats_View::position_text( $row['position'] ) ) . '</strong>' . $this->rival_chips( $row );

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

/**
 * Competitors: the own item and its competitors head to head (1.6.0).
 */
class Cresume_Stats_Rivals_Table extends Cresume_Stats_Table {

	/**
	 * Keywords of the own item with data, for the «Your keywords» column.
	 *
	 * @var int
	 */
	private $of;

	/**
	 * Tested up to of the own item, to mark the competitors ahead of it.
	 *
	 * @var string
	 */
	private $tested;

	/**
	 * Constructor.
	 *
	 * @param array[] $rows   Rows of Cresume_Stats_Rival_Board::rows() with the
	 *                        duels of each (won, lost, shared).
	 * @param array   $state  Validated view state.
	 * @param int     $of     Keywords with data.
	 */
	public function __construct( array $rows, array $state, $of ) {
		parent::__construct( $rows, $state );

		$this->of     = (int) $of;
		$this->tested = '';

		foreach ( $rows as $row ) {
			if ( $row['you'] ) {
				$this->tested = (string) $row['tested'];
			}
		}
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'name'     => Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ? __( 'Theme', 'contributor-resume' ) : __( 'Plugin', 'contributor-resume' ),
			'installs' => __( 'Active installs', 'contributor-resume' ),
			'cur'      => __( 'Downloads', 'contributor-resume' ),
			'delta'    => __( 'Change', 'contributor-resume' ),
			'rating'   => __( 'Rating', 'contributor-resume' ),
			'support'  => __( 'Support resolved', 'contributor-resume' ),
			'updated'  => __( 'Updated', 'contributor-resume' ),
			'tested'   => __( 'Tested up to', 'contributor-resume' ),
			'shared'   => __( 'Your keywords', 'contributor-resume' ),
			'duels'    => __( 'You rank better', 'contributor-resume' ),
		);

		if ( Cresume_Stats_Store::TYPE_THEME === $this->state['type'] ) {
			unset( $columns['support'], $columns['tested'] );
		}

		return $columns;
	}

	/**
	 * Sortable columns: [orderby, descending first].
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'name'     => array( 'name', false ),
			'installs' => array( 'installs', true ),
			'cur'      => array( 'cur', true ),
			'delta'    => array( 'delta', true ),
			'rating'   => array( 'rating', true ),
			'support'  => array( 'support', true ),
			'updated'  => array( 'updated', true ),
			'shared'   => array( 'shared', true ),
			'duels'    => array( 'duels', true ),
		);
	}

	/**
	 * Default sort: downloads of the period.
	 *
	 * @return string
	 */
	protected function default_orderby() {
		return 'cur';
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
	 * Value a row is sorted by.
	 *
	 * @param array  $row     Row.
	 * @param string $orderby Column.
	 * @return mixed
	 */
	protected function sort_value( array $row, $orderby ) {
		switch ( $orderby ) {
			case 'name':
				return Cresume_Stats_Query::short_name( $row['name'] );
			case 'support':
				return ( null === $row['threads'] || ! $row['threads'] ) ? null : $row['resolved'] / $row['threads'];
			case 'duels':
				return $row['you'] ? null : $row['won'] - $row['lost'];
			case 'shared':
				return $row['you'] ? null : $row['shared'];
			case 'updated':
				return $row['updated'] ? $row['updated'] : null;
		}

		return isset( $row[ $orderby ] ) ? $row[ $orderby ] : null;
	}

	/**
	 * Highlight the row of the own item.
	 *
	 * @param array $item Row.
	 */
	public function single_row( $item ) {
		echo '<tr' . ( $item['you'] ? ' class="cresume-stats-row-you"' : '' ) . '>';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Cells.
	 *
	 * @param array  $row    Row.
	 * @param string $column Column.
	 * @return string HTML.
	 */
	protected function column_default( $row, $column ) {
		$none = '<span class="cresume-stats-muted">&mdash;</span>';

		switch ( $column ) {
			case 'name':
				return $this->name_cell( $row );

			case 'installs':
				return null === $row['installs'] ? $none : esc_html( number_format_i18n( $row['installs'] ) . '+' );

			case 'cur':
				return null === $row['cur'] ? $none : esc_html( number_format_i18n( $row['cur'] ) );

			case 'delta':
				return null === $row['delta'] ? $none : Cresume_Stats_View::delta_cell( $row['delta'] );

			case 'rating':
				return null === $row['rating']
					? $none
					: esc_html( number_format_i18n( $row['rating'], 1 ) ) . ' ★ <span class="cresume-stats-sub">(' . esc_html( number_format_i18n( $row['num_ratings'] ) ) . ')</span>';

			case 'support':
				if ( null === $row['threads'] || null === $row['resolved'] ) {
					return $none;
				}

				if ( ! $row['threads'] ) {
					return '<span class="cresume-stats-sub">' . esc_html__( 'No threads', 'contributor-resume' ) . '</span>';
				}

				return esc_html( number_format_i18n( $row['resolved'] * 100 / $row['threads'] ) . '%' ) . ' <span class="cresume-stats-sub">' . esc_html( number_format_i18n( $row['resolved'] ) . '/' . number_format_i18n( $row['threads'] ) ) . '</span>';

			case 'updated':
				/* translators: %s: time since, such as «3 days» */
				return $row['updated'] ? esc_html( sprintf( __( '%s ago', 'contributor-resume' ), human_time_diff( $row['updated'] ) ) ) : $none;

			case 'tested':
				if ( '' === $row['tested'] ) {
					return $none;
				}

				$ahead = ! $row['you'] && '' !== $this->tested && version_compare( $row['tested'], $this->tested, '>' );

				return $ahead ? '<span class="cresume-stats-chip cresume-stats-chip--warn">' . esc_html( $row['tested'] ) . '</span>' : esc_html( $row['tested'] );

			case 'shared':
				/* translators: 1: keywords where it ranks, 2: keywords with data */
				return $row['you'] ? $none : esc_html( sprintf( __( '%1$s of %2$s', 'contributor-resume' ), number_format_i18n( $row['shared'] ), number_format_i18n( $this->of ) ) );

			case 'duels':
				if ( $row['you'] ) {
					return $none;
				}

				$class = $row['won'] > $row['lost'] ? 'up' : ( $row['won'] < $row['lost'] ? 'down' : 'flat' );

				if ( $row['leader'] ) {
					return '<span class="cresume-stats-sub">' . esc_html__( 'leader', 'contributor-resume' ) . '</span>';
				}

				if ( ! $row['won'] && ! $row['lost'] ) {
					return $none;
				}

				/* translators: 1: keywords where you rank better than this competitor, 2: keywords where you or it rank in the first 100 */
				return '<span class="cresume-stats-delta cresume-stats-delta--' . esc_attr( $class ) . '">' . esc_html( sprintf( __( 'in %1$s of %2$s', 'contributor-resume' ), number_format_i18n( $row['won'] ), number_format_i18n( $row['won'] + $row['lost'] ) ) ) . '</span>';
		}

		return '';
	}

	/**
	 * Icon, name and marks of a row.
	 *
	 * @param array $row Row.
	 * @return string HTML.
	 */
	private function name_cell( array $row ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === $this->state['type'];
		$icon     = '' !== $row['icon']
			? sprintf( '<img class="cresume-stats-icon" src="%s" alt="" width="32" height="32" loading="lazy" />', esc_url( $row['icon'] ) )
			: '<span class="cresume-stats-icon cresume-stats-icon--empty" aria-hidden="true"></span>';
		$url      = $row['you']
			? Cresume_Stats_Admin::view_url( $this->state, array( 'view' => 'item', 'item' => $row['id'] ) )
			: 'https://wordpress.org/' . ( $is_theme ? 'themes' : 'plugins' ) . '/' . rawurlencode( $row['slug'] ) . '/';
		$marks    = '';

		if ( $row['you'] ) {
			$marks .= ' <span class="cresume-stats-chip cresume-stats-chip--info">' . esc_html__( 'You', 'contributor-resume' ) . '</span>';
		} elseif ( $row['own'] ) {
			$marks .= ' <span class="cresume-stats-chip">' . esc_html__( 'Yours', 'contributor-resume' ) . '</span>';
		}

		if ( $row['leader'] ) {
			$marks .= ' <span class="cresume-stats-chip cresume-stats-chip--info">' . esc_html__( 'Leader', 'contributor-resume' ) . '</span>';
		}

		if ( 1 === $row['status'] ) {
			$marks .= ' <span class="cresume-stats-chip cresume-stats-chip--warn">' . esc_html( Cresume_Stats_Rivals::reason_label( $row['reason'] ) ) . '</span>';
		} elseif ( 2 === $row['status'] ) {
			$marks .= ' <span class="cresume-stats-chip cresume-stats-chip--warn">' . esc_html__( 'Not found on WordPress.org', 'contributor-resume' ) . '</span>';
		}

		return sprintf(
			'<span class="cresume-stats-item">%1$s<span><a class="row-title" href="%2$s"%3$s>%4$s</a>%5$s<span class="cresume-stats-sub">%6$s</span></span></span>',
			$icon,
			esc_url( $url ),
			$row['you'] ? '' : ' target="_blank" rel="noopener noreferrer"',
			esc_html( Cresume_Stats_Query::short_name( $row['name'] ) ),
			$marks,
			esc_html( $row['slug'] )
		);
	}

	/**
	 * Nothing to show.
	 */
	public function no_items() {
		esc_html_e( 'No competitors yet.', 'contributor-resume' );
	}
}
