=== Djebel Mailer ===
Contributors: lordspace
Tags: email, mailer, smtp, phpmailer
Requires at least: PHP 7.4
Tested up to: PHP 8.2
Stable tag: 1.0.0
License: GPLv2 or later

Email sending functionality using PHPMailer with filters and actions for extensibility.

== Description ==

Djebel Mailer provides email sending capabilities using the PHPMailer library (v6.9.1).
The plugin follows the Djebel framework's filter/action pattern for maximum extensibility and separation of concerns.

== Features ==

* Send HTML or plain text emails
* SMTP support with authentication
* Multiple recipients (To, CC, BCC)
* File attachments
* Reply-To configuration
* Extensible via filters and actions
* No Composer required - PHPMailer bundled

== Usage ==

Send an email using the filter:

```php
$params = [
    'to' => 'user@example.com',
    'subject' => 'Test Email',
    'body' => '<p>Email content</p>',
    'from' => 'sender@example.com',
    'from_name' => 'Sender Name',
    'is_html' => true,
];

$result = Dj_App_Hooks::applyFilter('app.plugins.mailer.send_email', '', $params);

if ($result->isSuccess()) {
    echo 'Email sent successfully';
} else {
    echo 'Error: ' . $result->msg;
}
```

== Configuration ==

Add to your app.ini file:

```ini
; Use SMTP
[plugins.djebel-mailer]
use_smtp = 1
smtp_host = smtp.example.com
smtp_port = 587
smtp_auth = 1
smtp_username = your-username
smtp_password = your-password
smtp_secure = tls

; Default sender
default_from = noreply@example.com
default_from_name = My Site

; Custom PHPMailer directory (optional)
phpmailer_dir = /path/to/custom/phpmailer

; Charset
charset = UTF-8

; Debug (0=off, 1=client, 2=server)
smtp_debug = 0

; DKIM Signing (optional, for email authentication)
dkim_domain = example.com
dkim_selector = default

; Use either dkim_private_key (file path) OR dkim_private_string (key content)
dkim_private_key = /path/to/private.key
; dkim_private_string = "-----BEGIN RSA PRIVATE KEY-----\nMIIE..."

; Optional DKIM settings
dkim_passphrase =
dkim_identity = sender@example.com
```

**DKIM Note:** You can provide the private key either as a file path (`dkim_private_key`) or as the actual key content (`dkim_private_string`). If both are provided, `dkim_private_string` takes precedence.


== Available Filters ==

* `app.plugins.mailer.send_email` - Main filter for sending emails
* `app.plugins.mailer.mail_params` - Modify email parameters before sending
* `app.plugins.mailer.configure_mailer` - Configure PHPMailer instance
* `app.plugins.mailer.default_from` - Set default From address
* `app.plugins.mailer.default_from_name` - Set default From name

== Available Actions ==

* `app.plugins.mailer.before_send` - Fired before sending email
* `app.plugins.mailer.after_send` - Fired after sending (includes success/error status)

== Extension Example ==

```php
// Modify email parameters
Dj_App_Hooks::addFilter('app.plugins.mailer.mail_params', function($params, $ctx) {
    // Force all emails to use specific From address
    $params['from'] = 'override@example.com';
    return $params;
});

// Log all sent emails
Dj_App_Hooks::addAction('app.plugins.mailer.after_send', function($result, $ctx) {
    if ($ctx['success']) {
        error_log('Email sent to: ' . print_r($ctx['params']['to'], true));
    } else {
        error_log('Email failed: ' . $ctx['error']);
    }
});
```

== Email Parameters ==

Required:
* `to` - Recipient email (string or array)
* `subject` - Email subject
* `body` - Email body content

Optional:
* `from` - Sender email
* `from_name` - Sender name
* `reply_to` - Reply-to email
* `reply_to_name` - Reply-to name
* `cc` - CC recipients (array)
* `bcc` - BCC recipients (array)
* `attachments` - File paths (array)
* `is_html` - HTML email flag (default: true)

== Changelog ==

= 1.0.0 =
* Initial release
* PHPMailer v6.9.1 bundled
* Filter/action architecture
* SMTP support
* HTML/plain text emails
* Multiple recipients
* File attachments
