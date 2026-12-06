<?php
/**
 * Year in review: drawing helpers shared by the three templates and the images.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain helpers over one photo. They return text or numbers, never HTML:
 * the templates escape everything they print.
 */
class Cresume_Year_View {

	/**
	 * Photo.
	 *
	 * @var array
	 */
	private $photo;

	/**
	 * «What shows», resolved.
	 *
	 * @var array
	 */
	private $on;

	/**
	 * Constructor.
	 *
	 * @param array $photo Photo.
	 * @param array $on    key => bool.
	 */
	public function __construct( array $photo, array $on ) {
		$this->photo = $photo;
		$this->on    = $on;
	}

	/**
	 * Whether an item is on AND has data in this photo.
	 *
	 * @param string $key Item.
	 * @return bool
	 */
	public function has( $key ) {
		if ( empty( $this->on[ $key ] ) ) {
			return false;
		}

		$p = $this->photo;

		switch ( $key ) {
			case 'photo':
				return ! empty( $p['person']['avatar'] );
			case 'contrib':
				return ! empty( $p['contrib']['total'] );
			case 'teams':
				return ! empty( $p['teams'] );
			case 'strings':
				return ! empty( $p['strings'] ) && ( $p['strings']['translated'] + $p['strings']['reviewed'] ) > 0;
			case 'badges':
				return ! empty( $p['badges'] );
			case 'credits':
				return ! empty( $p['credits'] );
			case 'events':
				return ! empty( $p['events'] );
			case 'plugins':
				return ! empty( $p['plugins'] );
			case 'themes':
				return ! empty( $p['themes'] );
			case 'hours':
				return ! empty( $p['hours']['year'] );
			case 'downloads':
				return ! empty( $p['downloads']['total'] );
			case 'signature':
				return true;
		}

		return false;
	}

	/**
	 * Active installs and average rating of the plugins or the themes, today.
	 * Photos built before themes counted carry only the plugins' figures.
	 *
	 * @param string $kind 'plugins' or 'themes'.
	 * @return array ['installs' => int, 'rating' => float, 'ratings' => int]
	 */
	public function reach( $kind ) {
		$d = isset( $this->photo['downloads'] ) && is_array( $this->photo['downloads'] ) ? $this->photo['downloads'] : array();

		if ( isset( $d['by'][ $kind ] ) && is_array( $d['by'][ $kind ] ) ) {
			$r = $d['by'][ $kind ];
		} elseif ( 'plugins' === $kind && ! isset( $d['by'] ) ) {
			$r = $d;
		} else {
			$r = array();
		}

		return array(
			'installs' => isset( $r['installs'] ) ? absint( $r['installs'] ) : 0,
			'rating'   => isset( $r['rating'] ) ? (float) $r['rating'] : 0.0,
			'ratings'  => isset( $r['ratings'] ) ? absint( $r['ratings'] ) : 0,
		);
	}

	/**
	 * Tags that fit on the passport's luggage page for each list, counting
	 * the «and N more» tag. Two lists share the page and lose a row to the
	 * second heading; a short list leaves its room to the other.
	 *
	 * @param int $plugins Number of new plugins shown.
	 * @param int $themes  Number of new themes shown.
	 * @param int $room    Tags that fit with one list.
	 * @return int[] [plugins, themes]
	 */
	public static function luggage_room( $plugins, $themes, $room ) {
		$plugins = max( 0, (int) $plugins );
		$themes  = max( 0, (int) $themes );
		$room    = max( 2, (int) $room );

		if ( ! $plugins || ! $themes ) {
			return array( min( $plugins, $room ), min( $themes, $room ) );
		}

		$room = max( 4, $room - 2 );
		$half = (int) floor( $room / 2 );

		if ( $plugins + $themes <= $room ) {
			return array( $plugins, $themes );
		}
		if ( $themes <= $half ) {
			return array( $room - $themes, $themes );
		}
		if ( $plugins <= $half ) {
			return array( $plugins, $room - $plugins );
		}

		return array( $room - $half, $half );
	}

	/**
	 * Localized number.
	 *
	 * @param int|float $n        Number.
	 * @param int       $decimals Decimals.
	 * @return string
	 */
	public function num( $n, $decimals = 0 ) {
		return number_format_i18n( $n, $decimals );
	}

	/**
	 * Localized month name.
	 *
	 * @param int $month 1-12.
	 * @return string
	 */
	public function month( $month ) {
		global $wp_locale;

		$month = (int) $month;

		return ( $month >= 1 && $month <= 12 && $wp_locale ) ? $wp_locale->get_month( $month ) : '';
	}

