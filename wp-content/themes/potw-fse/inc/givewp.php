<?php
/**
 * GiveWP: branding for the donation form (colours, fonts, wording).
 *
 * Admin-only AJAX action "potw_brand_give_form" (needs a wp_rest nonce),
 * e.g. admin-ajax.php?action=potw_brand_give_form&form=3382&_wpnonce=…
 * Safe to run again; it re-applies the same settings.
 *
 * @package potw-fse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_ajax_potw_brand_give_form',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'wp_rest' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		$id    = (int) ( $_REQUEST['form'] ?? 0 );
		$class = '\Give\DonationForms\Models\DonationForm';
		if ( ! class_exists( $class ) ) {
			wp_send_json_error( 'GiveWP v3 form model not found' );
		}
		$form = $class::find( $id );
		if ( ! $form ) {
			wp_send_json_error( 'Form not found' );
		}

		try {
			$s                     = $form->settings;
			$s->primaryColor       = '#556838'; // olive.
			$s->secondaryColor     = '#B37419'; // gold.
			// No intro screen: the Donate page has its own heading, so the form opens straight on the amounts.
			$s->showHeader         = false;
			$s->showHeading        = false;
			$s->showDescription    = false;
			// One page (amounts, details, payment), no "Donate now" first step.
			$s->designId           = 'classic';
			$s->multiStepFirstButtonText = 'Give now';
			$s->multiStepNextButtonText  = 'Continue';
			$s->donateButtonCaption      = 'Give now';
			$s->heading            = 'Give to People of the Word';
			$s->description        = 'Your gift keeps weekly Bible lessons, lectures and homework free for everyone who wants to study God’s Word.';
			$s->receiptHeading     = 'Thank you, {first_name}!';
			$s->receiptDescription = 'Your gift of {amount} helps people study and grow in God’s Word. A receipt has been sent to {email}.';
			$s->customCss          = potw_give_form_css();
			$form->settings        = $s;

			// Section titles and descriptions inside the form.
			$json = $form->blocks->toJson();
			$map  = array(
				'How much would you like to donate today?'                                        => 'How much would you like to give?',
				'All donations directly impact our organization and help us further our mission.' => 'Every gift, large or small, helps us share God’s Word each week.',
				'Who’s giving today?'                                                        => 'Who is giving today?',
				'Who’s giving today?'                                                             => 'Who is giving today?',
				"Who's giving today?"                                                             => 'Who is giving today?',
				'We’ll never share this information with anyone.'                            => 'We will never share your details with anyone.',
				'We’ll never share this information with anyone.'                                 => 'We will never share your details with anyone.',
				"We'll never share this information with anyone."                                 => 'We will never share your details with anyone.',
				'How would you like to pay?'                                                      => 'How would you like to give?',
				'Every donation is encrypted and secure.'                                         => 'Every gift is encrypted and secure.',
				'Donate now'                                                                      => 'Give now',
				'Donate Now'                                                                      => 'Give now',
				"Who's Giving Today?"                                                             => 'Who is giving today?',
				'How would you like to pay for your donation?'                                    => 'How would you like to give?',
				'Payment Details'                                                                 => 'Payment details',
			);
			$new          = strtr( $json, $map );
			$blocks_class = get_class( $form->blocks );
			$form->blocks = $blocks_class::fromJson( $new );

			$form->save();
		} catch ( \Throwable $e ) {
			wp_send_json_error( $e->getMessage() );
		}

		// Show remaining section titles so they can be checked.
		preg_match_all( '/"(?:title|description|label)":"([^"]{3,120})"/', $new, $m );
		wp_send_json_success(
			array(
				'id'      => $form->id,
				'heading' => $form->settings->heading,
				'primary' => $form->settings->primaryColor,
				'changed' => $new !== $json,
				'saved'   => array(
					'design' => $class::find( $id )->settings->designId,
					'header' => $class::find( $id )->settings->showHeader,
				),
				'texts'   => array_values( array_unique( $m[1] ) ),
			)
		);
	}
);

/** CSS inside the GiveWP form iframe: brand fonts, colours and rounded shapes. */
function potw_give_form_css() {
	return <<<'CSS'
@import url('https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Epunda+Slab:wght@400;500;600;700&display=swap');
:root {
	--givewp-primary-color: #556838 !important;
	--givewp-secondary-color: #B37419 !important;
	--givewp-blue-500: #556838 !important;
	--givewp-blue-400: #6b7f4a !important;
	--givewp-blue-600: #394625 !important;
}
body, input, select, textarea, button, p, label, span { font-family: 'Epunda Slab', Georgia, serif !important; }
h1, h2, h3, legend, .givewp-layouts-section__fieldset__legend { font-family: 'DM Serif Display', Georgia, serif !important; font-weight: 400 !important; }
button, input, select, textarea { border-radius: 10px !important; }
/* Buttons: olive, darker on hover. */
button[type="submit"], button[type="button"].givewp-donation-form__steps-button-next, .givewp-donation-form__steps-button-next, .givewp-elements-donate__button {
	background-color: #556838 !important; border-color: #556838 !important; color: #fff !important;
}
button[type="submit"]:hover, .givewp-donation-form__steps-button-next:hover { background-color: #394625 !important; border-color: #394625 !important; }
/* Selected amount: olive. */
.givewp-fields-amount__level--selected, .givewp-fields-amount__level[aria-checked="true"], .givewp-fields-amount__level[aria-pressed="true"] {
	background-color: #556838 !important; border-color: #556838 !important; color: #fff !important;
}
.givewp-fields-amount__level:hover { border-color: #556838 !important; }
/* Step header bar. */
.givewp-donation-form__steps-header { border-bottom-color: #E4D3BF !important; }
.givewp-donation-form__steps-progress, .givewp-donation-form__steps-progress-bar { background-color: #B37419 !important; }
/* Hide the receipt footer. */
.receipt-footer { display: none !important; }
/* Board feedback (2026-12): one open "Enter amount" field instead of the
   preset amount buttons. The preset levels still exist in the form's data
   (GiveWP requires at least one), they're just not shown. */
.givewp-fields-amount__levels-container { display: none !important; }
.givewp-fields-amount__input-container { margin-top: 0 !important; }
.givewp-fields-amount__input-custom { font-size: 1.1rem !important; padding: 14px 16px !important; }
/* Board feedback (2026-12): a Board member reported that choosing PayPal
   "takes you to the bottom of the page." Reproduced: the PayPal panel is
   much shorter than the Stripe card form it replaces, so the whole page
   collapses under the donor's scroll position, landing them on blank
   space/the footer. Giving the gateway list a floor height stops the jump. */
.givewp-fields-gateways__list { min-height: 500px; }
CSS;
}

/**
 * The custom-amount field's placeholder is GiveWP's own sample value (e.g.
 * "$25"), not literal wording. With the preset buttons hidden (see the CSS
 * above), replace it with "Enter amount" so the single remaining field reads
 * like an open box rather than a pre-filled price.
 */
function potw_give_form_placeholder_script() {
	if ( ! is_page() ) {
		return;
	}
	?>
	<script>
	( function () {
		function watch( doc ) {
			var relabel = function () {
				var input = doc.querySelector( '.givewp-fields-amount__input-custom' );
				if ( input && input.placeholder !== 'Enter amount' ) {
					input.placeholder = 'Enter amount';
				}
			};
			relabel();
			new MutationObserver( relabel ).observe( doc.body, { childList: true, subtree: true } );
		}
		function findFrame() {
			var frame = document.querySelector( 'iframe.givewp-embed-frame__iframe' );
			if ( ! frame ) {
				return;
			}
			if ( frame.contentDocument && frame.contentDocument.readyState !== 'loading' ) {
				watch( frame.contentDocument );
			} else {
				frame.addEventListener( 'load', function () {
					try { watch( frame.contentDocument ); } catch ( e ) {}
				} );
			}
		}
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', findFrame );
		} else {
			findFrame();
		}
		// The embed can insert its iframe after our own DOMContentLoaded.
		new MutationObserver( findFrame ).observe( document.documentElement, { childList: true, subtree: true } );
	} )();
	</script>
	<?php
}
add_action( 'wp_footer', 'potw_give_form_placeholder_script' );

/**
 * Offline (check) donations: payable to People of the Word, no street address
 * until the P.O. Box is set up. admin-ajax.php?action=potw_give_offline (wp_rest nonce).
 */
add_action(
	'wp_ajax_potw_give_offline',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'wp_rest' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}
		$address = sanitize_textarea_field( wp_unslash( $_REQUEST['address'] ?? '' ) );
		$mail    = $address
			? '<p>Mail your check to:<br>' . nl2br( esc_html( $address ) ) . '</p>'
			: '<p><em>Our mailing address (a P.O. Box) will be added here soon. In the meantime, please give online or contact us.</em></p>';
		$content = '<p>Please make your check payable to <strong>People of the Word</strong>, and write "Donation" on the memo line.</p>' . $mail . '<p>Your tax-deductible donation is greatly appreciated!</p>';

		$settings                                  = get_option( 'give_settings', array() );
		$settings['global_offline_donation_content'] = $content;
		$settings['gateways_label']                = (array) ( $settings['gateways_label'] ?? array() );
		$settings['gateways_label']['offline']     = 'Mail a check';
		update_option( 'give_settings', $settings );

		// v3 forms can carry their own copy of the instructions: clear it so the global text is used.
		$changed = array();
		if ( class_exists( '\Give\DonationForms\Models\DonationForm' ) ) {
			foreach ( array( 3382 ) as $id ) {
				$form = \Give\DonationForms\Models\DonationForm::find( $id );
				if ( $form ) {
					$json = $form->blocks->toJson();
					if ( false !== strpos( $json, '111 Not A Real St' ) ) {
						$changed[] = $id;
					}
				}
			}
		}
		wp_send_json_success(
			array(
				'content'        => $content,
				'forms_with_own' => $changed,
			)
		);
	}
);
