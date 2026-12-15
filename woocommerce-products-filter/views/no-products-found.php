<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

// the text is cleaned after the backslash sequences are turned into characters, not before
echo do_shortcode( wp_kses_post( stripcslashes( wp_unslash( woof()->settings['override_no_products'] ) ) ) );
