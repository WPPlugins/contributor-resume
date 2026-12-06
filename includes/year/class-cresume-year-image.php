<?php
/**
 * Year in review: images to share (GD).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the year in three images, on the server and with the fonts bundled
 * in assets/year/fonts, so the result is the same on every site:
 *
 * - passport: the passport open on the data page, 1200×630 (link previews);
 * - impact:   the big figures, 1200×630;
 * - story:    the big figures, 1080×1920 (stories).
 *
 * Every text comes from the photo and is drawn as pixels: nothing here is
 * HTML. The images follow «What shows».
 */
class Cresume_Year_Image {

	/**
	 * Image being drawn.
	 *
	 * @var resource|GdImage|null
	 */
	private $im = null;

	/**
	 * Photo.
	 *
	 * @var array
	 */
	private $photo;

	/**
	 * View helpers.
	 *
	 * @var Cresume_Year_View
	 */
	private $view;

	/**
	 * Address printed on the image (no scheme).
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Seed of the ink wear (same image for the same photo).
	 *
	 * @var int
	 */
	private $seed = 1;

	/**
	 * Kinds of image.
	 *
	 * @return string[]
	 */
	public static function kinds() {
		return array( 'passport', 'impact', 'story' );
	}

	/**
	 * Whether this server can draw them (GD with FreeType).
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'imagecreatetruecolor' )
			&& function_exists( 'imagettftext' )
			&& function_exists( 'imagettfbbox' )
			&& function_exists( 'imagepng' )
			&& function_exists( 'imagerotate' )
			&& function_exists( 'imagecopyresampled' );
	}

	/**
	 * Size of a kind.
	 *
	 * @param string $kind Kind.
	 * @return int[] [width, height]
	 */
	public static function size( $kind ) {
		return 'story' === $kind ? array( 1080, 1920 ) : array( 1200, 630 );
	}

	/**
	 * File name of a download.
	 *
	 * @param int    $year Year.
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function filename( $year, $kind ) {
		$kind = in_array( $kind, self::kinds(), true ) ? $kind : 'passport';

		return sanitize_file_name( sprintf( 'my-%d-in-wordpress-%s.png', absint( $year ), $kind ) );
	}

	/**
	 * Address to print: the post when there is one, otherwise the site.
	 *
	 * @param int $post_id Post ID or 0.
	 * @return string
	 */
	public static function display_url( $post_id = 0 ) {
		$url = $post_id && 'publish' === get_post_status( $post_id ) ? get_permalink( $post_id ) : home_url( '/' );
		$url = (string) preg_replace( '#^https?://#i', '', (string) $url );

		return untrailingslashit( $url );
	}

	/**
	 * PNG bytes of a photo, or '' when GD cannot draw it.
	 *
	 * @param array  $photo Photo.
	 * @param string $kind  passport|impact|story.
	 * @param array  $show  «What shows».
	 * @param string $url   Address to print (no scheme).
	 * @return string
	 */
	public static function png( array $photo, $kind, array $show, $url = '' ) {
		if ( ! self::available() ) {
			return '';
		}

		$kind = in_array( $kind, self::kinds(), true ) ? $kind : 'passport';
		$on   = array();

		foreach ( Cresume_Year::show_keys() as $key ) {
			$on[ $key ] = ! empty( $show[ $key ] );
		}

		$image        = new self();
		$image->photo = $photo;
		$image->view  = new Cresume_Year_View( $photo, $on );
		$image->url   = '' !== $url ? (string) $url : self::display_url();
		$image->seed  = absint( crc32( $kind . '|' . $photo['username'] . '|' . $photo['year'] ) ) | 1;

		return $image->draw( $kind );
	}

	/**
	 * Draw an image of a year into the media library.
	 *
	 * @param int    $year    Year.
	 * @param string $kind    passport|impact|story.
	 * @param int    $post_id Parent post (0 for none).
	 * @return int Attachment ID, 0 on failure.
	 */
	public static function attach( $year, $kind, $post_id = 0 ) {
		$username = Cresume_Year::username();
		$photo    = '' !== $username ? Cresume_Year_Photo::get( absint( $year ), $username ) : null;

		if ( ! $photo ) {
			return 0;
		}

		$settings = Cresume_Year::all();
		$bytes    = self::png( $photo, $kind, $settings['show'], self::display_url( $post_id ) );

		if ( '' === $bytes ) {
			return 0;
		}

		$upload = wp_upload_bits( self::filename( $year, $kind ), null, $bytes );

		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => wp_strip_all_tags( Cresume_Year::title_for( $year ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			absint( $post_id ),
			true
		);

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			wp_delete_file( $upload['file'] );
			return 0;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_strip_all_tags( self::alt( $photo ) ) );

		return (int) $attachment_id;
	}

	/**
	 * Alternative text of the images.
	 *
	 * @param array $photo Photo.
	 * @return string
	 */
	public static function alt( array $photo ) {
		return sprintf(
			/* translators: 1: person name, 2: year */
			__( 'Year in review of %1$s on WordPress.org, %2$d', 'contributor-resume' ),
			$photo['person']['name'],
			(int) $photo['year']
		);
	}

	/**
	 * Draw a kind.
	 *
	 * @param string $kind Kind.
	 * @return string PNG bytes.
	 */
	private function draw( $kind ) {
		list( $w, $h ) = self::size( $kind );

		$this->im = imagecreatetruecolor( $w, $h );

		if ( ! $this->im ) {
			return '';
		}

		imagealphablending( $this->im, true );

		if ( 'passport' === $kind ) {
			$this->draw_passport();
		} elseif ( 'story' === $kind ) {
			$this->draw_story();
		} else {
			$this->draw_impact();
		}

		ob_start();
		imagepng( $this->im, null, 6 );
		$bytes = (string) ob_get_clean();

		self::destroy( $this->im );
		$this->im = null;

		return $bytes;
	}

	/*
	 * ---------------------------------------------------------------------
	 * The three images.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Impact, 1200×630.
	 */
	private function draw_impact() {
		$im = $this->im;

		// radial-gradient(120% 140% at 100% 0%, #2b3fa8 0%, #10131b 55%).
		$this->radial( $im, 1200, 0, 1440, 882, array( array( 0, '#2b3fa8' ), array( 0.55, '#10131b' ), array( 1, '#10131b' ) ) );

		$p    = $this->photo;
		$left = 72;
		$colw = 528;

		$who = $p['person']['name'] . ', @' . $p['person']['username'];
		$px  = $this->fit( $who, 'sans', 31, $colw, 18 );
		$this->text( $im, $left, 60 + $px, $px, 'sans', '#c9d3ff', $who );

		$year = (string) (int) $p['year'];
		$this->text( $im, $left - 6, 285, 180, 'sans-bold', '#ffffff', $year, 1, 0, -7 );

		$tag = __( 'my year in WordPress', 'contributor-resume' );
		$px  = $this->fit( $tag, 'sans', 31, $colw, 18 );
		$this->text( $im, $left, 345, $px, 'sans', '#9aa3b8', $tag );

		$rows = array_slice( $this->figures(), 0, 4 );
		$x    = 72 + 528 + 48;
		$colw = 1200 - 72 - $x;
		$step = 65 + 31 + 22;
		$y    = (int) round( ( 630 - count( $rows ) * $step + 22 ) / 2 );

		foreach ( $rows as $row ) {
			$px = $this->fit( $row['value'], 'sans-bold', 65, $colw, 30 );
			$this->text( $im, $x, $y + 54, $px, 'sans-bold', '#ffffff', $row['value'] );
			$lp = $this->fit( $row['label'], 'sans', 31, $colw, 16 );
			$this->text( $im, $x, $y + 54 + 36, $lp, 'sans', '#c9d3ff', $row['label'] );
			$y += $step;
		}
	}

