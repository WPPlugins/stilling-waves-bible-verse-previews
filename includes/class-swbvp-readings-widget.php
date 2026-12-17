<?php
/**
 * Classic widget: Today's readings.
 *
 * @package BibleVersePreviews
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Today's readings widget.
 */
class SWBVP_Readings_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'swbvp_readings',
			__( 'Today\'s Bible readings', 'stilling-waves-bible-verse-previews' ),
			array(
				'description'                 => __( 'The Daily Office readings for today (Book of Common Prayer, 1979), linked to the Stilling Waves Bible.', 'stilling-waves-bible-verse-previews' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar arguments.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : __( 'Today\'s readings', 'stilling-waves-bible-verse-previews' );
		$title = apply_filters( 'widget_title', $title, $instance, $this->id_base );
		$body  = SWBVP_Readings::render(
			array(
				'office'  => isset( $instance['office'] ) ? $instance['office'] : 'both',
				'show'    => isset( $instance['show'] ) ? $instance['show'] : 'refs',
				'heading' => 'h3',
			)
		);
		if ( '' === $body ) {
			return;
		}
		echo wp_kses_post( $args['before_widget'] );
		if ( $title ) {
			echo wp_kses_post( $args['before_title'] ) . esc_html( $title ) . wp_kses_post( $args['after_title'] );
		}
		echo wp_kses_post( $body );
		echo wp_kses_post( $args['after_widget'] );
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$title  = isset( $instance['title'] ) ? $instance['title'] : __( 'Today\'s readings', 'stilling-waves-bible-verse-previews' );
		$office = isset( $instance['office'] ) ? $instance['office'] : 'both';
		$show   = isset( $instance['show'] ) ? $instance['show'] : 'refs';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'stilling-waves-bible-verse-previews' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'office' ) ); ?>"><?php esc_html_e( 'Show:', 'stilling-waves-bible-verse-previews' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'office' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'office' ) ); ?>">
				<option value="both" <?php selected( $office, 'both' ); ?>><?php esc_html_e( 'Morning and Evening Prayer', 'stilling-waves-bible-verse-previews' ); ?></option>
				<option value="morning" <?php selected( $office, 'morning' ); ?>><?php esc_html_e( 'Morning Prayer', 'stilling-waves-bible-verse-previews' ); ?></option>
				<option value="evening" <?php selected( $office, 'evening' ); ?>><?php esc_html_e( 'Evening Prayer', 'stilling-waves-bible-verse-previews' ); ?></option>
			</select>
		</p>
		<p>
			<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show' ) ); ?>" value="text" <?php checked( $show, 'text' ); ?>>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>"><?php esc_html_e( 'Include the full text of each reading (folded)', 'stilling-waves-bible-verse-previews' ); ?></label>
		</p>
		<?php
		return '';
	}

	/**
	 * Save.
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		return array(
			'title'  => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'office' => isset( $new_instance['office'] ) && in_array( $new_instance['office'], array( 'both', 'morning', 'evening' ), true ) ? $new_instance['office'] : 'both',
			'show'   => isset( $new_instance['show'] ) && 'text' === $new_instance['show'] ? 'text' : 'refs',
		);
	}
}
