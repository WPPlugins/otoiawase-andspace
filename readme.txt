=== OTOIAWASE ANDSPACE ===
Contributors: arashikawaratani
Tags: form, contact form, block, mail, confirmation
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build contact forms with blocks, including a confirmation step, a thank-you page redirect, and admin / auto-reply emails.

== Description ==

OTOIAWASE ANDSPACE lets you build forms in the block editor by combining field blocks. It is designed so that anyone who knows HTML and CSS can build and style a form.

Features:

* Field blocks: single-line text (text, email, tel, number), textarea, select, radio buttons, checkboxes, file upload, hidden field, and a privacy policy consent checkbox
* File upload field with selectable file types (images, PDF, Office documents, text/CSV, ZIP), a maximum file size and optional multiple files. Files are checked by both extension and content, attached to the admin notification email, and, when submissions are saved, stored in a folder that cannot be opened directly and can only be downloaded by administrators
* Send a custom field value of the post the form is placed on (for example, the document name on each download page), either as a hidden field or shown in the form
* Built-in validation rules: email, phone number and postal code (Japanese formats), alphanumeric, name, furigana, and matching another field (e.g. email confirmation)
* Optional confirmation step on the same page
* Redirect to a thank-you page after submission, or show a completion message in place of the form
* Admin notification and auto-reply emails with `{{field-name}}` placeholders, plus a button that generates the email body from the form fields. The admin email can use the sender's address as Reply-To
* Optional SMTP settings per form
* Spam protection: a hidden honeypot field, optional Cloudflare Turnstile or Google reCAPTCHA v3 (requires your own keys), and optional Akismet spam checking (requires the Akismet plugin)
* Optionally save submissions to the database and view them under "Forms > Submissions" (administrators only), with a per-form filter and CSV export. Saved submissions are included in WordPress's personal data export and erasure tools
* Place a form in any post, page or template with the Form Embed block, or with the `[otoiawase_form id="123"]` shortcode

The plugin is translation-ready.

== External services ==

This plugin can optionally connect to the services below to protect forms from spam.

For CAPTCHA, no data is sent to either service unless you select it on the "Forms > Spam Protection" screen, enter its keys, and turn on "Enable CAPTCHA" in a form block's settings. Only the selected service is used, and only on pages that contain a form with CAPTCHA enabled.

For Akismet, no data is sent unless the Akismet plugin is active with an API key, and "Check for spam with Akismet" is turned on in a form block's settings.

= Cloudflare Turnstile =

Used to verify that a form is submitted by a human.

* When a page containing the form is displayed, the visitor's browser loads the Turnstile script from `challenges.cloudflare.com`. The script sends information about the visitor's browser and device (such as the IP address and user agent) to Cloudflare to run the challenge.
* When the form is submitted, your site's server sends the token issued by the widget and your secret key to Cloudflare's verification API (`https://challenges.cloudflare.com/turnstile/v0/siteverify`). The values entered in the form are not sent.

Terms of use: https://www.cloudflare.com/website-terms/
Privacy policy: https://www.cloudflare.com/privacypolicy/

= Google reCAPTCHA v3 =

Used to estimate whether a form is submitted by a human, based on a score.

* When a page containing the form is displayed, the visitor's browser loads the reCAPTCHA script from `www.google.com`. The script sends information about the visitor's browser, device and interactions with the page to Google.
* When the form is submitted, the browser requests a token from Google, and your site's server sends that token and your secret key to Google's verification API (`https://www.google.com/recaptcha/api/siteverify`). The values entered in the form are not sent.

Terms of service: https://policies.google.com/terms
Privacy policy: https://policies.google.com/privacy

= Akismet =

Used to check whether a submission is spam. The request is sent through the Akismet plugin's API client, using the API key configured in the Akismet plugin.

* When the form is submitted, your site's server sends the values entered in the form, the visitor's IP address, user agent and referrer, and your site's URL and language to Akismet's API (`rest.akismet.com`). Cookies are not sent.

Terms of service: https://akismet.com/tos/
Privacy policy: https://automattic.com/privacy/

== Installation ==

1. Upload the `otoiawase-andspace` folder to `/wp-content/plugins/`, or install the plugin through the Plugins screen in WordPress.
2. Activate the plugin.
3. Open "Forms" in the admin menu and create a form.
4. Add the Form Embed block to any post, page or template and select the form. You can also paste the shortcode shown on the form edit screen.

== Frequently Asked Questions ==

= Does this plugin send data to external services? =

