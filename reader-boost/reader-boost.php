<?php
/**
 * Plugin Name:       Reader Boost
 * Description:       Makes long posts easier to read: automatic table of contents, reading time, progress bar and back-to-top button.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       reader-boost
 *
 * @package ReaderBoost
 */

defined( 'ABSPATH' ) || exit;

final class Reader_Boost {

	const VERSION = '1.0.0';
	const OPTION  = 'reader_boost_options';
	const PAGE    = 'reader-boost';
	const MARKER  = '<!--reader-boost-toc-->';

	public static function init() {
		// Priority 20 runs after blocks and shortcodes have been rendered.
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_shortcode( 'reader_boost_toc', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );
	}

	public static function defaults() {
		return array(
			'toc'          => 1,
			'reading_time' => 1,
			'progress'     => 1,
			'back_to_top'  => 1,
			'min_headings' => 3,
			'wpm'          => 220,
			'color'        => '#2563eb',
			'post_types'   => array( 'post' ),
		);
	}

	public static function options() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	private static function is_active_view() {
		$types = self::options()['post_types'];
		// is_singular() with an empty list would match every post type.
		return ! empty( $types ) && is_singular( $types );
	}

	/* ---------- Front end ---------- */

	public static function enqueue() {
		if ( ! self::is_active_view() ) {
			return;
		}
		$options = self::options();

		wp_enqueue_style( 'reader-boost', plugins_url( 'assets/reader-boost.css', __FILE__ ), array(), self::VERSION );
		wp_add_inline_style(
			'reader-boost',
			sprintf( ':root{--reader-boost-accent:%s;--reader-boost-on-accent:%s}', $options['color'], self::text_color_for( $options['color'] ) )
		);

		if ( $options['progress'] || $options['back_to_top'] ) {
			wp_enqueue_script( 'reader-boost', plugins_url( 'assets/reader-boost.js', __FILE__ ), array(), self::VERSION, true );
			wp_localize_script(
				'reader-boost',
				'readerBoost',
				array(
					'progress'  => $options['progress'] ? '1' : '',
					'backToTop' => $options['back_to_top'] ? '1' : '',
					'topLabel'  => __( 'Back to top', 'reader-boost' ),
				)
			);
		}
	}

	public static function shortcode() {
		return self::MARKER;
	}

	public static function filter_content( $content ) {
		if (
			! self::is_active_view() || ! in_the_loop() || ! is_main_query()
			|| get_the_ID() !== get_queried_object_id()
			|| doing_filter( 'get_the_excerpt' ) || post_password_required()
		) {
			return $content;
		}

		$options = self::options();
		$manual  = false !== strpos( $content, self::MARKER );
		$before  = '';

		if ( $options['reading_time'] ) {
			$minutes = self::reading_minutes( $content, $options['wpm'] );
			$before .= '<p class="reader-boost-time">' . esc_html(
				/* translators: %s: number of minutes. */
				sprintf( _n( '%s min read', '%s min read', $minutes, 'reader-boost' ), number_format_i18n( $minutes ) )
			) . '</p>';
		}

		if ( $options['toc'] || $manual ) {
			list( $with_ids, $headings ) = self::index_headings( $content );
			$minimum                     = $manual ? 1 : $options['min_headings'];

			if ( count( $headings ) >= $minimum ) {
				$toc     = self::render_toc( $headings );
				$content = $with_ids;
				if ( $manual ) {
					$position = strpos( $content, self::MARKER );
					$content  = substr_replace( $content, $toc, $position, strlen( self::MARKER ) );
				} else {
					$before .= $toc;
				}
			}
		}

		return $before . $content . '<div class="reader-boost-end" aria-hidden="true"></div>';
	}

	public static function reading_minutes( $html, $wpm ) {
		// Space out tags so that words in adjacent elements are not joined.
		$text = wp_strip_all_tags( str_replace( '<', ' <', $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

		// Chinese and Japanese have no spaces between words, so count characters.
		$cjk   = (int) preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text );
		$text  = (string) preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}]/u', ' ', $text );
		$words = (int) preg_match_all( "/[\p{L}\p{N}][\p{L}\p{M}\p{N}'’\-]*/u", $text );

