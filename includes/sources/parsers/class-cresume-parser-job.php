<?php
/**
 * Profile parser: current job and job history.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses job entries.
 *
 * Markup per entry:
 *   <div class="job-entry"><div class="job-head">
 *     <span class="role">Consultor y formador WordPress</span>
 *     <span class="dates">Present</span>
 *     <span class="company">bisnis.es</span></div></div>
 */
class Cresume_Parser_Job {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'job';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$entries = $xpath->query( '//div[contains(@class, "job-entry")]' );

		if ( ! $entries || 0 === $entries->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		$jobs = array();

		foreach ( $entries as $entry ) {
			$role    = $this->field( $xpath, $entry, 'role' );
			$company = $this->field( $xpath, $entry, 'company' );
			$dates   = $this->field( $xpath, $entry, 'dates' );

			if ( '' === $role && '' === $company ) {
				continue;
			}

			$jobs[] = array(
				'role'    => $role,
				'company' => $company,
				'dates'   => $dates,
			);
		}

		if ( empty( $jobs ) ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'current' => $jobs[0],
				'history' => array_slice( $jobs, 1 ),
			),
		);
	}

	/**
	 * Read a single class-named field's text from a job entry.
	 *
	 * @param DOMXPath $xpath   Xpath.
	 * @param DOMNode  $entry   Entry node.
	 * @param string   $class   Field class.
	 * @return string
	 */
	private function field( $xpath, $entry, $class ) {
		$nodes = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]', $entry );

		return ( $nodes && $nodes->length > 0 ) ? sanitize_text_field( trim( $nodes->item( 0 )->textContent ) ) : '';
	}
}