	/**
	 * First letter of each month, for the bar chart axis.
	 *
	 * @return string[]
	 */
	public function month_initials() {
		global $wp_locale;

		$out = array();

		for ( $m = 1; $m <= 12; $m++ ) {
			$abbr  = $wp_locale ? $wp_locale->get_month_abbrev( $wp_locale->get_month( $m ) ) : (string) $m;
			$out[] = function_exists( 'mb_substr' ) ? mb_substr( $abbr, 0, 1 ) : substr( $abbr, 0, 1 );
		}

		return $out;
	}

	/**
	 * Header of the figures page: until when the year counts.
	 *
	 * @return string
	 */
	public function until_label() {
		if ( empty( $this->photo['until'] ) ) {
			return __( 'Whole year', 'contributor-resume' );
		}

		$ts = strtotime( $this->photo['until'] . ' 12:00:00' );

		return sprintf(
			/* translators: %s: date, e.g. "December 6" */
			__( 'Until %s', 'contributor-resume' ),
			wp_date( _x( 'F j', 'year in review: until date', 'contributor-resume' ), $ts ? $ts : time() )
		);
	}

	/**
	 * Year in two digits.
	 *
	 * @return string
	 */
	public function short_year() {
		return substr( (string) $this->photo['year'], -2 );
	}

	/**
	 * Role(s) of an event.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public function role( array $event ) {
		$roles = isset( $event['roles'] ) ? (array) $event['roles'] : array();

		if ( in_array( 'speaker', $roles, true ) && in_array( 'organizer', $roles, true ) ) {
			return __( 'Speaker and organizer', 'contributor-resume' );
		}

		return in_array( 'organizer', $roles, true ) ? __( 'Organizer', 'contributor-resume' ) : __( 'Speaker', 'contributor-resume' );
	}

	/**
	 * Events where the person spoke.
	 *
	 * @return int
	 */
	public function talks() {
		$n = 0;

		foreach ( $this->photo['events'] as $event ) {
			if ( in_array( 'speaker', (array) $event['roles'], true ) ) {
				$n++;
			}
		}

		return $n;
	}

	/**
	 * Events the person organized.
	 *
	 * @return int
	 */
	public function organized() {
		$n = 0;

		foreach ( $this->photo['events'] as $event ) {
			if ( in_array( 'organizer', (array) $event['roles'], true ) ) {
				$n++;
			}
		}

		return $n;
	}

	/**
	 * Short name for a WordCamp stamp: no year, nothing after the first comma
	 * ("WordCamp Bilbao, Bizkaia, Spain 2024" → "WordCamp Bilbao").
	 *
	 * @param string $name Event name.
	 * @return string
	 */
	public function stamp_name( $name ) {
		$name = preg_replace( '/\s*\b(?:19|20)\d{2}\b\.?/', '', (string) $name );
		$name = trim( (string) strtok( $name, ',' ) );

		return '' !== $name ? $name : (string) $name;
	}

	/**
	 * Group of a meetup row ("Talk title with Group" → "Group").
	 *
	 * @param string $name Event name.
	 * @return string
	 */
	public function meetup_group( $name ) {
		return preg_match( '/\swith\s+(.+)$/u', (string) $name, $m ) ? trim( $m[1] ) : (string) $name;
	}

	/**
	 * Upper case that keeps accents.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * Percentage label of a team.
	 *
	 * @param int $pct Percentage.
	 * @return string
	 */
	public function pct( $pct ) {
		/* translators: %s: percentage number */
		return (int) $pct < 1 ? __( '<1%', 'contributor-resume' ) : sprintf( __( '%s%%', 'contributor-resume' ), number_format_i18n( (int) $pct ) );
	}

	/**
	 * Stamp ink colours (CSS custom properties of the passport).
	 *
	 * @param int $i Index.
	 * @return string
	 */
	public function ink( $i ) {
		$inks = array( 'blue', 'red', 'green', 'amber', 'violet' );

		return 'var(--cvy-s-' . $inks[ absint( $i ) % count( $inks ) ] . ')';
	}

	/**
	 * Team colours (hex, also used by the images).
	 *
	 * @param int $i Index.
	 * @return string
	 */
	public static function team_color( $i ) {
		$colors = array( '#3858e9', '#e65054', '#00a32a', '#f0b849', '#9b5de5', '#4ab8c1' );

		return $colors[ absint( $i ) % count( $colors ) ];
	}