		return max( 1, (int) ceil( $words / max( 1, $wpm ) + $cjk / 500 ) );
	}

	/**
	 * Gives every H2 and H3 an id.
	 *
	 * @return array The updated HTML, and a list of headings (level, id, text).
	 */
	public static function index_headings( $html ) {
		$headings = array();
		$used     = array();

		if ( preg_match_all( '/\sid\s*=\s*(["\'])(.*?)\1/i', $html, $matches ) ) {
			$used = array_fill_keys( $matches[2], true );
		}

		$result = preg_replace_callback(
			'/<h([23])((?:\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*)?)>(.*?)<\/h\1\s*>/is',
			static function ( $match ) use ( &$headings, &$used ) {
				$text = trim( html_entity_decode( wp_strip_all_tags( $match[3] ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $text ) {
					return $match[0];
				}

				if ( preg_match( '/\sid\s*=\s*(["\'])(.+?)\1/i', $match[2], $existing ) ) {
					$id   = html_entity_decode( $existing[2], ENT_QUOTES, 'UTF-8' );
					$html = $match[0];
				} else {
					$base = sanitize_title( $text );
					$base = '' === $base ? 'section' : $base;
					$id   = $base;
					for ( $n = 2; isset( $used[ $id ] ); $n++ ) {
						$id = $base . '-' . $n;
					}
					$used[ $id ] = true;
					$html        = '<h' . $match[1] . ' id="' . esc_attr( $id ) . '"' . $match[2] . '>' . $match[3] . '</h' . $match[1] . '>';
				}

				$headings[] = array(
					'level' => (int) $match[1],
					'id'    => $id,
					'text'  => $text,
				);
				return $html;
			},
			$html
		);

		// preg_replace_callback() returns null on failure; keep the post intact.
		return null === $result ? array( $html, array() ) : array( $result, $headings );
	}

	private static function render_toc( $headings ) {
		$items    = '';
		$sub_open = false;

		foreach ( $headings as $index => $heading ) {
			$link = '<a href="#' . esc_attr( $heading['id'] ) . '">' . esc_html( $heading['text'] ) . '</a>';

			// An H3 before the first H2 has no parent, so it is listed at the top level.
			if ( 3 === $heading['level'] && $index > 0 ) {
				$items   .= ( $sub_open ? '</li>' : '<ul>' ) . '<li>' . $link;
				$sub_open = true;
				continue;
			}
			if ( $sub_open ) {
				$items   .= '</li></ul>';
				$sub_open = false;
			}
			$items .= ( $index > 0 ? '</li>' : '' ) . '<li>' . $link;
		}
		$items .= ( $sub_open ? '</li></ul>' : '' ) . '</li>';

		$title = __( 'Table of contents', 'reader-boost' );
		return '<nav class="reader-boost-toc" aria-label="' . esc_attr( $title ) . '"><details open><summary>'
			. esc_html( $title ) . '</summary><ul>' . $items . '</ul></details></nav>';
	}

	/** Picks black or white text, whichever is easier to read on the accent colour. */
	private static function text_color_for( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$linear = array();
		foreach ( str_split( $hex, 2 ) as $part ) {
			$value    = hexdec( $part ) / 255;
			$linear[] = $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}
		$luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
		return $luminance > 0.179 ? '#000' : '#fff';
	}

	/* ---------- Settings ---------- */

	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'reader-boost' ) . '</a>' );
		return $links;
	}

	public static function add_page() {
		add_options_page( 'Reader Boost', 'Reader Boost', 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	public static function register_settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();

		foreach ( array( 'toc', 'reading_time', 'progress', 'back_to_top' ) as $key ) {
			$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$clean['min_headings'] = min( 20, max( 1, absint( $input['min_headings'] ?? $defaults['min_headings'] ) ) );
		$clean['wpm']          = min( 1000, max( 50, absint( $input['wpm'] ?? $defaults['wpm'] ) ) );

		$color          = sanitize_hex_color( $input['color'] ?? '' );
		$clean['color'] = $color ? $color : $defaults['color'];

		$types               = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : array();
		$clean['post_types'] = array_values( array_intersect( array_keys( self::available_types() ), $types ) );

		return $clean;
	}

	private static function available_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options  = self::options();
		$name     = self::OPTION;
		$features = array(
			'toc'          => __( 'Table of contents', 'reader-boost' ),
			'reading_time' => __( 'Reading time', 'reader-boost' ),
			'progress'     => __( 'Reading progress bar', 'reader-boost' ),
			'back_to_top'  => __( 'Back-to-top button', 'reader-boost' ),
		);
		?>
		<div class="wrap">
			<h1>Reader Boost</h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Features', 'reader-boost' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Features', 'reader-boost' ); ?></legend>
							<?php foreach ( $features as $key => $label ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( "{$name}[{$key}]" ); ?>" value="1" <?php checked( $options[ $key ] ); ?>> <?php echo esc_html( $label ); ?></label><br>
							<?php endforeach; ?>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show on', 'reader-boost' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Show on', 'reader-boost' ); ?></legend>
							<?php foreach ( self::available_types() as $type ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( "{$name}[post_types][]" ); ?>" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $options['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label><br>
							<?php endforeach; ?>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="rb-min"><?php esc_html_e( 'Minimum headings', 'reader-boost' ); ?></label></th>
						<td>
							<input id="rb-min" type="number" min="1" max="20" class="small-text" name="<?php echo esc_attr( "{$name}[min_headings]" ); ?>" value="<?php echo esc_attr( $options['min_headings'] ); ?>">
							<p class="description"><?php esc_html_e( 'Posts with fewer H2 and H3 headings get no automatic table of contents.', 'reader-boost' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rb-wpm"><?php esc_html_e( 'Reading speed (words per minute)', 'reader-boost' ); ?></label></th>
						<td><input id="rb-wpm" type="number" min="50" max="1000" class="small-text" name="<?php echo esc_attr( "{$name}[wpm]" ); ?>" value="<?php echo esc_attr( $options['wpm'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="rb-color"><?php esc_html_e( 'Accent color', 'reader-boost' ); ?></label></th>
						<td><input id="rb-color" type="color" name="<?php echo esc_attr( "{$name}[color]" ); ?>" value="<?php echo esc_attr( $options['color'] ); ?>"></td>
					</tr>
				</table>
				<p>
					<?php
					/* translators: %s: shortcode. */
					printf( esc_html__( 'To choose where the table of contents appears in a post, add the shortcode %s there.', 'reader-boost' ), '<code>[reader_boost_toc]</code>' );
					?>
				</p>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

Reader_Boost::init();
