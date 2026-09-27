<?php
/**
 * Stats module: charts as inline SVG.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SVG drawn in PHP, no JavaScript library. The geometry follows the mockup
 * (scale steps of 1, 2, 2.5, 5 and 10; a 7-day average for long periods).
 * Every attribute is printed through esc_attr() and every text through
 * esc_html(): numbers are formatted to one decimal before, and the only text
 * is dates and figures. Each chart carries its data as a table in a
 * <details>, for screen readers and for anyone who wants the numbers, and its
 * points in a data-points attribute (JSON through esc_attr()) for the figure
 * shown on hover, which stats.js prints with textContent only.
 */
class Cresume_Stats_Chart {

	/**
	 * View box of the full chart.
	 */
	const WIDTH  = 720;
	const HEIGHT = 220;

	/**
	 * Unique id counter for aria references.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Round top of the axis and step, for a maximum and a number of ticks.
	 *
	 * @param float $max   Largest value.
	 * @param int   $ticks Ticks.
	 * @return array [top, step]
	 */
	public static function nice_scale( $max, $ticks = 4 ) {
		$raw  = max( (float) $max, 1 ) / $ticks;
		$mag  = pow( 10, floor( log10( $raw ) ) );
		$norm = $raw / $mag;

		if ( $norm <= 1 ) {
			$step = 1;
		} elseif ( $norm <= 2 ) {
			$step = 2;
		} elseif ( $norm <= 2.5 ) {
			$step = 2.5;
		} elseif ( $norm <= 5 ) {
			$step = 5;
		} else {
			$step = 10;
		}

		$step = max( 1, $step * $mag );

		return array( $step * $ticks, $step );
	}

	/**
	 * Short tick label: 1.5K, 2M.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	public static function tick_label( $value ) {
		if ( $value >= 1000000 ) {
			return number_format_i18n( $value / 1000000, fmod( $value, 1000000 ) ? 1 : 0 ) . 'M';
		}

		if ( $value >= 1000 ) {
			return number_format_i18n( $value / 1000, fmod( $value, 1000 ) ? 1 : 0 ) . 'K';
		}

		return number_format_i18n( $value );
	}

	/**
	 * Trailing moving average.
	 *
	 * @param array $values Key => value, in order.
	 * @param int   $window Window.
	 * @return array Same keys.
	 */
	public static function moving_average( array $values, $window = 7 ) {
		$out   = array();
		$queue = array();
		$sum   = 0;

		foreach ( $values as $key => $value ) {
			$queue[] = $value;
			$sum    += $value;

			if ( count( $queue ) > $window ) {
				$sum -= array_shift( $queue );
			}

			$out[ $key ] = $sum / count( $queue );
		}

		return $out;
	}

