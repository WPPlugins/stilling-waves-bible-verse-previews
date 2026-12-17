<?php
/**
 * Bible text and versification, one folder per translation (data/<id>/index.json + data/<id>/<BOOK>.json).
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only access to one translation's bundled data.
 */
class SWBVP_Bible {

	/**
	 * Loaded translations, keyed by id.
	 *
	 * @var SWBVP_Bible[]
	 */
	private static $instances = array();

	/**
	 * Translation id, e.g. "web".
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Decoded index.json.
	 *
	 * @var array
	 */
	private $index;

	/**
	 * Book code => [name, slug, position].
	 *
	 * @var array
	 */
	private $books = array();

	/**
	 * Decoded book text, keyed by book code.
	 *
	 * @var array
	 */
	private $text = array();

	/**
	 * Folder holding this translation's files.
	 *
	 * @var string
	 */
	private $dir;

	/**
	 * Base folder of all translations.
	 *
	 * @return string
	 */
	public static function data_dir() {
		return SWBVP_DIR . 'data/';
	}

	/**
	 * Translation ids that are installed (a folder with an index.json), e.g. array( 'web', 'kjv' ).
	 *
	 * @return string[]
	 */
	public static function available() {
		static $ids = null;
		if ( null === $ids ) {
			$ids   = array();
			$found = glob( self::data_dir() . '*/index.json' );
			$found = is_array( $found ) ? $found : array();
			foreach ( $found as $file ) {
				$id = basename( dirname( $file ) );
				if ( preg_match( '/^[a-z0-9-]{2,20}$/', $id ) ) {
					$ids[] = $id;
				}
			}
			// WEB first: it is the default.
			usort(
				$ids,
				function ( $a, $b ) {
					if ( 'web' === $a ) {
						return -1;
					}
					if ( 'web' === $b ) {
						return 1;
					}
					return strcmp( $a, $b );
				}
			);
		}
		return $ids;
	}

	/**
	 * Get a translation (falls back to the WEB when the id is not installed).
	 *
	 * @param string $id Translation id.
	 * @return SWBVP_Bible
	 */
	public static function get( $id = 'web' ) {
		$id = is_string( $id ) ? $id : 'web';
		if ( ! in_array( $id, self::available(), true ) ) {
			$id = 'web';
		}
		if ( ! isset( self::$instances[ $id ] ) ) {
			self::$instances[ $id ] = new self( $id );
		}
		return self::$instances[ $id ];
	}

	/**
	 * Constructor.
	 *
	 * @param string $id Translation id.
	 */
	private function __construct( $id ) {
		$this->id    = $id;
		$this->dir   = self::data_dir() . $id . '/';
		$this->index = self::read_json( $this->dir . 'index.json' );
		if ( ! is_array( $this->index ) || empty( $this->index['books'] ) ) {
			$this->index = array(
				'books'  => array(),
				'counts' => array(),
			);
		}
		foreach ( $this->index['books'] as $pos => $b ) {
			$this->books[ $b[0] ] = array( $b[1], $b[2], $pos );
		}
	}

	/**
	 * Decode a bundled JSON file.
	 *
	 * @param string $file Path.
	 * @return mixed|null
	 */
	private static function read_json( $file ) {
		if ( ! is_readable( $file ) ) {
			return null;
		}
		// Local, bundled file: file_get_contents is the right tool here (no remote request).
		$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			return null;
		}
		return json_decode( $raw, true );
	}

	/**
	 * A fact from index.json (name, abbr, license, app_base, link_query).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public function meta( $key ) {
		return isset( $this->index[ $key ] ) && is_string( $this->index[ $key ] ) ? $this->index[ $key ] : '';
	}

	/**
	 * Is this a book code we know?
	 *
	 * @param string $code Book code.
	 * @return bool
	 */
	public function has_book( $code ) {
		return isset( $this->books[ $code ] );
	}

	/**
	 * Display name, e.g. "1 Corinthians".
	 *
	 * @param string $code Book code.
	 * @return string
	 */
	public function book_name( $code ) {
		return isset( $this->books[ $code ] ) ? $this->books[ $code ][0] : '';
	}

	/**
	 * URL slug in the Bible app, e.g. "1-corinthians".
	 *
	 * @param string $code Book code.
	 * @return string
	 */
	public function book_slug( $code ) {
		return isset( $this->books[ $code ] ) ? $this->books[ $code ][1] : '';
	}

	/**
	 * Number of chapters (0 when unknown).
	 *
	 * @param string $code Book code.
	 * @return int
	 */
	public function chapters( $code ) {
		return isset( $this->index['counts'][ $code ] ) ? count( $this->index['counts'][ $code ] ) : 0;
	}

	/**
	 * Number of verses in a chapter (0 when the chapter does not exist).
	 *
	 * @param string $code Book code.
	 * @param int    $c    Chapter.
	 * @return int
	 */
	public function verses( $code, $c ) {
		$c = (int) $c;
		if ( $c < 1 || ! isset( $this->index['counts'][ $code ][ $c - 1 ] ) ) {
			return 0;
		}
		return (int) $this->index['counts'][ $code ][ $c - 1 ];
	}

	/**
	 * The text of one book: array of chapters, each an array of verse strings.
	 *
	 * @param string $code Book code.
	 * @return array
	 */
	private function book_text( $code ) {
		if ( ! isset( $this->text[ $code ] ) ) {
			$data                 = $this->has_book( $code ) ? self::read_json( $this->dir . $code . '.json' ) : null;
			$this->text[ $code ] = ( is_array( $data ) && isset( $data['c'] ) && is_array( $data['c'] ) ) ? $data['c'] : array();
		}
		return $this->text[ $code ];
	}

	/**
	 * One verse's text ('' when the translation has no text at that number).
	 *
	 * @param string $code Book code.
	 * @param int    $c    Chapter.
	 * @param int    $v    Verse.
	 * @return string
	 */
	public function verse_text( $code, $c, $v ) {
		$t = $this->book_text( $code );
		return isset( $t[ $c - 1 ][ $v - 1 ] ) ? (string) $t[ $c - 1 ][ $v - 1 ] : '';
	}

	/**
	 * The verses of a reference, in order, skipping numbers with no text.
	 *
	 * @param array $ref   Reference (b, c, v, c2, v2; v = 0 means the whole chapter).
	 * @param int   $limit Maximum verses to return (0 = no limit).
	 * @return array { verses: array of [c, v, text], more: bool }
	 */
	public function passage( array $ref, $limit = 0 ) {
		$code = $ref['b'];
		$c1   = (int) $ref['c'];
		$v1   = (int) $ref['v'] > 0 ? (int) $ref['v'] : 1;
		$c2   = (int) $ref['c2'];
		$v2   = (int) $ref['v2'];
		if ( 0 === (int) $ref['v'] ) {
			$v2 = $this->verses( $code, $c2 );
		}
		$out  = array();
		$more = false;
		for ( $c = $c1; $c <= $c2; $c++ ) {
			$n     = $this->verses( $code, $c );
			$start = ( $c === $c1 ) ? $v1 : 1;
			$end   = ( $c === $c2 ) ? min( $v2, $n ) : $n;
			for ( $v = $start; $v <= $end; $v++ ) {
				$t = $this->verse_text( $code, $c, $v );
				if ( '' === $t ) {
					continue;
				}
				if ( $limit > 0 && count( $out ) >= $limit ) {
					$more = true;
					break 2;
				}
				$out[] = array( $c, $v, $t );
			}
		}
		return array(
			'verses' => $out,
			'more'   => $more,
		);
	}
}
