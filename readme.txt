=== Djebel Mailer ===
Contributors: lordspace
Tags: email, mailer, smtp, phpmailer
Requires at least: PHP 7.4
Tested up to: PHP 8.2
Stable tag: 1.0.0
License: GPLv2 or later

Email sending functionality using PHPMailer with filters and actions for extensibility.

== Description ==

Djebel Mailer provides email sending capabilities using the PHPMailer library, bundled in
`shared/phpmailer/` (its `VERSION` file names the release).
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
[plugins]
; Use SMTP
djebel-mailer.smtp_host = smtp.example.com
djebel-mailer.smtp_port = 587
djebel-mailer.smtp_auth = 1
djebel-mailer.smtp_username = your-username
djebel-mailer.smtp_password = your-password
djebel-mailer.smtp_secure = tls

; Default sender
djebel-mailer.from_email = noreply@example.com
djebel-mailer.from_name = My Site

; Custom PHPMailer directory (optional)
djebel-mailer.phpmailer_dir = /path/to/custom/phpmailer

; Charset
djebel-mailer.charset = UTF-8

; Debug (0=off, 1=client, 2=server)
djebel-mailer.smtp_debug = 0

; DKIM Signing (optional, for email authentication)
djebel-mailer.dkim_domain = example.com
djebel-mailer.dkim_selector = default

; Use either dkim_private_key (file path) OR dkim_private_string (key content)
djebel-mailer.dkim_private_key = /path/to/private.key
; djebel-mailer.dkim_private_string = "-----BEGIN RSA PRIVATE KEY-----\nMIIE..."

; Optional DKIM settings
djebel-mailer.dkim_passphrase =
djebel-mailer.dkim_identity = sender@example.com
```

**DKIM Note:** You can provide the private key either as a file path (`dkim_private_key`) or as the actual key content (`dkim_private_string`). If both are provided, `dkim_private_string` takes precedence.


== Available Filters ==

* `app.plugins.mailer.send_email` - Main filter for sending emails
* `app.plugins.mailer.config_defaults` - Modify default config before app.ini is read
* `app.plugins.mailer.config` - Modify final config after app.ini is read
* `app.plugins.mailer.mail_params` - Modify email parameters before sending
* `app.plugins.mailer.configure_mailer` - Configure PHPMailer instance
* `app.plugins.mailer.from` - Modify From email address before sending
* `app.plugins.mailer.from_name` - Modify From name before sending

== Available Actions ==

* `app.plugins.mailer.before_send` - Fired before sending; `$ctx['params']` holds the email. A listener refuses the send by throwing an Exception
* `app.plugins.mailer.after_send` - Fired after every send attempt; `$ctx['res_obj']` holds the result and `$ctx['params']` the email

== Extension Examples ==

**IMPORTANT:** Djebel uses array-style callbacks `[$obj, 'methodName']`. Do NOT use closures/anonymous functions.

**Configure via filter (no app.ini needed):**

Create a plugin or add to your site's init:

```php
class My_Mailer_Config
{
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    public function setupHooks()
    {
        Dj_App_Hooks::addFilter('app.plugins.mailer.config_defaults', [$this, 'configureMailer']);
    }

    public function configureMailer($config, $ctx)
    {
        $config['smtp_host'] = 'smtp.gmail.com';
        $config['smtp_port'] = 587;
        $config['smtp_auth'] = true;
        $config['smtp_username'] = 'your-email@gmail.com';
        $config['smtp_password'] = 'your-app-password';
        $config['smtp_secure'] = 'tls';
        $config['from_email'] = 'noreply@example.com';
        $config['from_name'] = 'My App';

        return $config;
    }
}

$mailer_config_obj = My_Mailer_Config::getInstance();
$mailer_config_obj->setupHooks();
```

**Override config after app.ini is read:**

```php
class My_Mailer_Override
{
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    public function setupHooks()
    {
        Dj_App_Hooks::addFilter('app.plugins.mailer.config', [$this, 'overrideConfig']);
    }

    public function overrideConfig($config, $ctx)
    {
        // Use different SMTP host in development
        if (DJ_ENV === 'development') {
            $config['smtp_host'] = 'localhost';
            $config['smtp_port'] = 1025; // MailHog
        }

        return $config;
    }
}

$mailer_override_obj = My_Mailer_Override::getInstance();
$mailer_override_obj->setupHooks();
```

**Modify email parameters:**

```php
class My_Email_Modifier
{
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    public function setupHooks()
    {
        Dj_App_Hooks::addFilter('app.plugins.mailer.mail_params', [$this, 'modifyParams']);
        Dj_App_Hooks::addAction('app.plugins.mailer.after_send', [$this, 'logEmail']);
    }

    public function modifyParams($params, $ctx)
    {
        // Force all emails to use specific From address
        $params['from'] = 'override@example.com';

        return $params;
    }

    public function logEmail($ctx = [])
    {
        $res_obj = $ctx['res_obj'];

        if ($res_obj->isSuccess()) {
            $to_email = print_r($ctx['params']['to'], true);
            error_log('Email sent to: ' . $to_email);
        } else {
            error_log('Email failed: ' . $res_obj->msg);
        }
    }
}

$email_modifier_obj = My_Email_Modifier::getInstance();
$email_modifier_obj->setupHooks();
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