	/**
	 * A URL for a CSS url('…') inside a style attribute. esc_url() keeps «'»,
	 * «(» and «)», and the browser decodes the attribute before reading the
	 * CSS, so a quote in the avatar address would close the string and add
	 * rules to the element. Those characters go percent-encoded, and so does
	 * «;», which wp_kses_post() reads as the end of a declaration even inside
	 * a string; the result is printed with esc_attr().
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function css_url( $url ) {
		return str_replace( array( "'", '"', '(', ')', '\\', '[', ']', ';' ), array( '%27', '%22', '%28', '%29', '%5C', '%5B', '%5D', '%3B' ), esc_url_raw( (string) $url ) );
	}

	/**
	 * Machine-readable zone of the identity page, two lines of 44.
	 *
	 * @return string[]
	 */
	public function mrz() {
		$p     = $this->photo['person'];
		$line1 = 'P<WPORG' . self::mrz_text( $p['last'] ) . '<<' . self::mrz_text( $p['first'] );
		$line2 = self::mrz_text( $p['username'] ) . '<' . (int) $this->photo['year'];

		foreach ( array_slice( $this->photo['teams'], 0, 4 ) as $team ) {
			$line2 .= '<' . substr( self::mrz_text( $team['team'] ), 0, 3 ) . str_pad( (string) min( 99, (int) $team['pct'] ), 2, '0', STR_PAD_LEFT );
		}

		return array(
			substr( str_pad( $line1, 44, '<' ), 0, 44 ),
			substr( str_pad( $line2, 44, '<' ), 0, 44 ),
		);
	}

	/**
	 * Text in MRZ alphabet: A-Z, 0-9 and «<».
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function mrz_text( $text ) {
		$text = strtoupper( remove_accents( (string) $text ) );

		return trim( (string) preg_replace( '/[^A-Z0-9]+/', '<', $text ), '<' );
	}

	/**
	 * One line about the year ("A year with 2,075 contributions, 10 new
	 * plugins and credits in WordPress 7.0 and 7.1."). Plain text.
	 *
	 * @return string
	 */
	public function claim() {
		$p     = $this->photo;
		$parts = array();

		if ( $this->has( 'contrib' ) ) {
			/* translators: %s: number of contributions */
			$parts[] = sprintf( _n( '%s contribution', '%s contributions', $p['contrib']['total'], 'contributor-resume' ), $this->num( $p['contrib']['total'] ) );
		}

		if ( $this->has( 'strings' ) && $p['strings']['translated'] > 0 ) {
			/* translators: %s: number of strings */
			$parts[] = sprintf( _n( '%s string translated', '%s strings translated', $p['strings']['translated'], 'contributor-resume' ), $this->num( $p['strings']['translated'] ) );
		}

		if ( $this->has( 'events' ) && $this->talks() > 0 ) {
			/* translators: %s: number of talks */
			$parts[] = sprintf( _n( '%s talk', '%s talks', $this->talks(), 'contributor-resume' ), $this->num( $this->talks() ) );
		}

		if ( $this->has( 'plugins' ) ) {
			/* translators: %s: number of plugins */
			$parts[] = sprintf( _n( '%s new plugin', '%s new plugins', count( $p['plugins'] ), 'contributor-resume' ), $this->num( count( $p['plugins'] ) ) );
		}

		if ( $this->has( 'themes' ) ) {
			/* translators: %s: number of themes */
			$parts[] = sprintf( _n( '%s new theme', '%s new themes', count( $p['themes'] ), 'contributor-resume' ), $this->num( count( $p['themes'] ) ) );
		}

		if ( $this->has( 'credits' ) ) {
			$versions = array();
			foreach ( $p['credits'] as $version ) {
				$versions[] = 'WordPress ' . $version;
			}
			/* translators: %l: list of WordPress versions */
			$parts[] = wp_sprintf( __( 'credits in %l', 'contributor-resume' ), $versions );
		}

		if ( ! $parts ) {
			return '';
		}

		/* translators: %l: list of achievements, e.g. "2,075 contributions, 10 new plugins and credits in WordPress 7.0" */
		return wp_sprintf( __( 'A year with %l.', 'contributor-resume' ), array_slice( $parts, 0, 4 ) );
	}

	/**
	 * Monthly bars: height of each month in percent of the best one, and the
	 * month still in progress (striped).
	 *
	 * @return array ['heights' => float[12], 'partial' => int index or -1]
	 */
	public function bars() {
		$months  = isset( $this->photo['downloads']['months'] ) ? array_map( 'absint', (array) $this->photo['downloads']['months'] ) : array_fill( 0, 12, 0 );
		$max     = max( 1, max( $months ) );
		$heights = array();

		foreach ( $months as $n ) {
			$heights[] = round( 100 * $n / $max, 1 );
		}

		$partial = -1;
		if ( ! empty( $this->photo['until'] ) ) {
			$partial = (int) substr( (string) $this->photo['until'], 5, 2 ) - 1;
		}

		return array(
			'heights' => $heights,
			'partial' => $partial,
		);
	}
}