	/**
	 * Impact for stories, 1080×1920.
	 */
	private function draw_story() {
		$im = $this->im;

		// linear-gradient(180deg, #10131b 0%, #1b2450 55%, #3858e9 130%).
		for ( $y = 0; $y < 1920; $y++ ) {
			$t = $y / 1920;
			imageline( $im, 0, $y, 1079, $y, $this->color( $im, $this->stop( array( array( 0, '#10131b' ), array( 0.55, '#1b2450' ), array( 1.3, '#3858e9' ) ), $t ) ) );
		}

		$p    = $this->photo;
		$left = 86;
		$colw = 1080 - 2 * $left;

		$who = '@' . $p['person']['username'];
		$px  = $this->fit( $who, 'sans', 54, $colw, 28 );
		$this->text( $im, $left, 97 + $px, $px, 'sans', '#c9d3ff', $who );

		$this->text( $im, $left - 10, 97 + 54 + 32 + 290, 324, 'sans-bold', '#ffffff', (string) (int) $p['year'], 1, 0, -13 );

		$y = 97 + 54 + 32 + 324 + 65;

		foreach ( array_slice( $this->figures(), 0, 4 ) as $row ) {
			$px = $this->fit( $row['value'], 'sans-bold', 119, $colw, 50 );
			$this->text( $im, $left, $y + 100, $px, 'sans-bold', '#ffffff', $row['value'] );
			$lp = $this->fit( $row['label'], 'sans', 54, $colw, 26 );
			$this->text( $im, $left, $y + 100 + 62, $lp, 'sans', '#c9d3ff', $row['label'] );
			$y += 119 + 54 + 54;
		}

		if ( '' !== $this->url ) {
			$px = $this->fit( $this->url, 'sans', 45, $colw, 22 );
			$this->text( $im, $left, 1920 - 97, $px, 'sans', '#9aa3b8', $this->url );
		}
	}

	/**
	 * The passport open on the data page, 1200×630.
	 */
	private function draw_passport() {
		$im = $this->im;

		// radial-gradient(80% 95% at 45% 40%, #3b4558 0%, #232a36 55%, #161a22 100%).
		$this->radial( $im, 540, 252, 960, 598, array( array( 0, '#3b4558' ), array( 0.55, '#232a36' ), array( 1, '#161a22' ) ) );

		$pw     = 456;
		$ph     = 540;
		$margin = 44;
		$book   = $this->canvas( 2 * $pw + 2 * $margin, $ph + 2 * $margin );

		// drop-shadow(0 1.6cqw 2.2cqw rgba(0, 0, 0, .55)).
		$this->soft_shadow( $book, $margin, $margin + 19, 2 * $pw, $ph, 0.7 );

		$data  = $this->page_data( $pw, $ph );
		$visas = $this->page_visas( $pw, $ph );

		imagecopy( $book, $data, $margin, $margin, 0, 0, $pw, $ph );
		imagecopy( $book, $visas, $margin + $pw, $margin, 0, 0, $pw, $ph );
		self::destroy( $data );
		self::destroy( $visas );

		// rotate(-2.5deg) translateX(-2cqw).
		$rotated = imagerotate( $book, 2.5, $this->color( $book, '#000000', 0 ) );
		self::destroy( $book );

		if ( $rotated ) {
			imagesavealpha( $rotated, true );
			$rw = imagesx( $rotated );
			$rh = imagesy( $rotated );
			imagecopy( $im, $rotated, (int) round( ( 1200 - $rw ) / 2 ) - 24, (int) round( ( 630 - $rh ) / 2 ), 0, 0, $rw, $rh );
			self::destroy( $rotated );
		}

		if ( '' !== $this->url ) {
			$px = $this->fit( $this->url, 'sans', 18, 560, 12 );
			$this->text( $im, 1200 - 29 - $this->width( $this->url, 'sans', $px ), 630 - 22, $px, 'sans', '#aab3c5', $this->url );
		}
	}

	/**
	 * Data page of the passport.
	 *
	 * @param int $w Width.
	 * @param int $h Height.
	 * @return resource|GdImage
	 */
	private function page_data( $w, $h ) {
		$page = $this->paper( $w, $h );
		$p    = $this->photo['person'];
		$v    = $this->view;
		$pad  = 26;
		$ink  = '#1f2a44';
		$soft = '#5a6878';

		// Header: emblem and two labels.
		$emblem = $this->emblem( 43, '#9c7a2e' );
		if ( $emblem ) {
			imagecopy( $page, $emblem, $pad, $pad, 0, 0, 43, 43 );
			self::destroy( $emblem );
		}

		$left_label  = $v->upper( __( 'WordPress community', 'contributor-resume' ) );
		$right_label = $v->upper( __( 'Contribution passport', 'contributor-resume' ) );
		$room        = $w - 2 * $pad - 43 - 11 - 12;
		$px          = 12.6;

		while ( $px > 8 && ( $this->width( $left_label, 'sans', $px, $px * 0.14 ) + $this->width( $right_label, 'sans', $px, $px * 0.14 ) ) > $room ) {
			$px -= 0.4;
		}

		$this->text( $page, $pad + 43 + 11, $pad + 26, $px, 'sans', $soft, $left_label, 1, 0, $px * 0.14 );
		$this->text( $page, $w - $pad - $this->width( $right_label, 'sans', $px, $px * 0.14 ), $pad + 26, $px, 'sans', $soft, $right_label, 1, 0, $px * 0.14 );
		$this->hline( $page, $pad, $w - $pad, $pad + 43 + 10, $ink, 0.2 );

		// Body.
		$top    = $pad + 43 + 10 + 22;
		$fields = $pad;

		if ( $v->has( 'photo' ) ) {
			$this->portrait( $page, $pad, $top, 126, 168, 1 );
			$fields = $pad + 126 + 22;
		}

		$room = $w - $pad - $fields;
		$rows = array();

		if ( '' !== $p['last'] ) {
			$rows[] = array( __( 'Surname', 'contributor-resume' ), $v->upper( $p['last'] ), 23.4 );
		}

		$rows[] = array( __( 'Given name', 'contributor-resume' ), $v->upper( $p['first'] ), 23.4 );
		$rows[] = array( __( 'WordPress.org username', 'contributor-resume' ), $p['username'], 23.4 );
		$rows[] = array( __( 'Year', 'contributor-resume' ), (string) (int) $this->photo['year'], 55 );

		$y = $top;

		foreach ( $rows as $row ) {
			$this->text( $page, $fields, $y + 10, 12, 'sans', $soft, $row[0] );
			$px = $this->fit( $row[1], 'serif-bold', $row[2], $room, 13 );

			if ( 55 === $row[2] ) {
				$this->text( $page, $fields, $y + 13 + 46, $px, 'serif-bold', $ink, $row[1] );
				$y += 13 + 52 + 10;
			} else {
				$this->text( $page, $fields, $y + 13 + 22, $px, 'serif-bold', $ink, $row[1], 1, 0, $px * 0.02 );
				$y += 13 + 29 + 10;
			}
		}

		$bottom = max( $y - 10, $v->has( 'photo' ) ? $top + 168 : 0 );

		if ( $v->has( 'photo' ) ) {
			$this->portrait( $page, $w - $pad - 55, $bottom - 73, 55, 73, 0.22 );
		}

		// Machine-readable zone.
		$mrz_h = 56;
		$mrz_y = $h - 17 - $mrz_h;
		$this->rounded( $page, 17, $mrz_y, $w - 17, $mrz_y + $mrz_h, 4, $this->color( $page, '#ffffff', 0.45 ) );
		$pitch = ( $w - 34 - 17 ) / 44;

		foreach ( $v->mrz() as $i => $line ) {
			$this->mono( $page, 17 + 8.5, $mrz_y + 8 + 17 + $i * 22, 14, $pitch, '#2c3446', $line );
		}

		// Signature.
		if ( $v->has( 'signature' ) ) {
			$baseline = min( $bottom + 19 + 30, $mrz_y - 12 );
			$px       = $this->fit( $p['name'], 'hand', 35, $w - 2 * $pad - 20, 20 );
			$this->text( $page, $pad, $baseline, $px, 'hand', '#22316b', $p['name'], 1, 3 );
		}

		// Holographic sheen over the data page.
		$this->band( $page, $w, $h, 118, '#ffffff', array( array( 0.34, 0 ), array( 0.47, 0.38 ), array( 0.6, 0 ) ) );

		// Gutter shadow on the right edge.
		for ( $i = 0; $i < 31; $i++ ) {
			imageline( $page, $w - 31 + $i, 0, $w - 31 + $i, $h, $this->color( $page, '#000000', 0.18 * ( $i / 30 ) ) );
		}

		$this->round_corners( $page, 12, 2, 2, 12 );

		return $page;
	}

