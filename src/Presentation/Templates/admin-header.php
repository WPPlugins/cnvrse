<?php
/**
 * Cnvrse Admin Header Template
 *
 * Reusable global header for all Cnvrse admin pages.
 * Uses Gravity Forms-style full-width header layout.
 *
 * @package Cnvrse
 * @since   2.0.0
 */

defined( 'ABSPATH' ) || exit;

// Get plugin version from main plugin file.
$cnvrse_version = defined( 'CNVRSE_VERSION' ) ? CNVRSE_VERSION : '2.0.0';

// Rotating review phrases - random on each page load.
$cnvrse_review_phrases = array(
	'Enjoying Cnvrse? Tell the world',
	'We run on coffee & 5-star reviews',
	'Make a developer smile today',
	'Got 10 seconds? Rate us!',
	'Fuel our plugin addiction',
	'Stars make us code faster',
	'Help us stay free & caffeinated',
	"Love us? Don't keep it a secret",
	'Your review = our dopamine',
	'Be our hero on WordPress.org',
	'Psst... we love 5 stars',
	'Worth 5 stars? Let us know',
	'Support indie plugins',
	'Reviews keep the lights on',
	'Spread the Cnvrse love',
	'Got love? Leave stars',
	'One click, endless gratitude',
	'Help other WP folks find us',
	'Like us? Rate us!',
	'Your stars = our motivation',
);
$cnvrse_review_phrase  = $cnvrse_review_phrases[ array_rand( $cnvrse_review_phrases ) ];
?>
<header class="cnvrse-settings-header">
	<div class="cnvrse-settings-header__inner">
		<div class="cnvrse-settings-header__brand">
			<div class="cnvrse-settings-header__logo">
				<svg viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" clip-rule="evenodd" d="M3 4h18v12H9l-6 6V4zm5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm4 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm5.5-1.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0z"/></svg>
			</div>
			<span class="cnvrse-settings-header__title">Cnvrse</span>
			<span class="cnvrse-settings-header__version">v<?php echo esc_html( $cnvrse_version ); ?></span>
		</div>
		<div class="cnvrse-settings-header__actions">
			<a href="https://wordpress.org/support/plugin/cnvrse/reviews#new-post" target="_blank" class="cnvrse-review-link">
				<?php echo esc_html( $cnvrse_review_phrase ); ?>
				<svg xmlns="http://www.w3.org/2000/svg" width="80" height="16" viewBox="0 0 80 16" class="cnvrse-sparkles"><path fill="#EFBF04" d="M8 0l2.5 5 5.5.8-4 3.9.9 5.3L8 12.5 3.1 15l.9-5.3-4-3.9L5.5 5zM24 0l2.5 5 5.5.8-4 3.9.9 5.3-4.9-2.5-4.9 2.5.9-5.3-4-3.9 5.5-.8zM40 0l2.5 5 5.5.8-4 3.9.9 5.3-4.9-2.5-4.9 2.5.9-5.3-4-3.9 5.5-.8zM56 0l2.5 5 5.5.8-4 3.9.9 5.3-4.9-2.5-4.9 2.5.9-5.3-4-3.9 5.5-.8zM72 0l2.5 5 5.5.8-4 3.9.9 5.3-4.9-2.5-4.9 2.5.9-5.3-4-3.9 5.5-.8z"/></svg>
			</a>
		</div>
	</div>
</header>