Submitted form values are sent by email through WordPress's `wp_mail()`, or through the SMTP server you configure yourself. They are stored in your site's database only for forms with "Save submissions" turned on.

If you enable a CAPTCHA (Cloudflare Turnstile or Google reCAPTCHA v3), the visitor's browser and your server communicate with that service as described in the "External services" section. Form values are never sent to it.

If you enable Akismet for a form, the submitted form values are sent to Akismet to check for spam, as described in the "External services" section.

= What happens to my data when I delete the plugin? =

Deactivating the plugin keeps all data. Deleting the plugin from the Plugins screen permanently removes all forms (including their email and SMTP settings), all saved submissions, and the spam protection settings.

= Can I change the recipient based on the visitor's selection, or send submissions to other services? =

Yes, with the hooks below. Add them to your theme's `functions.php` or a small plugin.

`otoiawase_mail` filters each email right before it is sent. `$profile` is `admin` for the admin notification or `autoreply` for the auto-reply email, and `$submitted` contains the validated values keyed by field name. This example sends the admin notification to a different address when "recruit" is selected:

    add_filter( 'otoiawase_mail', function ( $mail, $form_id, $profile, $submitted ) {
        if ( 'admin' === $profile && 'recruit' === ( $submitted['inquiry-type'] ?? '' ) ) {
            $mail['to'] = array( 'recruit@example.com' );
        }
        return $mail;
    }, 10, 4 );

`$mail` contains `to`, `subject`, `body` and `headers`. Choose recipients from fixed choices (select, radio buttons or checkboxes), which only accept the options you defined. Never use a value typed by the visitor as the recipient.

`otoiawase_after_submit` runs after the emails are sent and the submission is saved (if enabled), even if sending the admin email failed. `$fields` is a list of `name`, `label` and `value` (the same data that is saved; hidden fields are excluded), and `$context` contains `mail_sent` and `entry_id`. The visitor waits until your code finishes, so schedule slow work such as calls to external APIs:

    add_action( 'otoiawase_after_submit', function ( $form_id, $fields, $context ) {
        // The unique ID keeps WordPress from discarding identical submissions made within 10 minutes.
        wp_schedule_single_event( time(), 'my_send_to_sheet', array( $form_id, $fields, wp_generate_uuid4() ) );
    }, 10, 3 );

    add_action( 'my_send_to_sheet', function ( $form_id, $fields ) {
        wp_remote_post( 'https://script.google.com/macros/s/YOUR-DEPLOYMENT-ID/exec', array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => wp_json_encode( $fields ),
        ) );
    }, 10, 2 );

Scheduled events run on WP-Cron, which is triggered by the next page visit.

= Can I add my own field blocks, such as a date picker? =

Yes. In your block's `block.json`, set `"parent": ["otoiawase/form"]` so it can be inserted into a form. Give it `name` and `label` attributes (and `required` if needed), and wrap the row in `.myform_block_row`, the label in `.field-label` and the input in `.myform_custom_wrap` so that the confirmation step shows its value.

Then register the block with the `otoiawase_field_blocks` filter. Registered blocks are checked for required values and length, saved with submissions, and included in `otoiawase_after_submit`. Add your own checks with `otoiawase_validate_field`, which returns an error message or `null`:

    add_filter( 'otoiawase_field_blocks', function ( $block_names ) {
        $block_names[] = 'my-theme/date';
        return $block_names;
    } );

    add_filter( 'otoiawase_validate_field', function ( $error, $value, $block_name ) {
        if ( 'my-theme/date' === $block_name && is_string( $value ) && '' !== trim( $value )
            && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( $value ) ) ) {
            return 'Please choose a date.';
        }
        return $error;
    }, 10, 3 );

= How do I show the same form on every post of a custom post type? =

Place the form once in that post type's single template instead of in each post. In a block theme, open the template in the Site Editor and add the Form Embed block. In a classic theme, add `<?php echo do_shortcode( '[otoiawase_form id="123"]' ); ?>` to `single-{post_type}.php`. Custom Field Value blocks in the form use the values of the post being viewed.

= Can I use this plugin with page caching? =

Each form includes security tokens (nonces) that WordPress expires after 12 to 24 hours. If a page containing a form is served from a cache older than that, submissions fail. Exclude pages that contain a form from your page cache, or keep the cache lifetime under 12 hours.

= Where is the source code of the built JavaScript and CSS? =

The unminified source is included in the `src` directory. Run `npm install` and then `npm run build` (powered by `@wordpress/scripts`) to rebuild the `build` directory.

== Changelog ==

= 1.0.0 =
* Initial release.