	/**
	 * Visas page of the passport.
	 *
	 * @param int $w Width.
	 * @param int $h Height.
	 * @return resource|GdImage
	 */
	private function page_visas( $w, $h ) {
		$page = $this->paper( $w, $h );
		$v    = $this->view;
		$pad  = 26;
		$soft = '#5a6878';

		$label = $v->upper( __( 'Visas granted', 'contributor-resume' ) );
		$year  = (string) (int) $this->photo['year'];
		$this->text( $page, $pad, $pad + 13, 12.6, 'sans', $soft, $label, 1, 0, 1.8 );
		$this->text( $page, $w - $pad - $this->width( $year, 'sans', 12.6, 1.8 ), $pad + 13, 12.6, 'sans', $soft, $year, 1, 0, 1.8 );
		$this->hline( $page, $pad, $w - $pad, $pad + 13 + 10, '#1f2a44', 0.2 );

		$stamps = array_slice( $this->stamps(), 0, 4 );
		$inks   = array( array( '#2747c9', -8 ), array( '#bf3a2b', 6 ), array( '#6a3fae', -6 ), array( '#1d7a4b', 10 ) );
		$cells  = array( array( 126, 170 ), array( 331, 170 ), array( 126, 365 ), array( 331, 365 ) );

		if ( count( $stamps ) <= 2 ) {
			$cells = array( array( 228, 170 ), array( 228, 365 ) );
		}

		foreach ( $stamps as $i => $stamp ) {
			$this->stamp( $page, $stamp, $cells[ $i ][0], $cells[ $i ][1], $inks[ $i ][0], $inks[ $i ][1] );
		}

		// Gutter shadow on the left edge.
		for ( $i = 0; $i < 31; $i++ ) {
			imageline( $page, $i, 0, $i, $h, $this->color( $page, '#000000', 0.18 * ( ( 30 - $i ) / 30 ) ) );
		}

		$this->round_corners( $page, 2, 12, 12, 2 );

		return $page;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Content.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Big figures of the impact images, in order of preference.
	 *
	 * @return array[] ['value', 'label']
	 */
	private function figures() {
		$p   = $this->photo;
		$v   = $this->view;
		$out = array();

		if ( $v->has( 'contrib' ) ) {
			$n     = (int) $p['contrib']['total'];
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'contribution', 'contributions', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'downloads' ) ) {
			$n     = (int) $p['downloads']['total'];
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'download of my plugins and themes', 'downloads of my plugins and themes', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'plugins' ) ) {
			$n     = count( $p['plugins'] );
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'new plugin', 'new plugins', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'themes' ) ) {
			$n     = count( $p['themes'] );
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'new theme', 'new themes', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'events' ) ) {
			$talks = $v->talks();
			$n     = $talks > 0 ? $talks : $v->organized();
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => $talks > 0
					? _n( 'talk at WordCamps and meetups', 'talks at WordCamps and meetups', $n, 'contributor-resume' )
					: _n( 'event organized', 'events organized', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'credits' ) ) {
			$out[] = array(
				'value' => wp_sprintf( '%l', $p['credits'] ),
				'label' => _n( 'credit in WordPress core', 'credits in WordPress core', count( $p['credits'] ), 'contributor-resume' ),
			);
		}

		if ( $v->has( 'badges' ) ) {
			$n     = count( $p['badges'] );
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'new badge', 'new badges', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'strings' ) ) {
			$n     = (int) $p['strings']['translated'];
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'string translated', 'strings translated', $n, 'contributor-resume' ),
			);
		}

		if ( $v->has( 'hours' ) ) {
			$n     = (int) $p['hours']['year'];
			$out[] = array(
				'value' => $v->num( $n ),
				'label' => _n( 'hour pledged', 'hours pledged', $n, 'contributor-resume' ),
			);
		}

		return $out;
	}

	/**
	 * Stamps of the visas page, in order of preference.
	 *
	 * @return array[] ['shape' => round|rect|oval, ...]
	 */
	private function stamps() {
		$p    = $this->photo;
		$v    = $this->view;
		$year = (string) (int) $p['year'];
		$out  = array();

		if ( $v->has( 'contrib' ) ) {
			$out[] = array(
				'shape'  => 'round',
				'top'    => $v->upper( __( 'Contributions', 'contributor-resume' ) ),
				'bottom' => $year,
				'value'  => $v->num( $p['contrib']['total'] ),
			);
		}

		$credits_used = false;

		if ( $v->has( 'badges' ) ) {
			$badge = $p['badges'][0];
			$out[] = array(
				'shape' => 'rect',
				'small' => $v->upper( __( 'Visa', 'contributor-resume' ) ),
				'big'   => $badge['label'],
				'foot'  => $badge['month'] ? $v->month( $badge['month'] ) . ' ' . $year : $year,
			);
		} elseif ( $v->has( 'credits' ) ) {
			$credits_used = true;
			$out[]        = array(
				'shape' => 'rect',
				'small' => $v->upper( __( 'Credit in', 'contributor-resume' ) ),
				'big'   => 'WordPress ' . wp_sprintf( '%l', $p['credits'] ),
				'foot'  => $year,
			);
		}

		if ( $v->has( 'plugins' ) ) {
			$out[] = array(
				'shape' => 'oval',
				'big'   => $v->num( count( $p['plugins'] ) ),
				'small' => $v->upper( __( 'New plugins', 'contributor-resume' ) ),
			);
		}

		if ( $v->has( 'themes' ) ) {
			$out[] = array(
				'shape' => 'oval',
				'big'   => $v->num( count( $p['themes'] ) ),
				'small' => $v->upper( __( 'New themes', 'contributor-resume' ) ),
			);
		}

		if ( $v->has( 'events' ) ) {
			$out[] = array(
				'shape'  => 'round',
				'top'    => $v->upper( __( 'Talks and events', 'contributor-resume' ) ),
				'bottom' => $year,
				'value'  => $v->num( count( $p['events'] ) ),
			);
		}

		if ( ! $credits_used && $v->has( 'credits' ) ) {
			$out[] = array(
				'shape' => 'rect',
				'small' => $v->upper( __( 'Credit in', 'contributor-resume' ) ),
				'big'   => 'WordPress ' . wp_sprintf( '%l', $p['credits'] ),
				'foot'  => $year,
			);
		}

		if ( $v->has( 'strings' ) ) {
			$out[] = array(
				'shape' => 'oval',
				'big'   => $v->num( $p['strings']['translated'] ),
				'small' => $v->upper( __( 'Strings translated', 'contributor-resume' ) ),
			);
		}

		if ( $v->has( 'hours' ) ) {
			$out[] = array(
				'shape' => 'oval',
				'big'   => $v->num( $p['hours']['year'] ),
				'small' => $v->upper( __( 'Hours pledged', 'contributor-resume' ) ),
			);
		}

		if ( $v->has( 'teams' ) ) {
			$out[] = array(
				'shape' => 'rect',
				'small' => $v->upper( __( 'Main team', 'contributor-resume' ) ),
				'big'   => $p['teams'][0]['team'],
				'foot'  => $v->pct( $p['teams'][0]['pct'] ),
			);
		}

		return $out;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Passport pieces.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Security paper: soft gradient and two guilloche patterns.
	 *
	 * @param int $w Width.
	 * @param int $h Height.
	 * @return resource|GdImage
	 */
	private function paper( $w, $h ) {
		$page = imagecreatetruecolor( $w, $h );
		imagealphablending( $page, true );
		imagesavealpha( $page, true );

		for ( $y = 0; $y < $h; $y++ ) {
			imageline( $page, 0, $y, $w - 1, $y, $this->color( $page, $this->mix( '#eef4f1', '#e5edef', $y / $h ) ) );
		}

		$green = $this->color( $page, '#206e5c', 0.09 );
		for ( $r = 12; $r < $w + $h; $r += 12 ) {
			imageellipse( $page, 0, $h, 2 * $r, 2 * $r, $green );
		}

		$blue = $this->color( $page, '#285096', 0.075 );
		for ( $r = 17; $r < $w + $h; $r += 17 ) {
			imageellipse( $page, $w, 0, 2 * $r, 2 * $r, $blue );
		}

		return $page;
	}

	/**
	 * The plugin emblem, recoloured.
	 *
	 * @param int    $size Size in px.
	 * @param string $hex  Colour.
	 * @return resource|GdImage|null
	 */
	private function emblem( $size, $hex ) {
		$file = CRESUME_DIR . 'assets/year/emblem.png';

		if ( ! is_readable( $file ) || ! function_exists( 'imagecreatefrompng' ) ) {
			return null;
		}

		$src = imagecreatefrompng( $file );

		if ( ! $src ) {
			return null;
		}

		$out = $this->canvas( $size, $size );
		imagealphablending( $out, false );
		imagecopyresampled( $out, $src, 0, 0, 0, 0, $size, $size, imagesx( $src ), imagesy( $src ) );
		self::destroy( $src );

		list( $r, $g, $b ) = $this->rgb( $hex );

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				$alpha = ( imagecolorat( $out, $x, $y ) >> 24 ) & 0x7F;

				if ( $alpha < 127 ) {
					imagesetpixel( $out, $x, $y, imagecolorallocatealpha( $out, $r, $g, $b, $alpha ) );
				}
			}
		}

		imagealphablending( $out, true );

		return $out;
	}

	/**
	 * The holder's photo in grey (or a silhouette), cropped to 3:4.
	 *
	 * @param resource|GdImage $dst     Destination.
	 * @param int              $x       Left.
	 * @param int              $y       Top.
	 * @param int              $w       Width.
	 * @param int              $h       Height.
	 * @param float            $opacity Opacity.
	 */
	private function portrait( $dst, $x, $y, $w, $h, $opacity ) {
		$face = $this->avatar();

		if ( ! $face ) {
			$face = $this->canvas( 60, 80 );
			imagefilledrectangle( $face, 0, 0, 59, 79, $this->color( $face, '#e3e8ee' ) );
			imagefilledellipse( $face, 30, 31, 26, 26, $this->color( $face, '#8e99a8' ) );
			imagefilledellipse( $face, 30, 80, 50, 54, $this->color( $face, '#8e99a8' ) );
		}

		$sw = imagesx( $face );
		$sh = imagesy( $face );

		// Cover crop to w:h.
		$ratio = $w / $h;
		$cw    = $sw;
		$ch    = (int) round( $sw / $ratio );

		if ( $ch > $sh ) {
			$ch = $sh;
			$cw = (int) round( $sh * $ratio );
		}

		$tile = $this->canvas( $w, $h );
		imagealphablending( $tile, false );
		imagecopyresampled( $tile, $face, 0, 0, (int) floor( ( $sw - $cw ) / 2 ), (int) floor( ( $sh - $ch ) / 2 ), $w, $h, $cw, $ch );
		self::destroy( $face );
		imagefilter( $tile, IMG_FILTER_GRAYSCALE );
		$this->round_corners( $tile, 4, 4, 4, 4 );

		if ( $opacity < 1 ) {
			imagecopymerge( $dst, $tile, $x, $y, 0, 0, $w, $h, (int) round( 100 * $opacity ) );
		} else {
			imagecopy( $dst, $tile, $x, $y, 0, 0, $w, $h );
		}

		self::destroy( $tile );
	}

	/**
	 * The Gravatar of the photo, fetched once per drawing. Only Gravatar and
	 * WordPress.com hosts are asked.
	 *
	 * @return resource|GdImage|null
	 */
	private function avatar() {
		static $cache = array();

		$url = isset( $this->photo['person']['avatar'] ) ? (string) $this->photo['person']['avatar'] : '';

		if ( '' === $url || ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( ! preg_match( '/(^|\.)(gravatar\.com|wp\.com)$/', $host ) ) {
			return null;
		}

		$url = add_query_arg( 's', 336, $url );

		if ( ! array_key_exists( $url, $cache ) ) {
			$response      = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 8,
					'limit_response_size' => 1048576,
				)
			);
			$cache[ $url ] = ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) ? (string) wp_remote_retrieve_body( $response ) : '';
		}

		if ( '' === $cache[ $url ] ) {
			return null;
		}

		$img = @imagecreatefromstring( $cache[ $url ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image only means no photo.

		if ( ! $img ) {
			return null;
		}

		if ( function_exists( 'imageistruecolor' ) && ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}

		return $img;
	}

	/**
	 * One stamp, rotated and worn, centred on (cx, cy).
	 *
	 * @param resource|GdImage $page  Page.
	 * @param array            $stamp Stamp.
	 * @param int              $cx    Centre x.
	 * @param int              $cy    Centre y.
	 * @param string           $ink   Colour.
	 * @param int              $deg   CSS rotation (clockwise degrees).
	 */
	private function stamp( $page, array $stamp, $cx, $cy, $ink, $deg ) {
		if ( 'round' === $stamp['shape'] ) {
			$art = $this->stamp_round( $stamp, $ink );
		} elseif ( 'oval' === $stamp['shape'] ) {
			$art = $this->stamp_oval( $stamp, $ink );
		} else {
			$art = $this->stamp_rect( $stamp, $ink );
		}

		$this->wear( $art );

		$rotated = imagerotate( $art, -$deg, $this->color( $art, '#000000', 0 ) );
		self::destroy( $art );

		if ( ! $rotated ) {
			return;
		}

		imagesavealpha( $rotated, true );
		$rw = imagesx( $rotated );
		$rh = imagesy( $rotated );
		imagecopy( $page, $rotated, (int) round( $cx - $rw / 2 ), (int) round( $cy - $rh / 2 ), 0, 0, $rw, $rh );
		self::destroy( $rotated );
	}

	/**
	 * Round stamp (180 px): two rings, text along the top and the bottom,
	 * figure in the middle.
	 *
	 * @param array  $stamp Stamp.
	 * @param string $ink   Colour.
	 * @return resource|GdImage
	 */
	private function stamp_round( array $stamp, $ink ) {
		$size = 184;
		$c    = $size / 2;
		$art  = $this->canvas( $size, $size );
		$col  = $this->color( $art, $ink );

		$this->ring( $art, $c, $c, 84, 4.5, $col );
		$this->ring( $art, $c, $c, 55.5, 2.1, $col );
		imagefilledellipse( $art, (int) round( $c - 72 ), (int) $c, 6, 6, $col );
		imagefilledellipse( $art, (int) round( $c + 72 ), (int) $c, 6, 6, $col );

		$this->arc_text( $art, $c, $c, 66, $stamp['top'], 14, 1.2, $ink, true, 150 );
		$this->arc_text( $art, $c, $c, 70.5, $stamp['bottom'], 12, 3, $ink, false, 100 );

		$value = (string) $stamp['value'];
		$px    = $this->fit( $value, 'sans-bold', $this->view->length( $value ) <= 2 ? 51 : 31, 96, 14 );
		$box   = $this->box( $value, 'sans-bold', $px );
		$this->text( $art, $c - $box['w'] / 2 - $box['x'], $c + $box['h'] / 2, $px, 'sans-bold', $ink, $value );

		return $art;
	}

	/**
	 * Rectangular visa: small label, big name, small date.
	 *
	 * @param array  $stamp Stamp.
	 * @param string $ink   Colour.
	 * @return resource|GdImage
	 */
	private function stamp_rect( array $stamp, $ink ) {
		$big   = (string) $stamp['big'];
		$px    = $this->fit( $big, 'sans-bold', 24, 176, 13 );
		$inner = max( $this->width( $big, 'sans-bold', $px ), $this->width( $stamp['small'], 'sans', 12, 1.8 ), $this->width( $stamp['foot'], 'sans', 12 ) );
		$w     = (int) ceil( $inner + 2 * 12 + 2 * 5.4 ) + 8;
		$h     = 92;
		$art   = $this->canvas( $w, $h );
		$col   = $this->color( $art, $ink );

		$this->rounded( $art, 4, 4, $w - 5, $h - 5, 8, $col );
		imagealphablending( $art, false );
		$this->rounded( $art, 9, 9, $w - 10, $h - 10, 4, $this->color( $art, '#000000', 0 ) );
		imagealphablending( $art, true );

		$cx = $w / 2;
		$this->text( $art, $cx - $this->width( $stamp['small'], 'sans', 12, 1.8 ) / 2, 31, 12, 'sans', $ink, $stamp['small'], 1, 0, 1.8 );
		$this->text( $art, $cx - $this->width( $big, 'sans-bold', $px ) / 2, 58, $px, 'sans-bold', $ink, $big );
		$this->text( $art, $cx - $this->width( $stamp['foot'], 'sans', 12 ) / 2, 76, 12, 'sans', $ink, $stamp['foot'] );

		return $art;
	}

	/**
	 * Oval stamp: big figure over a small label.
	 *
	 * @param array  $stamp Stamp.
	 * @param string $ink   Colour.
	 * @return resource|GdImage
	 */
	private function stamp_oval( array $stamp, $ink ) {
		$big   = (string) $stamp['big'];
		$small = (string) $stamp['small'];
		$px    = $this->fit( $big, 'sans-bold', 31, 150, 16 );
		$sp    = $this->fit( $small, 'sans', 13, 150, 9 );
		$inner = max( $this->width( $big, 'sans-bold', $px ), $this->width( $small, 'sans', $sp, 1.2 ) );
		$w     = (int) ceil( $inner + 2 * 26 ) + 8;
		$h     = 96;
		$art   = $this->canvas( $w, $h );
		$col   = $this->color( $art, $ink );

		imagefilledellipse( $art, (int) ( $w / 2 ), (int) ( $h / 2 ), $w - 8, $h - 8, $col );
		imagealphablending( $art, false );
		imagefilledellipse( $art, (int) ( $w / 2 ), (int) ( $h / 2 ), $w - 16, $h - 16, $this->color( $art, '#000000', 0 ) );
		imagealphablending( $art, true );

		$this->text( $art, $w / 2 - $this->width( $big, 'sans-bold', $px ) / 2, 52, $px, 'sans-bold', $ink, $big );
		$this->text( $art, $w / 2 - $this->width( $small, 'sans', $sp, 1.2 ) / 2, 70, $sp, 'sans', $ink, $small, 1, 0, 1.2 );

		return $art;
	}

	/**
	 * Wear the ink: scattered lighter specks, always the same for a photo.
	 *
	 * @param resource|GdImage $art Stamp.
	 */
	private function wear( $art ) {
		$w = imagesx( $art );
		$h = imagesy( $art );

		imagealphablending( $art, false );

		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$c     = imagecolorat( $art, $x, $y );
				$alpha = ( $c >> 24 ) & 0x7F;

				if ( 127 === $alpha ) {
					continue;
				}

				$this->seed = ( 1103515245 * $this->seed + 12345 ) & 0x7FFFFFFF;
				$roll       = $this->seed % 100;
				$fade       = $roll < 7 ? 70 : ( $roll < 30 ? 22 : 10 );
				$alpha      = min( 127, $alpha + $fade );

				imagesetpixel( $art, $x, $y, imagecolorallocatealpha( $art, ( $c >> 16 ) & 0xFF, ( $c >> 8 ) & 0xFF, $c & 0xFF, $alpha ) );
			}
		}

		imagealphablending( $art, true );
	}

	/**
	 * Text along a circle: over the top (reading clockwise) or under the
	 * bottom (reading counter-clockwise), centred.
	 *
	 * @param resource|GdImage $im      Image.
	 * @param float            $cx      Centre x.
	 * @param float            $cy      Centre y.
	 * @param float            $r       Radius of the baseline.
	 * @param string           $text    Text.
	 * @param float            $px      Font size in px.
	 * @param float            $spacing Letter spacing in px.
	 * @param string           $hex     Colour.
	 * @param bool             $top     Top (true) or bottom.
	 * @param float            $max_deg Widest arc allowed.
	 */
	private function arc_text( $im, $cx, $cy, $r, $text, $px, $spacing, $hex, $top, $max_deg ) {
		$chars = $this->chars( $text );

		if ( ! $chars ) {
			return;
		}

		// Shrink until the text fits the arc.
		do {
			$advances = array();
			$total    = 0;

			foreach ( $chars as $ch ) {
				$a          = $this->advance( $ch, 'sans-bold', $px ) + $spacing;
				$advances[] = $a;
				$total     += $a;
			}

			$total -= $spacing;
			$fits   = rad2deg( $total / $r ) <= $max_deg;

			if ( ! $fits ) {
				$px      -= 0.5;
				$spacing *= 0.9;
			}
		} while ( ! $fits && $px > 7 );

		$col = $this->color( $im, $hex );
		$pos = -$total / 2;

		foreach ( $chars as $i => $ch ) {
			$a     = $advances[ $i ];
			$theta = ( $pos + ( $a - $spacing ) / 2 ) / $r;

			if ( $top ) {
				$x  = $cx + $r * sin( $theta ) - ( $a - $spacing ) / 2 * cos( $theta );
				$y  = $cy - $r * cos( $theta ) - ( $a - $spacing ) / 2 * sin( $theta );
				$an = -rad2deg( $theta );
			} else {
				$x  = $cx + $r * sin( $theta ) - ( $a - $spacing ) / 2 * cos( $theta );
				$y  = $cy + $r * cos( $theta ) + ( $a - $spacing ) / 2 * sin( $theta );
				$an = rad2deg( $theta );
			}

			imagettftext( $im, $px * 0.75, $an, (int) round( $x ), (int) round( $y ), $col, $this->font( 'sans-bold' ), $ch );
			$pos += $a;
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Drawing helpers.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Path of a bundled font.
	 *
	 * @param string $face serif|serif-bold|sans|sans-bold|hand.
	 * @return string
	 */
	private function font( $face ) {
		$files = array(
			'serif'      => 'Lora-Regular.ttf',
			'serif-bold' => 'Lora-Bold.ttf',
			'sans'       => 'SourceSansPro-Regular.ttf',
			'sans-bold'  => 'SourceSansPro-Bold.ttf',
			'hand'       => 'Caveat-Regular.ttf',
		);

		return CRESUME_DIR . 'assets/year/fonts/' . ( isset( $files[ $face ] ) ? $files[ $face ] : $files['sans'] );
	}

	/**
	 * Characters of a UTF-8 string.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function chars( $text ) {
		$chars = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );

		return is_array( $chars ) ? $chars : array();
	}

	/**
	 * Bounding box of a text at a size in px.
	 *
	 * @param string $text Text.
	 * @param string $face Font.
	 * @param float  $px   Size.
	 * @return array ['x', 'w', 'h']
	 */
	private function box( $text, $face, $px ) {
		$b = imagettfbbox( $px * 0.75, 0, $this->font( $face ), (string) $text );

		if ( ! $b ) {
			return array(
				'x' => 0,
				'w' => 0,
				'h' => 0,
			);
		}

		return array(
			'x' => $b[0],
			'w' => $b[2] - $b[0],
			'h' => $b[1] - $b[7],
		);
	}

	/**
	 * Advance of one character.
	 *
	 * @param string $ch   Character.
	 * @param string $face Font.
	 * @param float  $px   Size.
	 * @return float
	 */
	private function advance( $ch, $face, $px ) {
		if ( ' ' === $ch ) {
			return $px * 0.25;
		}

		// The advance of «ch» is the width of «xchx» minus that of «xx».
		$with = $this->box( 'x' . $ch . 'x', $face, $px );
		$none = $this->box( 'xx', $face, $px );

		return max( 0, $with['w'] - $none['w'] );
	}

	/**
	 * Width of a text.
	 *
	 * @param string $text    Text.
	 * @param string $face    Font.
	 * @param float  $px      Size.
	 * @param float  $spacing Letter spacing.
	 * @return float
	 */
	private function width( $text, $face, $px, $spacing = 0 ) {
		if ( $spacing <= 0 ) {
			$box = $this->box( $text, $face, $px );
			return $box['w'];
		}

		$w     = 0;
		$chars = $this->chars( $text );

		foreach ( $chars as $ch ) {
			$w += $this->advance( $ch, $face, $px ) + $spacing;
		}

		return max( 0, $w - $spacing );
	}

	/**
	 * Largest size (down to $min) at which a text fits a width.
	 *
	 * @param string $text Text.
	 * @param string $face Font.
	 * @param float  $px   Preferred size.
	 * @param float  $max  Width.
	 * @param float  $min  Smallest size.
	 * @return float
	 */
	private function fit( $text, $face, $px, $max, $min ) {
		$width = $this->width( $text, $face, $px );

		if ( $width <= $max || $width <= 0 ) {
			return $px;
		}

		return max( $min, floor( $px * $max / $width * 10 ) / 10 );
	}

	/**
	 * Draw text with its baseline at y.
	 *
	 * @param resource|GdImage $im      Image.
	 * @param float            $x       Left.
	 * @param float            $y       Baseline.
	 * @param float            $px      Size in px.
	 * @param string           $face    Font.
	 * @param string           $hex     Colour.
	 * @param string           $text    Text.
	 * @param float            $opacity Opacity.
	 * @param float            $angle   Counter-clockwise degrees.
	 * @param float            $spacing Letter spacing in px (negative tightens).
	 */
	private function text( $im, $x, $y, $px, $face, $hex, $text, $opacity = 1, $angle = 0, $spacing = 0 ) {
		$text = (string) $text;

		if ( '' === $text ) {
			return;
		}

		$col  = $this->color( $im, $hex, $opacity );
		$font = $this->font( $face );

		if ( 0 == $spacing ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float zero.
			imagettftext( $im, $px * 0.75, $angle, (int) round( $x ), (int) round( $y ), $col, $font, $text );
			return;
		}

		$dx = cos( deg2rad( $angle ) );
		$dy = -sin( deg2rad( $angle ) );

		foreach ( $this->chars( $text ) as $ch ) {
			imagettftext( $im, $px * 0.75, $angle, (int) round( $x ), (int) round( $y ), $col, $font, $ch );
			$a  = $this->advance( $ch, $face, $px ) + $spacing;
			$x += $a * $dx;
			$y += $a * $dy;
		}
	}

	/**
	 * Monospaced line drawn cell by cell (the machine-readable zone).
	 *
	 * @param resource|GdImage $im    Image.
	 * @param float            $x     Left.
	 * @param float            $y     Baseline.
	 * @param float            $px    Size.
	 * @param float            $pitch Cell width.
	 * @param string           $hex   Colour.
	 * @param string           $text  ASCII text.
	 */
	private function mono( $im, $x, $y, $px, $pitch, $hex, $text ) {
		$col  = $this->color( $im, $hex );
		$font = $this->font( 'sans-bold' );
		$len  = strlen( (string) $text );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			$w  = $this->box( $ch, 'sans-bold', $px );
			imagettftext( $im, $px * 0.75, 0, (int) round( $x + $i * $pitch + ( $pitch - $w['w'] ) / 2 - $w['x'] ), (int) round( $y ), $col, $font, $ch );
		}
	}

	/**
	 * Transparent canvas.
	 *
	 * @param int $w Width.
	 * @param int $h Height.
	 * @return resource|GdImage
	 */
	private function canvas( $w, $h ) {
		$im = imagecreatetruecolor( (int) $w, (int) $h );
		imagealphablending( $im, false );
		imagefilledrectangle( $im, 0, 0, (int) $w - 1, (int) $h - 1, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
		imagealphablending( $im, true );
		imagesavealpha( $im, true );

		return $im;
	}

	/**
	 * Colour with opacity.
	 *
	 * @param resource|GdImage $im      Image.
	 * @param string           $hex     #rrggbb.
	 * @param float            $opacity 0-1.
	 * @return int
	 */
	private function color( $im, $hex, $opacity = 1 ) {
		list( $r, $g, $b ) = $this->rgb( $hex );

		return imagecolorallocatealpha( $im, $r, $g, $b, (int) round( ( 1 - max( 0, min( 1, $opacity ) ) ) * 127 ) );
	}

	/**
	 * RGB of a hex colour.
	 *
	 * @param string $hex #rrggbb.
	 * @return int[]
	 */
	private function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );

		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Mix two colours.
	 *
	 * @param string $a #rrggbb.
	 * @param string $b #rrggbb.
	 * @param float  $t 0-1.
	 * @return string
	 */
	private function mix( $a, $b, $t ) {
		$ca = $this->rgb( $a );
		$cb = $this->rgb( $b );
		$t  = max( 0, min( 1, $t ) );

		return sprintf( '#%02x%02x%02x', (int) round( $ca[0] + ( $cb[0] - $ca[0] ) * $t ), (int) round( $ca[1] + ( $cb[1] - $ca[1] ) * $t ), (int) round( $ca[2] + ( $cb[2] - $ca[2] ) * $t ) );
	}

	/**
	 * Colour of a gradient at t.
	 *
	 * @param array $stops [[t, #hex], ...] in order.
	 * @param float $t     Position.
	 * @return string
	 */
	private function stop( array $stops, $t ) {
		$prev = $stops[0];

		foreach ( $stops as $s ) {
			if ( $t <= $s[0] ) {
				return $s[0] === $prev[0] ? $s[1] : $this->mix( $prev[1], $s[1], ( $t - $prev[0] ) / ( $s[0] - $prev[0] ) );
			}
			$prev = $s;
		}

		return $prev[1];
	}

	/**
	 * Radial gradient filling the image (concentric ellipses).
	 *
	 * @param resource|GdImage $im    Image.
	 * @param float            $cx    Centre x.
	 * @param float            $cy    Centre y.
	 * @param float            $rx    Horizontal radius (100%).
	 * @param float            $ry    Vertical radius (100%).
	 * @param array            $stops [[t, #hex], ...].
	 */
	private function radial( $im, $cx, $cy, $rx, $ry, array $stops ) {
		$w = imagesx( $im );
		$h = imagesy( $im );

		imagefilledrectangle( $im, 0, 0, $w - 1, $h - 1, $this->color( $im, $this->stop( $stops, 1 ) ) );

		$steps = 160;

		for ( $i = $steps; $i > 0; $i-- ) {
			$t = $i / $steps;
			imagefilledellipse( $im, (int) round( $cx ), (int) round( $cy ), (int) round( 2 * $rx * $t ), (int) round( 2 * $ry * $t ), $this->color( $im, $this->stop( $stops, $t ) ) );
		}
	}

	/**
	 * Linear band of a colour across an image (CSS angle), drawn as strips.
	 *
	 * @param resource|GdImage $im    Image.
	 * @param int              $w     Width.
	 * @param int              $h     Height.
	 * @param float            $deg   CSS gradient angle.
	 * @param string           $hex   Colour.
	 * @param array            $stops [[t, opacity], ...] in order.
	 */
	private function band( $im, $w, $h, $deg, $hex, array $stops ) {
		$dx  = sin( deg2rad( $deg ) );
		$dy  = -cos( deg2rad( $deg ) );
		$len = abs( $w * $dx ) + abs( $h * $dy );
		$cx  = $w / 2;
		$cy  = $h / 2;
		$px  = -$dy;
		$py  = $dx;
		$far = $w + $h;

		$from = $stops[0][0];
		$to   = $stops[ count( $stops ) - 1 ][0];

		for ( $s = $from * $len; $s < $to * $len; $s += 2 ) {
			$t       = $s / $len;
			$opacity = 0;
			$prev    = $stops[0];

			foreach ( $stops as $stop ) {
				if ( $t <= $stop[0] ) {
					$opacity = $prev[1] + ( $stop[1] - $prev[1] ) * ( $stop[0] === $prev[0] ? 0 : ( $t - $prev[0] ) / ( $stop[0] - $prev[0] ) );
					break;
				}
				$prev = $stop;
			}

			if ( $opacity <= 0.005 ) {
				continue;
			}

			$o1 = ( $t - 0.5 ) * $len;
			$o2 = $o1 + 2;
			$x1 = $cx + $dx * $o1;
			$y1 = $cy + $dy * $o1;
			$x2 = $cx + $dx * $o2;
			$y2 = $cy + $dy * $o2;

			$points = array(
				(int) round( $x1 - $px * $far ),
				(int) round( $y1 - $py * $far ),
				(int) round( $x1 + $px * $far ),
				(int) round( $y1 + $py * $far ),
				(int) round( $x2 + $px * $far ),
				(int) round( $y2 + $py * $far ),
				(int) round( $x2 - $px * $far ),
				(int) round( $y2 - $py * $far ),
			);

			self::polygon( $im, $points, $this->color( $im, $hex, $opacity ) );
		}
	}

	/**
	 * Filled polygon (the signature changed in PHP 8).
	 *
	 * @param resource|GdImage $im     Image.
	 * @param int[]            $points Points.
	 * @param int              $color  Colour.
	 */
	private static function polygon( $im, array $points, $color ) {
		if ( PHP_VERSION_ID >= 80000 ) {
			imagefilledpolygon( $im, $points, $color );
		} else {
			imagefilledpolygon( $im, $points, (int) ( count( $points ) / 2 ), $color );
		}
	}

	/**
	 * Horizontal hairline.
	 *
	 * @param resource|GdImage $im      Image.
	 * @param int              $x1      From.
	 * @param int              $x2      To.
	 * @param int              $y       Y.
	 * @param string           $hex     Colour.
	 * @param float            $opacity Opacity.
	 */
	private function hline( $im, $x1, $x2, $y, $hex, $opacity ) {
		imageline( $im, (int) $x1, (int) $y, (int) $x2, (int) $y, $this->color( $im, $hex, $opacity ) );
	}

	/**
	 * Filled rounded rectangle.
	 *
	 * @param resource|GdImage $im    Image.
	 * @param float            $x1    Left.
	 * @param float            $y1    Top.
	 * @param float            $x2    Right.
	 * @param float            $y2    Bottom.
	 * @param float            $r     Radius.
	 * @param int              $color Colour.
	 */
	private function rounded( $im, $x1, $y1, $x2, $y2, $r, $color ) {
		$x1 = (int) round( $x1 );
		$y1 = (int) round( $y1 );
		$x2 = (int) round( $x2 );
		$y2 = (int) round( $y2 );
		$r  = (int) max( 0, min( round( $r ), floor( ( $x2 - $x1 ) / 2 ), floor( ( $y2 - $y1 ) / 2 ) ) );

		if ( $r < 1 ) {
			imagefilledrectangle( $im, $x1, $y1, $x2, $y2, $color );
			return;
		}

		// Pieces that do not overlap, so translucent colours stay even: four
		// corner quarters, the strips between them and the middle band.
		if ( $x2 - $x1 > 2 * $r + 1 ) {
			imagefilledrectangle( $im, $x1 + $r + 1, $y1, $x2 - $r - 1, $y1 + $r, $color );
			imagefilledrectangle( $im, $x1 + $r + 1, $y2 - $r, $x2 - $r - 1, $y2, $color );
		}
		if ( $y2 - $y1 > 2 * $r + 1 ) {
			imagefilledrectangle( $im, $x1, $y1 + $r + 1, $x2, $y2 - $r - 1, $color );
		}
		imagefilledarc( $im, $x1 + $r, $y1 + $r, 2 * $r, 2 * $r, 180, 270, $color, IMG_ARC_PIE );
		imagefilledarc( $im, $x2 - $r, $y1 + $r, 2 * $r, 2 * $r, 270, 360, $color, IMG_ARC_PIE );
		imagefilledarc( $im, $x2 - $r, $y2 - $r, 2 * $r, 2 * $r, 0, 90, $color, IMG_ARC_PIE );
		imagefilledarc( $im, $x1 + $r, $y2 - $r, 2 * $r, 2 * $r, 90, 180, $color, IMG_ARC_PIE );
	}

	/**
	 * Soft shadow of a rectangle: drawn small and scaled up twice, which
	 * blurs its edges.
	 *
	 * @param resource|GdImage $im      Image (transparent where the shadow goes).
	 * @param int              $x       Left.
	 * @param int              $y       Top.
	 * @param int              $w       Width.
	 * @param int              $h       Height.
	 * @param float            $opacity Opacity.
	 */
	private function soft_shadow( $im, $x, $y, $w, $h, $opacity ) {
		$scale = 12;
		$iw    = imagesx( $im );
		$ih    = imagesy( $im );
		$sw    = (int) ceil( $iw / $scale );
		$sh    = (int) ceil( $ih / $scale );
		$small = $this->canvas( $sw, $sh );

		imagealphablending( $small, false );
		imagefilledrectangle( $small, (int) round( $x / $scale ), (int) round( $y / $scale ), (int) round( ( $x + $w ) / $scale ) - 1, (int) round( ( $y + $h ) / $scale ) - 1, $this->color( $small, '#000000', $opacity ) );

		$mid = $this->canvas( $sw * 3, $sh * 3 );
		imagealphablending( $mid, false );
		imagecopyresampled( $mid, $small, 0, 0, 0, 0, $sw * 3, $sh * 3, $sw, $sh );
		self::destroy( $small );

		imagealphablending( $im, true );
		imagecopyresampled( $im, $mid, 0, 0, 0, 0, $sw * $scale, $sh * $scale, $sw * 3, $sh * 3 );
		self::destroy( $mid );
	}

	/**
	 * Thick ring.
	 *
	 * @param resource|GdImage $im    Image.
	 * @param float            $cx    Centre x.
	 * @param float            $cy    Centre y.
	 * @param float            $r     Radius (middle of the stroke).
	 * @param float            $width Stroke.
	 * @param int              $color Colour.
	 */
	private function ring( $im, $cx, $cy, $r, $width, $color ) {
		$inner = $r - $width / 2;
		$outer = $r + $width / 2;

		for ( $d = $inner; $d <= $outer; $d += 0.5 ) {
			imageellipse( $im, (int) round( $cx ), (int) round( $cy ), (int) round( 2 * $d ), (int) round( 2 * $d ), $color );
		}
	}

	/**
	 * Make the corners of an image transparent (antialiased).
	 *
	 * @param resource|GdImage $im Image.
	 * @param int              $tl Top left radius.
	 * @param int              $tr Top right radius.
	 * @param int              $br Bottom right radius.
	 * @param int              $bl Bottom left radius.
	 */
	private function round_corners( $im, $tl, $tr, $br, $bl ) {
		$w = imagesx( $im );
		$h = imagesy( $im );

		imagesavealpha( $im, true );
		imagealphablending( $im, false );

		$corners = array(
			array( $tl, 0, 0, 1, 1 ),
			array( $tr, $w - 1, 0, -1, 1 ),
			array( $br, $w - 1, $h - 1, -1, -1 ),
			array( $bl, 0, $h - 1, 1, -1 ),
		);

		foreach ( $corners as $corner ) {
			list( $r, $ox, $oy, $sx, $sy ) = $corner;

			for ( $i = 0; $i < $r; $i++ ) {
				for ( $j = 0; $j < $r; $j++ ) {
					// Distance of the pixel centre to the arc centre.
					$dist     = sqrt( pow( $r - $i - 0.5, 2 ) + pow( $r - $j - 0.5, 2 ) );
					$coverage = max( 0, min( 1, $r - $dist + 0.5 ) );

					if ( $coverage >= 1 ) {
						continue;
					}

					$x     = $ox + $sx * $i;
					$y     = $oy + $sy * $j;
					$c     = imagecolorat( $im, $x, $y );
					$alpha = ( $c >> 24 ) & 0x7F;
					$alpha = (int) round( 127 - ( 127 - $alpha ) * $coverage );

					imagesetpixel( $im, $x, $y, imagecolorallocatealpha( $im, ( $c >> 16 ) & 0xFF, ( $c >> 8 ) & 0xFF, $c & 0xFF, $alpha ) );
				}
			}
		}

		imagealphablending( $im, true );
	}

	/**
	 * Free an image on PHP versions where that is not automatic.
	 *
	 * @param resource|GdImage|null $im Image.
	 */
	private static function destroy( $im ) {
		if ( $im && PHP_VERSION_ID < 80000 ) {
			imagedestroy( $im );
		}
	}
}