	/**
	 * Number for an SVG attribute.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function num( $value ) {
		return number_format( (float) $value, 1, '.', '' );
	}

	/**
	 * Area chart of a daily series.
	 *
	 * @param array $series Y-m-d => value, in order.
	 * @param array $args   title (string), average (bool), value_label (string).
	 */
	public static function area( array $series, array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'title'       => '',
				'average'     => false,
				'value_label' => __( 'Downloads', 'contributor-resume' ),
				'class'       => '',
			)
		);

		if ( count( $series ) < 2 ) {
			echo '<p class="cresume-chart-empty">' . esc_html__( 'Not enough data for a chart yet.', 'contributor-resume' ) . '</p>';
			return;
		}

		$plot   = $args['average'] ? self::moving_average( $series ) : $series;
		$days   = array_keys( $plot );
		$values = array_values( $plot );
		$n      = count( $values );

		list( $top, $step ) = self::nice_scale( max( $values ) );

		$left   = 46;
		$right  = 64;
		$upper  = 14;
		$bottom = 26;
		$iw     = self::WIDTH - $left - $right;
		$ih     = self::HEIGHT - $upper - $bottom;
		$base   = $upper + $ih;

		$x = function ( $i ) use ( $left, $iw, $n ) {
			return $left + ( $n > 1 ? $i * $iw / ( $n - 1 ) : $iw );
		};
		$y = function ( $value ) use ( $upper, $ih, $top ) {
			return $upper + $ih - ( $value / $top ) * $ih;
		};

		$line = '';
		foreach ( $values as $i => $value ) {
			$line .= ( 0 === $i ? 'M' : 'L' ) . self::num( $x( $i ) ) . ' ' . self::num( $y( $value ) ) . ' ';
		}
		$area = $line . 'L' . self::num( $x( $n - 1 ) ) . ' ' . self::num( $base ) . ' L' . self::num( $x( 0 ) ) . ' ' . self::num( $base ) . ' Z';

		$labels = self::x_labels( $days, $iw );
		$id     = 'cresume-chart-' . ( ++self::$count );
		$points = array();

		foreach ( $days as $i => $day ) {
			$label = Cresume_Stats_Query::date( $day ) . ' · ' . number_format_i18n( $series[ $day ] );

			if ( $args['average'] ) {
				/* translators: %s: average downloads per day over the last 7 days */
				$label .= ' · ' . sprintf( __( '7-day average: %s', 'contributor-resume' ), number_format_i18n( $plot[ $day ] ) );
			}

			$points[] = array( (float) self::num( $x( $i ) ), (float) self::num( $y( $values[ $i ] ) ), $label );
		}
		?>
		<figure class="cresume-chart <?php echo esc_attr( $args['class'] ); ?>" data-points="<?php echo esc_attr( (string) wp_json_encode( $points ) ); ?>" data-top="<?php echo esc_attr( self::num( $upper ) ); ?>" data-bottom="<?php echo esc_attr( self::num( $base ) ); ?>">
			<svg viewBox="0 0 <?php echo esc_attr( self::WIDTH ); ?> <?php echo esc_attr( self::HEIGHT ); ?>" role="img" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" preserveAspectRatio="xMidYMid meet" focusable="false">
				<title id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $args['title'] ); ?></title>
				<?php for ( $tick = 0; $tick <= $top + 0.001; $tick += $step ) : ?>
					<line class="<?php echo 0.0 === (float) $tick ? 'cresume-chart-axis' : 'cresume-chart-grid'; ?>" x1="<?php echo esc_attr( self::num( $left ) ); ?>" x2="<?php echo esc_attr( self::num( self::WIDTH - $right + 6 ) ); ?>" y1="<?php echo esc_attr( self::num( $y( $tick ) ) ); ?>" y2="<?php echo esc_attr( self::num( $y( $tick ) ) ); ?>" />
					<text class="cresume-chart-tick" x="<?php echo esc_attr( self::num( $left - 8 ) ); ?>" y="<?php echo esc_attr( self::num( $y( $tick ) + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( self::tick_label( $tick ) ); ?></text>
				<?php endfor; ?>
				<path class="cresume-chart-area" d="<?php echo esc_attr( $area ); ?>" />
				<path class="cresume-chart-line" d="<?php echo esc_attr( $line ); ?>" />
				<?php foreach ( $labels as $index => $label ) : ?>
					<text class="cresume-chart-tick" x="<?php echo esc_attr( self::num( $x( $index ) ) ); ?>" y="<?php echo esc_attr( self::num( self::HEIGHT - 6 ) ); ?>" text-anchor="<?php echo esc_attr( $label[1] ); ?>"><?php echo esc_html( $label[0] ); ?></text>
				<?php endforeach; ?>
				<circle class="cresume-chart-dot" cx="<?php echo esc_attr( self::num( $x( $n - 1 ) ) ); ?>" cy="<?php echo esc_attr( self::num( $y( $values[ $n - 1 ] ) ) ); ?>" r="3.5" />
				<text class="cresume-chart-last" x="<?php echo esc_attr( self::num( $x( $n - 1 ) + 8 ) ); ?>" y="<?php echo esc_attr( self::num( $y( $values[ $n - 1 ] ) + 4 ) ); ?>"><?php echo esc_html( number_format_i18n( $values[ $n - 1 ] ) ); ?></text>
			</svg>
			<details class="cresume-chart-data">
				<summary><?php esc_html_e( 'Data table', 'contributor-resume' ); ?></summary>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Date', 'contributor-resume' ); ?></th>
							<th scope="col"><?php echo esc_html( $args['value_label'] ); ?></th>
							<?php if ( $args['average'] ) : ?>
								<th scope="col"><?php esc_html_e( '7-day average', 'contributor-resume' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_reverse( $series, true ) as $day => $value ) : ?>
							<tr>
								<td><?php echo esc_html( Cresume_Stats_Query::date( $day ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $value ) ); ?></td>
								<?php if ( $args['average'] ) : ?>
									<td><?php echo esc_html( number_format_i18n( $plot[ $day ] ) ); ?></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		</figure>
		<?php
	}

	/**
	 * Step chart of readings (active installs): one reading per day, flat
	 * between readings, because the figure only changes when WordPress.org
	 * republishes it.
	 *
	 * The axis spans the period asked for (from, to), not only the days with
	 * readings: a plugin tracked since last week shows its line at the right
	 * end of a 30-day chart. carry is the reading before the period, drawn from
	 * its first day, because the figure holds until the next reading.
	 *
	 * @param array $readings Y-m-d => value, in order, within the period.
	 * @param array $args     title, from and to (Y-m-d), carry (int|null).
	 */
	public static function steps( array $readings, array $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'title' => '',
				'from'  => '',
				'to'    => '',
				'carry' => null,
			)
		);
		$days = array_keys( $readings );
		$n    = count( $days );

		$start = ( '' !== $args['from'] && $args['from'] < $days[0] ) ? $args['from'] : $days[0];
		$end   = ( '' !== $args['to'] && $args['to'] > $days[ $n - 1 ] ) ? $args['to'] : $days[ $n - 1 ];
		$carry = ( null !== $args['carry'] && $start < $days[0] ) ? (int) $args['carry'] : null;
		$first = strtotime( $start . ' 00:00:00 UTC' );
		$span  = max( 1, ( strtotime( $end . ' 00:00:00 UTC' ) - $first ) / DAY_IN_SECONDS );

		list( $top, $step ) = self::nice_scale( max( null === $carry ? $readings : array_merge( array_values( $readings ), array( $carry ) ) ) );

		$left  = 46;
		$right = 64;
		$upper = 14;
		$iw    = self::WIDTH - $left - $right;
		$ih    = self::HEIGHT - $upper - 26;
		$base  = $upper + $ih;

		$x = function ( $day ) use ( $left, $iw, $first, $span ) {
			return $left + ( ( strtotime( $day . ' 00:00:00 UTC' ) - $first ) / DAY_IN_SECONDS ) * $iw / $span;
		};
		$y = function ( $value ) use ( $upper, $ih, $top ) {
			return $upper + $ih - ( $value / $top ) * $ih;
		};

		$line = '';
		$prev = null;

		if ( null !== $carry ) {
			$line = 'M' . self::num( $x( $start ) ) . ' ' . self::num( $y( $carry ) ) . ' ';
			$prev = $carry;
		}

		foreach ( $readings as $day => $value ) {
			$line .= null === $prev
				? 'M' . self::num( $x( $day ) ) . ' ' . self::num( $y( $value ) ) . ' '
				: 'H' . self::num( $x( $day ) ) . ' V' . self::num( $y( $value ) ) . ' ';
			$prev  = $value;
		}

		$last_day = $days[ $n - 1 ];
		$area     = $line . 'V' . self::num( $base ) . ' H' . self::num( $x( null !== $carry ? $start : $days[0] ) ) . ' Z';
		$axis     = array();

		for ( $t = $first; $t <= $first + $span * DAY_IN_SECONDS; $t += DAY_IN_SECONDS ) {
			$axis[] = gmdate( 'Y-m-d', (int) $t );
		}

		$labels = self::x_labels( $axis, $iw );
		$id       = 'cresume-chart-' . ( ++self::$count );
		$points   = array();

		foreach ( $readings as $day => $value ) {
			$points[] = array( (float) self::num( $x( $day ) ), (float) self::num( $y( $value ) ), Cresume_Stats_Query::date( $day ) . ' · ' . number_format_i18n( $value ) . '+' );
		}
		?>
		<figure class="cresume-chart cresume-chart--steps" data-points="<?php echo esc_attr( (string) wp_json_encode( $points ) ); ?>" data-top="<?php echo esc_attr( self::num( $upper ) ); ?>" data-bottom="<?php echo esc_attr( self::num( $base ) ); ?>">
			<svg viewBox="0 0 <?php echo esc_attr( self::WIDTH ); ?> <?php echo esc_attr( self::HEIGHT ); ?>" role="img" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" preserveAspectRatio="xMidYMid meet" focusable="false">
				<title id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $args['title'] ); ?></title>
				<?php for ( $tick = 0; $tick <= $top + 0.001; $tick += $step ) : ?>
					<line class="<?php echo 0.0 === (float) $tick ? 'cresume-chart-axis' : 'cresume-chart-grid'; ?>" x1="<?php echo esc_attr( self::num( $left ) ); ?>" x2="<?php echo esc_attr( self::num( self::WIDTH - $right + 6 ) ); ?>" y1="<?php echo esc_attr( self::num( $y( $tick ) ) ); ?>" y2="<?php echo esc_attr( self::num( $y( $tick ) ) ); ?>" />
					<text class="cresume-chart-tick" x="<?php echo esc_attr( self::num( $left - 8 ) ); ?>" y="<?php echo esc_attr( self::num( $y( $tick ) + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( self::tick_label( $tick ) ); ?></text>
				<?php endfor; ?>
				<path class="cresume-chart-area cresume-chart-area--steps" d="<?php echo esc_attr( $area ); ?>" />
				<path class="cresume-chart-line cresume-chart-line--steps" d="<?php echo esc_attr( $line ); ?>" />
				<?php foreach ( $labels as $index => $label ) : ?>
					<text class="cresume-chart-tick" x="<?php echo esc_attr( self::num( $x( $axis[ $index ] ) ) ); ?>" y="<?php echo esc_attr( self::num( self::HEIGHT - 6 ) ); ?>" text-anchor="<?php echo esc_attr( $label[1] ); ?>"><?php echo esc_html( $label[0] ); ?></text>
				<?php endforeach; ?>
				<circle class="cresume-chart-dot cresume-chart-dot--steps" cx="<?php echo esc_attr( self::num( $x( $last_day ) ) ); ?>" cy="<?php echo esc_attr( self::num( $y( $readings[ $last_day ] ) ) ); ?>" r="3.5" />
				<text class="cresume-chart-last" x="<?php echo esc_attr( self::num( $x( $last_day ) + 8 ) ); ?>" y="<?php echo esc_attr( self::num( $y( $readings[ $last_day ] ) + 4 ) ); ?>"><?php echo esc_html( number_format_i18n( $readings[ $last_day ] ) . '+' ); ?></text>
			</svg>
			<details class="cresume-chart-data">
				<summary><?php esc_html_e( 'Data table', 'contributor-resume' ); ?></summary>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Date', 'contributor-resume' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Active installs', 'contributor-resume' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_reverse( $readings, true ) as $day => $value ) : ?>
							<tr>
								<td><?php echo esc_html( Cresume_Stats_Query::date( $day ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $value ) . '+' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		</figure>
		<?php
	}

	/**
	 * Small trend line without axes.
	 *
	 * @param array  $values Values in order.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $label  Accessible label.
	 */
	public static function spark( array $values, $width, $height, $label ) {
		$values = self::downsample( array_values( $values ), 60 );
		$n      = count( $values );

		if ( $n < 2 ) {
			return;
		}

		$max  = max( max( $values ), 1 );
		$line = '';

		foreach ( $values as $i => $value ) {
			$px    = 1 + $i * ( $width - 4 ) / ( $n - 1 );
			$py    = $height - 2 - ( $value / $max ) * ( $height - 4 );
			$line .= ( 0 === $i ? 'M' : 'L' ) . self::num( $px ) . ' ' . self::num( $py ) . ' ';
		}

		$last_x = 1 + ( $width - 4 );
		$last_y = $height - 2 - ( $values[ $n - 1 ] / $max ) * ( $height - 4 );
		?>
		<svg class="cresume-spark" width="<?php echo esc_attr( $width ); ?>" height="<?php echo esc_attr( $height ); ?>" viewBox="0 0 <?php echo esc_attr( $width ); ?> <?php echo esc_attr( $height ); ?>" role="img" aria-label="<?php echo esc_attr( $label ); ?>" focusable="false">
			<path class="cresume-spark-area" d="<?php echo esc_attr( $line . 'L' . self::num( $last_x ) . ' ' . self::num( $height ) . ' L1 ' . self::num( $height ) . ' Z' ); ?>" />
			<path class="cresume-spark-line" d="<?php echo esc_attr( $line ); ?>" />
			<circle class="cresume-spark-dot" cx="<?php echo esc_attr( self::num( $last_x ) ); ?>" cy="<?php echo esc_attr( self::num( $last_y ) ); ?>" r="2" />
		</svg>
		<?php
	}

	/**
	 * Average consecutive values into at most $points buckets: a two-year
	 * sparkline does not need 729 points (50 of them made the page 1 MB).
	 *
	 * @param float[] $values Values in order.
	 * @param int     $points Maximum points.
	 * @return float[]
	 */
	private static function downsample( array $values, $points ) {
		$n = count( $values );

		if ( $n <= $points ) {
			return $values;
		}

		$size = (int) ceil( $n / $points );
		$out  = array();

		for ( $i = 0; $i < $n; $i += $size ) {
			$bucket = array_slice( $values, $i, $size );
			$out[]  = array_sum( $bucket ) / count( $bucket );
		}

		return $out;
	}

	/**
	 * Evenly spaced date labels for the x axis.
	 *
	 * @param string[] $days  Days in order.
	 * @param float    $width Inner width.
	 * @return array index => [label, text-anchor]
	 */
	private static function x_labels( array $days, $width ) {
		$n      = count( $days );
		$count  = max( 2, min( 6, (int) floor( $width / 120 ) ) );
		$long   = $n > 120;
		$labels = array();

		for ( $j = 0; $j < $count; $j++ ) {
			$index = (int) round( $j * ( $n - 1 ) / ( $count - 1 ) );

			if ( ! isset( $labels[ $index ] ) ) {
				$anchor           = 0 === $j ? 'start' : ( $count - 1 === $j ? 'end' : 'middle' );
				$labels[ $index ] = array( self::day_label( $days[ $index ], $long ), $anchor );
			}
		}

		return $labels;
	}

	/**
	 * Short date: «26 Aug», or «Aug 2025» for long ranges.
	 *
	 * @param string $day  Y-m-d.
	 * @param bool   $long Whether the range spans months.
	 * @return string
	 */
	private static function day_label( $day, $long ) {
		$time = strtotime( $day . ' 12:00:00 UTC' );

		return wp_date( $long ? 'M Y' : 'j M', $time );
	}
}
